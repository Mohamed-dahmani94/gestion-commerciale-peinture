<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\BonLivraison;
use App\Models\Facture;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Factures clients. Une facture regroupe des BL livrés, marqués « à facturer »,
 * d'un même client, pas encore facturés. Les prix sont saisis TTC :
 * le HT et la TVA sont extraits au taux de config('gestion.taux_tva').
 */
class FactureService
{
    public function __construct(private Numerotation $num) {}

    /** BL qu'on peut mettre sur une facture pour ce client. */
    public function aFacturer(int $clientId): Collection
    {
        return BonLivraison::where('client_id', $clientId)->where('statut', 'livre')
            ->where('a_facturer', true)->whereNull('facture_id')
            ->with('commande:id,numero')
            ->orderBy('date')->orderBy('id')
            ->get(['id', 'numero', 'date', 'livre_le', 'commande_id', 'total_ttc']);
    }

    /** HT d'un montant TTC (arrondi au centime). */
    public static function ht(float $ttc, float $taux): float
    {
        return round($ttc / (1 + $taux), 2);
    }

    public function creer(int $clientId, array $blIds, User $user, ?string $date = null, ?string $notes = null): Facture
    {
        if (empty($blIds)) {
            throw new RegleMetier('Choisissez au moins un bon de livraison.');
        }

        return DB::transaction(function () use ($clientId, $blIds, $user, $date, $notes) {
            $bls = BonLivraison::lockForUpdate()->with('lignes')->whereKey(array_unique($blIds))->get();
            if ($bls->count() !== count(array_unique($blIds))) {
                throw new RegleMetier('Bon de livraison introuvable.');
            }
            foreach ($bls as $bl) {
                if ((int) $bl->client_id !== $clientId) {
                    throw new RegleMetier("Le BL {$bl->numero} est d'un autre client.");
                }
                if ($bl->statut !== 'livre') {
                    throw new RegleMetier("Le BL {$bl->numero} n'est pas livré.");
                }
                if (! $bl->a_facturer) {
                    throw new RegleMetier("Le BL {$bl->numero} est marqué sans facture.");
                }
                if ($bl->facture_id) {
                    throw new RegleMetier("Le BL {$bl->numero} est déjà facturé.");
                }
            }

            $taux = (float) config('gestion.taux_tva', 0.19);
            $ttc = round((float) $bls->sum(fn ($b) => (float) $b->total_ttc), 2);
            // HT = somme des HT de chaque ligne, pour que le document imprimé tombe juste
            $ht = round((float) $bls->flatMap->lignes->sum(fn ($l) => self::ht((float) $l->montant_ttc, $taux)), 2);
            $d = Carbon::parse($date ?? now());

            $facture = Facture::create([
                'numero' => $this->num->document('FA', 5, $d),
                'client_id' => $clientId,
                'date' => $d->toDateString(),
                'taux_tva' => $taux,
                'total_ht' => $ht,
                'total_tva' => round($ttc - $ht, 2),
                'total_ttc' => $ttc,
                'notes' => $notes,
                'user_id' => $user->id,
            ]);
            BonLivraison::whereKey($bls->pluck('id'))->update(['facture_id' => $facture->id]);
            Journal::log('facture.creee', $facture, ['bl' => $bls->pluck('numero')->all()], $user->id);

            return $facture;
        });
    }
}
