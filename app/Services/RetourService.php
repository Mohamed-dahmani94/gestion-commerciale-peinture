<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\BlLigne;
use App\Models\Emplacement;
use App\Models\Lot;
use App\Models\Reglement;
use App\Models\Retour;
use App\Models\RetourLigne;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Retours clients :
 *  1. declarer()    : saisi par l'admin, le commercial ou le livreur (même hors-ligne)
 *  2. receptionner(): la marchandise arrive à l'usine, entre en QUARANTAINE ;
 *                     remboursement : avoir sur le crédit du client, l'excédent en espèces
 *  3. decider()     : par ligne, remise en stock (même lot) ou rebut
 */
class RetourService
{
    public function __construct(
        private Numerotation $num,
        private StockService $stock,
        private CompteClientService $compte,
    ) {}

    /** $data = [ uuid?, client_id, bon_livraison_id?, date?, motif?, saisie_hors_ligne?, lignes: [ { lot_id, quantite, bl_ligne_id? } ] ] */
    public function declarer(array $data, User $user): Retour
    {
        if (! empty($data['uuid']) && ($r = Retour::where('uuid', $data['uuid'])->first())) {
            return $r->load('lignes');
        }

        return DB::transaction(function () use ($data, $user) {
            $date = Carbon::parse($data['date'] ?? now());
            $retour = Retour::create([
                'uuid' => $data['uuid'] ?? (string) Str::uuid(),
                'numero' => $this->num->document('RT', 5, $date),
                'client_id' => $data['client_id'],
                'bon_livraison_id' => $data['bon_livraison_id'] ?? null,
                'date' => $date,
                'statut' => 'declare',
                'motif' => $data['motif'] ?? null,
                'saisie_hors_ligne' => (bool) ($data['saisie_hors_ligne'] ?? false),
                'user_id' => $user->id,
            ]);

            $total = 0;
            foreach ($data['lignes'] as $i => $l) {
                $lot = Lot::findOrFail($l['lot_id']);
                $n = (int) $l['quantite'];
                if ($n <= 0) {
                    throw new RegleMetier('Ligne '.($i + 1).' : quantité invalide.');
                }

                // Le lot doit avoir été livré à ce client, et on ne peut pas rendre plus que livré
                $livres = BlLigne::where('lot_id', $lot->id)
                    ->whereHas('bonLivraison', fn ($q) => $q->where('client_id', $retour->client_id)->where('statut', '!=', 'annule'));
                $qLivree = (int) (clone $livres)->sum('quantite');
                if ($qLivree === 0) {
                    throw new RegleMetier("Le lot {$lot->numero} n'a jamais été livré à ce client.");
                }
                $qRendue = (int) RetourLigne::where('lot_id', $lot->id)
                    ->whereHas('retour', fn ($q) => $q->where('client_id', $retour->client_id))->sum('quantite');
                if ($qRendue + $n > $qLivree) {
                    throw new RegleMetier("Lot {$lot->numero} : {$qLivree} livrés, ".($qRendue)." déjà retournés, impossible d'en retourner {$n}.");
                }

                // Le prix remboursé vient de la ligne de BL : elle doit porter ce lot et avoir été livrée à ce client
                $blLigne = ! empty($l['bl_ligne_id'])
                    ? (clone $livres)->whereKey($l['bl_ligne_id'])->first()
                    : (clone $livres)->latest('id')->first();
                if (! $blLigne) {
                    throw new RegleMetier('Ligne '.($i + 1)." : cette ligne de BL ne correspond pas au lot {$lot->numero} livré à ce client.");
                }
                $pu = round((float) $blLigne->prix_unitaire_ttc * (1 - (float) $blLigne->remise_pct / 100), 2);
                $montant = round($pu * $n, 2);
                $retour->lignes()->create([
                    'bl_ligne_id' => $blLigne->id,
                    'lot_id' => $lot->id,
                    'quantite' => $n,
                    'prix_unitaire_ttc' => $pu,
                    'montant_ttc' => $montant,
                ]);
                $total += $montant;
            }
            $retour->update(['montant_ttc' => round($total, 2)]);
            Journal::log('retour.declare', $retour, [], $user->id);

            return $retour->load('lignes');
        });
    }

