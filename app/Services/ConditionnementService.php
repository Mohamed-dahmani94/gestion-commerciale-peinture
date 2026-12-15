<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\Conditionnement;
use App\Models\Emplacement;
use App\Models\Format;
use App\Models\Lot;
use App\Models\LotOrigine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Mise en bidons : consomme du vrac (un ou plusieurs lots fournisseur, même article)
 * et crée un lot interne par format produit.
 */
class ConditionnementService
{
    public function __construct(private Numerotation $num, private StockService $stock) {}

    /**
     * $data = [
     *   article_id, date?, notes?,
     *   sources: [ { lot_id, emplacement_id, quantite_kg } ],
     *   sorties: [ { format_id, quantite (nb bidons), poids_unitaire_kg? (format libre), emplacement_id } ],
     *   depot_emballages_id?  (dépôt où prendre les bidons vides ; défaut : dépôt de la 1re sortie)
     * ]
     */
    public function executer(array $data): Conditionnement
    {
        return DB::transaction(function () use ($data) {
            $date = Carbon::parse($data['date'] ?? now());
            $articleId = (int) $data['article_id'];

            if (empty($data['sources'])) {
                throw new RegleMetier('Choisissez au moins un lot source.');
            }
            if (empty($data['sorties'])) {
                throw new RegleMetier('Indiquez au moins un format produit.');
            }

            // 1. Contrôle des sources
            $sources = [];
            $consomme = 0.0;
            foreach ($data['sources'] as $s) {
                $lot = Lot::lockForUpdate()->findOrFail($s['lot_id']);
                if ($lot->article_id !== $articleId) {
                    throw new RegleMetier("Le lot {$lot->numero} n'est pas du même produit / couleur.");
                }
                if (! $lot->estVrac()) {
                    throw new RegleMetier("Le lot {$lot->numero} n'est pas un lot vrac.");
                }
                if ($lot->estBloque()) {
                    throw new RegleMetier("Le lot {$lot->numero} est bloqué : {$lot->motif_blocage}");
                }
                $kg = round((float) $s['quantite_kg'], 3);
                if ($kg <= 0) {
                    throw new RegleMetier("Quantité invalide pour le lot {$lot->numero}.");
                }
                $sources[] = ['lot' => $lot, 'emplacement_id' => (int) $s['emplacement_id'], 'kg' => $kg];
                $consomme += $kg;
            }

            // 2. Contrôle des sorties
            $sorties = [];
            $produit = 0.0;
            foreach ($data['sorties'] as $o) {
                $format = Format::findOrFail($o['format_id']);
                app(ColisageService::class)->verifierFormat(\App\Models\Article::findOrFail($articleId), $format->id, 'Conditionnement : ');
                $poids = $format->estLibre() ? (float) ($o['poids_unitaire_kg'] ?? 0) : (float) $format->poids_kg;
                if ($poids <= 0) {
                    throw new RegleMetier("Indiquez le poids du bidon pour le format {$format->libelle}.");
                }
                $n = (int) $o['quantite'];
                if ($n <= 0) {
                    throw new RegleMetier("Nombre de bidons invalide pour le format {$format->libelle}.");
                }
                $sorties[] = ['format' => $format, 'poids' => $poids, 'n' => $n, 'emplacement_id' => (int) $o['emplacement_id']];
                $produit += $poids * $n;
            }
            $produit = round($produit, 3);
            $consomme = round($consomme, 3);
            if ($produit > $consomme + 0.0005) {
                throw new RegleMetier("Quantité conditionnée ({$produit} kg) supérieure à la quantité prise ({$consomme} kg).");
            }

            $cond = Conditionnement::create([
                'numero' => $this->num->document('CD', 5, $date),
                'article_id' => $articleId,
                'date' => $date,
                'quantite_consommee_kg' => $consomme,
                'quantite_conditionnee_kg' => $produit,
                'perte_kg' => round($consomme - $produit, 3),
                'notes' => $data['notes'] ?? null,
                'user_id' => auth()->id(),
            ]);

            // 3. Sortie du vrac
            foreach ($sources as $s) {
                $cond->sources()->create(['lot_id' => $s['lot']->id, 'emplacement_id' => $s['emplacement_id'], 'quantite_kg' => $s['kg']]);
                $this->stock->sortirLot($s['lot'], $s['emplacement_id'], $s['kg'], 'conditionnement_consommation', $cond);
            }

            // DLU du lot interne = la plus proche des lots sources
            $dlu = collect($sources)->pluck('lot.dlu')->filter()->min();

            // 4. Un lot interne par format
            $depotEmballages = $data['depot_emballages_id'] ?? Emplacement::find($sorties[0]['emplacement_id'])?->depot_id;
            foreach ($sorties as $o) {
                $kgLot = $o['poids'] * $o['n'];
                $lot = Lot::create([
                    'numero' => $this->num->lotInterne($date),
                    'type' => Lot::INTERNE,
                    'statut' => Lot::DISPONIBLE,
                    'article_id' => $articleId,
                    'format_id' => $o['format']->id,
                    'poids_unitaire_kg' => $o['poids'],
                    'conditionnement_id' => $cond->id,
                    'date_fabrication' => $date,
                    'dlu' => $dlu,
                    'quantite_initiale' => $o['n'],
                ]);

                // Origines : chaque lot interne reçoit sa part de chaque source, au prorata
                foreach ($sources as $s) {
                    LotOrigine::create([
                        'lot_id' => $lot->id,
                        'source_lot_id' => $s['lot']->id,
                        'quantite_kg' => round($kgLot * $s['kg'] / $consomme, 3),
                    ]);
                }

                $this->stock->entrerLot($lot, $o['emplacement_id'], $o['n'], 'conditionnement_production', $cond);

                // Consommation des emballages du format
                foreach ($o['format']->composants as $comp) {
                    $this->consommerComposant($comp->id, (float) $comp->pivot->quantite * $o['n'], (int) $depotEmballages, $cond);
                }
            }

            Journal::log('conditionnement.execute', $cond, ['perte_kg' => $cond->perte_kg]);

            return $cond->load('lots.format', 'sources.lot');
        });
    }

    private function consommerComposant(int $composantId, float $besoin, int $depotId, Conditionnement $cond): void
    {
        $stocks = $this->stock->stocksComposantDansDepot($composantId, $depotId);
        foreach ($stocks as $st) {
            if ($besoin <= 0) {
                return;
            }
            $pris = min($besoin, max(0, (float) $st->quantite));
            if ($pris > 0) {
                $this->stock->sortirComposant($composantId, $st->emplacement_id, $pris, 'conditionnement_emballage', $cond);
                $besoin -= $pris;
            }
        }
        if ($besoin > 0) {
            // Pas assez d'emballages enregistrés : selon la config, négatif ou erreur
            $empId = $stocks->first()?->emplacement_id
                ?? Emplacement::where('depot_id', $depotId)->where('type', 'stockage')->value('id');
            if (! $empId) {
                throw new RegleMetier('Aucun emplacement de stockage dans le dépôt des emballages.');
            }
            $this->stock->sortirComposant($composantId, $empId, $besoin, 'conditionnement_emballage', $cond);
        }
    }
}
