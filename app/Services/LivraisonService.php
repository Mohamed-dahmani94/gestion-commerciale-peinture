<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\BonLivraison;
use App\Models\Commande;
use App\Models\Emplacement;
use App\Models\Lot;
use App\Models\Stock;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LivraisonService
{
    public function __construct(private Numerotation $num, private StockService $stock) {}

    /**
     * Propose des lots pour servir une quantité : DLU la plus proche d'abord (FEFO),
     * lots non bloqués, dans les emplacements de stockage.
     *
     * @return Collection<int, array{lot_id:int, numero:string, dlu:?string, emplacement_id:int, emplacement:string, quantite:int}>
     */
    public function suggererLots(int $articleId, int $formatId, int $quantite, ?float $poidsLibre = null, ?int $depotId = null): Collection
    {
        $q = Stock::query()
            ->join('lots', 'lots.id', '=', 'stocks.lot_id')
            ->join('emplacements', 'emplacements.id', '=', 'stocks.emplacement_id')
            ->join('depots', 'depots.id', '=', 'emplacements.depot_id')
            ->where('lots.type', Lot::INTERNE)
            ->where('lots.statut', Lot::DISPONIBLE)
            ->where('lots.article_id', $articleId)
            ->where('lots.format_id', $formatId)
            ->where('emplacements.type', 'stockage')
            ->where('stocks.quantite', '>', 0)
            ->where(fn ($w) => $w->whereNull('lots.dlu')->orWhere('lots.dlu', '>=', now()->toDateString()))
            ->when($poidsLibre, fn ($q) => $q->where('lots.poids_unitaire_kg', $poidsLibre))
            ->when($depotId, fn ($q) => $q->where('emplacements.depot_id', $depotId))
            ->orderByRaw('lots.dlu is null')->orderBy('lots.dlu')->orderBy('lots.id')
            ->select('stocks.*', 'lots.numero', 'lots.dlu', 'emplacements.code as emp_code', 'depots.code as depot_code');

        $reste = $quantite;
        $res = collect();
        foreach ($q->get() as $s) {
            if ($reste <= 0) {
                break;
            }
            $pris = (int) min($reste, floor((float) $s->quantite));
            if ($pris <= 0) {
                continue;
            }
            $res->push([
                'lot_id' => $s->lot_id,
                'numero' => $s->numero,
                'dlu' => $s->dlu,
                'emplacement_id' => $s->emplacement_id,
                'emplacement' => $s->depot_code.'/'.$s->emp_code,
                'quantite' => $pris,
            ]);
            $reste -= $pris;
        }

        return $res;
    }

    /**
     * Prépare un BL à partir d'une commande. Chaque ligne indique le lot réellement pris
     * (scanné) ; une ligne de commande peut être servie par plusieurs lots.
     *
     * $lignes = [ { commande_ligne_id, lot_id, emplacement_id, quantite } ]
     */
    public function preparer(Commande $commande, array $lignes, User $user, ?int $livreurId = null): BonLivraison
    {
        return DB::transaction(function () use ($commande, $lignes, $user, $livreurId) {
            $commande = Commande::lockForUpdate()->with('lignes')->findOrFail($commande->id);
            if ($commande->statut !== 'validee') {
                throw new RegleMetier("La commande {$commande->numero} n'est pas prête à préparer (statut : {$commande->statut}).");
            }
            if (empty($lignes)) {
                throw new RegleMetier('Le BL ne contient aucune ligne.');
            }

            $bl = BonLivraison::create([
                'numero' => $this->num->document('BL'),
                'commande_id' => $commande->id,
                'client_id' => $commande->client_id,
                'date' => now()->toDateString(),
                'statut' => 'prepare',
                'mode_livraison' => $commande->mode_livraison,
                'a_facturer' => $commande->a_facturer,
                'livreur_id' => $livreurId,
                'user_id' => $user->id,
            ]);

            $dejaServi = $this->quantitesServies($commande);
            $total = 0;
            foreach ($lignes as $i => $l) {
                $cl = $commande->lignes->firstWhere('id', (int) $l['commande_ligne_id']);
                if (! $cl) {
                    throw new RegleMetier('Ligne '.($i + 1).' : ligne de commande inconnue.');
                }
                $lot = Lot::findOrFail($l['lot_id']);
                $n = (int) $l['quantite'];
                $this->verifierLotPourLigne($lot, $cl, $i);
                if ($n <= 0) {
                    throw new RegleMetier('Ligne '.($i + 1).' : quantité invalide.');
                }
                $dejaServi[$cl->id] = ($dejaServi[$cl->id] ?? 0) + $n;
                if ($dejaServi[$cl->id] > $cl->quantite) {
                    throw new RegleMetier('Ligne '.($i + 1).' : quantité supérieure à la commande.');
                }
                $emp = Emplacement::findOrFail($l['emplacement_id']);
                if ($emp->type !== 'stockage') {
                    throw new RegleMetier("Ligne ".($i + 1)." : impossible de livrer depuis un emplacement {$emp->type}.");
                }

                $montant = round((float) $cl->prix_unitaire_ttc * $n * (1 - (float) $cl->remise_pct / 100), 2);
                $bl->lignes()->create([
                    'commande_ligne_id' => $cl->id,
                    'article_id' => $cl->article_id,
                    'format_id' => $cl->format_id,
                    'lot_id' => $lot->id,
                    'emplacement_id' => $emp->id,
                    'poids_unitaire_kg' => $cl->poids_unitaire_kg,
                    'quantite' => $n,
                    'prix_unitaire_ttc' => $cl->prix_unitaire_ttc,
                    'remise_pct' => $cl->remise_pct,
                    'montant_ttc' => $montant,
                ]);
                $total += $montant;
                $this->stock->sortirLot($lot, $emp->id, $n, 'livraison', $bl);
            }
            $bl->update(['total_ttc' => round($total, 2)]);

            $complet = $commande->lignes->every(fn ($cl) => ($dejaServi[$cl->id] ?? 0) >= $cl->quantite);
            if ($complet) {
                $commande->update(['statut' => 'preparee']);
            }

            Journal::log('bl.prepare', $bl, ['commande' => $commande->numero], $user->id);

            return $bl->load('lignes.lot');
        });
    }

    /** Confirmation de livraison (livreur, éventuellement hors-ligne) ou d'enlèvement à l'usine. Idempotent. */
    public function confirmerLivraison(BonLivraison $bl, User $user, array $data = []): BonLivraison
    {
        if ($bl->statut === 'livre') {
            return $bl;
        }
        if ($bl->statut !== 'prepare') {
            throw new RegleMetier("Le BL {$bl->numero} ne peut pas être confirmé (statut : {$bl->statut}).");
        }
        $bl->update([
            'statut' => 'livre',
            'livre_le' => isset($data['livre_le']) ? Carbon::parse($data['livre_le']) : now(),
            'livraison_confirmee_par' => $user->id,
            'signature_path' => $data['signature_path'] ?? null,
            'photo_path' => $data['photo_path'] ?? null,
        ]);
        Journal::log('bl.livre', $bl, [], $user->id);
        $this->marquerCommandeLivree($bl);

        return $bl;
    }

    /** Annulation d'un BL non livré : la marchandise revient à son emplacement. */
    public function annuler(BonLivraison $bl, User $user): BonLivraison
    {
        return DB::transaction(function () use ($bl, $user) {
            $bl = BonLivraison::lockForUpdate()->with('lignes.lot')->findOrFail($bl->id);
            if ($bl->statut !== 'prepare') {
                throw new RegleMetier('Seul un BL préparé et non livré peut être annulé.');
            }
            foreach ($bl->lignes as $l) {
                $this->stock->entrerLot($l->lot, $l->emplacement_id, $l->quantite, 'annulation_bl', $bl);
            }
            $bl->update(['statut' => 'annule']);
            // Une commande préparée redevient à préparer ; une commande soldée reste soldée.
            if ($bl->commande && $bl->commande->statut === 'preparee') {
                $bl->commande->update(['statut' => 'validee']);
            }
            Journal::log('bl.annule', $bl, [], $user->id);

            return $bl;
        });
    }

    /** Commande entièrement préparée dont tous les BL non annulés sont livrés : elle passe « livrée ». */
    private function marquerCommandeLivree(BonLivraison $bl): void
    {
        $commande = $bl->commande_id ? Commande::find($bl->commande_id) : null;
        if (! $commande || $commande->statut !== 'preparee') {
            return;
        }
        $restants = $commande->bonsLivraison()->whereNotIn('statut', ['livre', 'annule'])->exists();
        if (! $restants) {
            $commande->update(['statut' => 'livree']);
        }
    }

    private function verifierLotPourLigne(Lot $lot, $cl, int $i): void
    {
        $p = 'Ligne '.($i + 1).' : ';
        if ($lot->type !== Lot::INTERNE) {
            throw new RegleMetier($p."le lot {$lot->numero} n'est pas un lot conditionné.");
        }
        if ($lot->estBloque()) {
            throw new RegleMetier($p."le lot {$lot->numero} est BLOQUÉ ({$lot->motif_blocage}).");
        }
        if ($lot->dlu && $lot->dlu->lt(now()->startOfDay())) {
            throw new RegleMetier($p."le lot {$lot->numero} est périmé (DLU {$lot->dlu->format('d/m/Y')}).");
        }
        if ($lot->article_id !== $cl->article_id || $lot->format_id !== $cl->format_id
            || abs((float) $lot->poids_unitaire_kg - (float) $cl->poids_unitaire_kg) > 0.0005) {
            throw new RegleMetier($p."le lot {$lot->numero} ne correspond pas à l'article / format commandé.");
        }
    }

    /** @return array<int,int> quantités déjà servies par ligne de commande (BL non annulés) */
    private function quantitesServies(Commande $commande): array
    {
        return DB::table('bl_lignes')
            ->join('bons_livraison', 'bons_livraison.id', '=', 'bl_lignes.bon_livraison_id')
            ->where('bons_livraison.commande_id', $commande->id)
            ->where('bons_livraison.statut', '!=', 'annule')
            ->groupBy('bl_lignes.commande_ligne_id')
            ->selectRaw('bl_lignes.commande_ligne_id as id, sum(bl_lignes.quantite) as q')
            ->pluck('q', 'id')->map(fn ($v) => (int) $v)->all();
    }
}