    /**
     * Arrivée de la marchandise à l'usine.
     * $mode : null = automatique (avoir si le client a du crédit, l'excédent en espèces),
     *         'avoir' = tout en avoir, 'especes' = tout remboursé en espèces.
     */
    public function receptionner(Retour $retour, int $emplacementQuarantaineId, User $user, ?string $mode = null): Retour
    {
        return DB::transaction(function () use ($retour, $emplacementQuarantaineId, $user, $mode) {
            $retour = Retour::lockForUpdate()->with('lignes.lot')->findOrFail($retour->id);
            if ($retour->statut !== 'declare') {
                throw new RegleMetier("Le retour {$retour->numero} a déjà été réceptionné.");
            }
            $emp = Emplacement::findOrFail($emplacementQuarantaineId);
            if ($emp->type !== 'quarantaine') {
                throw new RegleMetier('Les retours doivent entrer dans un emplacement de quarantaine.');
            }

            foreach ($retour->lignes as $l) {
                $this->stock->entrerLot($l->lot, $emp->id, $l->quantite, 'retour_client', $retour);
                $l->update(['emplacement_id' => $emp->id]);
            }

            // Le retour vaut toujours avoir ; la partie non couverte par le crédit est rendue en espèces.
            $solde = $this->compte->solde($retour->client_id); // avant prise en compte du retour
            $montant = (float) $retour->montant_ttc;
            $especes = match ($mode) {
                'avoir' => 0.0,
                'especes' => $montant,
                default => round(max(0, $montant - max(0, $solde)), 2),
            };
            $modeFinal = $especes <= 0 ? 'avoir' : ($especes >= $montant ? 'especes' : 'mixte');

            $retour->update([
                'statut' => 'recu',
                'recu_par' => $user->id,
                'recu_le' => now(),
                'mode_remboursement' => $modeFinal,
            ]);

            if ($especes > 0) {
                Reglement::create([
                    'uuid' => (string) Str::uuid(),
                    'numero' => $this->num->document('RG'),
                    'client_id' => $retour->client_id,
                    'date' => now()->toDateString(),
                    'mode' => 'especes',
                    'montant' => -$especes,
                    'retour_id' => $retour->id,
                    'user_id' => $user->id,
                    'notes' => "Remboursement retour {$retour->numero}",
                ]);
            }

            Journal::log('retour.recu', $retour, ['mode' => $modeFinal, 'especes' => $especes], $user->id);

            return $retour->fresh('lignes');
        });
    }

    /** $decision : remis_en_stock (avec emplacement de stockage) | rebut */
    public function decider(RetourLigne $ligne, string $decision, User $user, ?int $emplacementDestinationId = null): RetourLigne
    {
        return DB::transaction(function () use ($ligne, $decision, $user, $emplacementDestinationId) {
            $ligne = RetourLigne::lockForUpdate()->with('lot', 'retour')->findOrFail($ligne->id);
            if ($ligne->retour->statut === 'declare') {
                throw new RegleMetier('Réceptionnez d\'abord le retour à l\'usine.');
            }
            if ($ligne->decision !== 'en_attente') {
                throw new RegleMetier('Une décision a déjà été prise pour cette ligne.');
            }

            if ($decision === 'remis_en_stock') {
                $dest = Emplacement::findOrFail($emplacementDestinationId);
                if ($dest->type !== 'stockage') {
                    throw new RegleMetier('Choisissez un emplacement de stockage.');
                }
                $this->stock->transfererLot($ligne->lot, $ligne->emplacement_id, $dest->id, $ligne->quantite, 'Retour '.$ligne->retour->numero.' remis en stock');
                $ligne->emplacement_id = $dest->id;
            } elseif ($decision === 'rebut') {
                $this->stock->sortirLot($ligne->lot, $ligne->emplacement_id, $ligne->quantite, 'rebut', $ligne->retour, 'Retour '.$ligne->retour->numero);
            } else {
                throw new RegleMetier('Décision inconnue.');
            }

            $ligne->decision = $decision;
            $ligne->decide_par = $user->id;
            $ligne->decide_le = now();
            $ligne->save();

            if (! $ligne->retour->lignes()->where('decision', 'en_attente')->exists()) {
                $ligne->retour->update(['statut' => 'traite']);
            }
            Journal::log('retour.decision', $ligne->retour, ['lot' => $ligne->lot->numero, 'decision' => $decision], $user->id);

            return $ligne;
        });
    }
}
