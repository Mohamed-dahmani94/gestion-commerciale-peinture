<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\Article;
use App\Models\Emplacement;
use App\Models\Fabrication;
use App\Models\Lot;
use App\Models\LotOrigine;
use App\Models\Recette;
use App\Models\Stock;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fabrication : transforme des matières premières (lots vrac) en un lot vrac de produit fini,
 * ensuite mis en bidons par le conditionnement. Traçabilité : le lot fabriqué garde ses lots sources.
 */
class FabricationService
{
    public function __construct(private Numerotation $num, private StockService $stock) {}

    /**
     * Besoins d'une recette pour une quantité à produire, avec lots proposés (DLU la plus proche d'abord).
     *
     * @return array{recette: Recette, coefficient: float, lignes: array}
     */
    public function besoins(Recette $recette, float $quantiteKg): array
    {
        $recette->load('lignes.article.produit', 'lignes.article.couleur', 'article.produit', 'article.couleur');
        $coef = (float) $recette->quantite_base_kg > 0 ? $quantiteKg / (float) $recette->quantite_base_kg : 0;

        $lignes = $recette->lignes->map(function ($l) use ($coef) {
            $besoin = round((float) $l->quantite_kg * $coef, 3);
            $dispos = $this->lotsDisponibles($l->article_id);
            $reste = $besoin;
            $lots = $dispos->map(function ($s) use (&$reste) {
                $pris = round(max(0, min($reste, (float) $s->quantite)), 3);
                $reste = round($reste - $pris, 3);

                return [
                    'lot_id' => $s->lot_id, 'lot' => $s->numero, 'numero_lot_fournisseur' => $s->numero_lot_fournisseur,
                    'dlu' => $s->dlu, 'emplacement_id' => $s->emplacement_id, 'emplacement' => $s->depot_code.'/'.$s->emp_code,
                    'stock' => (float) $s->quantite, 'propose' => $pris,
                ];
            })->values();

            return [
                'article_id' => $l->article_id,
                'article' => $l->article,
                'quantite_kg' => $besoin,
                'disponible_kg' => round((float) $dispos->sum('quantite'), 3),
                'manque_kg' => max(0, $reste),
                'lots' => $lots,
            ];
        })->values()->all();

        return ['recette' => $recette, 'coefficient' => round($coef, 6), 'lignes' => $lignes];
    }

    /** Lots vrac disponibles (non bloqués, emplacement de stockage) d'un article, DLU la plus proche d'abord. */
    public function lotsDisponibles(int $articleId)
    {
        return Stock::query()
            ->join('lots', 'lots.id', '=', 'stocks.lot_id')
            ->join('emplacements', 'emplacements.id', '=', 'stocks.emplacement_id')
            ->join('depots', 'depots.id', '=', 'emplacements.depot_id')
            ->whereIn('lots.type', Lot::VRAC)
            ->where('lots.statut', Lot::DISPONIBLE)
            ->where('lots.article_id', $articleId)
            ->where('emplacements.type', 'stockage')
            ->where('stocks.quantite', '>', 0)
            ->orderByRaw('lots.dlu is null')->orderBy('lots.dlu')->orderBy('lots.id')
            ->get(['stocks.lot_id', 'stocks.emplacement_id', 'stocks.quantite', 'lots.numero', 'lots.numero_lot_fournisseur', 'lots.dlu',
                'emplacements.code as emp_code', 'depots.code as depot_code']);
    }

    /**
     * $data = [ article_id, recette_id?, date?, quantite_prevue_kg?, quantite_produite_kg, emplacement_id, dlu?, notes?,
     *           consommations: [ { lot_id, emplacement_id, quantite_kg } ] ]
     */
    public function fabriquer(array $data): Fabrication
    {
        return DB::transaction(function () use ($data) {
            $date = Carbon::parse($data['date'] ?? now());
            $article = Article::findOrFail($data['article_id']);
            if ($article->nature === Article::MATIERE) {
                throw new RegleMetier('Choisissez un produit fini : une matière première ne se fabrique pas.');
            }
            $recette = ! empty($data['recette_id']) ? Recette::findOrFail($data['recette_id']) : null;
            if ($recette && $recette->article_id !== $article->id) {
                throw new RegleMetier('La recette ne correspond pas au produit choisi.');
            }

            $emp = Emplacement::findOrFail($data['emplacement_id']);
            if ($emp->type !== 'stockage') {
                throw new RegleMetier('Le produit fabriqué doit entrer dans un emplacement de stockage.');
            }

            $produite = round((float) ($data['quantite_produite_kg'] ?? 0), 3);
            if ($produite <= 0) {
                throw new RegleMetier('Indiquez la quantité réellement obtenue (kg).');
            }

            // Matières consommées (regroupées par lot et emplacement)
            $conso = [];
            foreach ($data['consommations'] ?? [] as $c) {
                $kg = round((float) $c['quantite_kg'], 3);
                if ($kg <= 0) {
                    continue;
                }
                $cle = $c['lot_id'].'-'.$c['emplacement_id'];
                $conso[$cle] = ['lot_id' => (int) $c['lot_id'], 'emplacement_id' => (int) $c['emplacement_id'], 'kg' => round(($conso[$cle]['kg'] ?? 0) + $kg, 3)];
            }
            if (! $conso) {
                throw new RegleMetier('Indiquez au moins une matière première consommée.');
            }

            $consomme = 0.0;
            foreach ($conso as &$c) {
                $lot = Lot::lockForUpdate()->findOrFail($c['lot_id']);
                if (! $lot->estVrac()) {
                    throw new RegleMetier("Le lot {$lot->numero} n'est pas un lot en vrac.");
                }
                if ($lot->estBloque()) {
                    throw new RegleMetier("Le lot {$lot->numero} est bloqué : {$lot->motif_blocage}");
                }
                $c['lot'] = $lot;
                $consomme += $c['kg'];
            }
            unset($c);
            $consomme = round($consomme, 3);

            $fab = Fabrication::create([
                'numero' => $this->num->document('OF', 5, $date),
                'recette_id' => $recette?->id,
                'article_id' => $article->id,
                'date' => $date,
                'quantite_prevue_kg' => $data['quantite_prevue_kg'] ?? null,
                'quantite_consommee_kg' => $consomme,
                'quantite_produite_kg' => $produite,
                'emplacement_id' => $emp->id,
                'notes' => $data['notes'] ?? null,
                'user_id' => auth()->id(),
            ]);

            foreach ($conso as $c) {
                $fab->consommations()->create(['lot_id' => $c['lot_id'], 'emplacement_id' => $c['emplacement_id'], 'quantite_kg' => $c['kg']]);
                $this->stock->sortirLot($c['lot'], $c['emplacement_id'], $c['kg'], 'fabrication_consommation', $fab);
            }

            // DLU : saisie, sinon la plus proche des matières utilisées
            $dlu = $data['dlu'] ?? collect($conso)->pluck('lot.dlu')->filter()->min();

            $lot = Lot::create([
                'numero' => $this->num->lotFabrication($date),
                'type' => Lot::FABRICATION,
                'statut' => Lot::DISPONIBLE,
                'article_id' => $article->id,
                'fabrication_id' => $fab->id,
                'date_fabrication' => $date,
                'dlu' => $dlu,
                'quantite_initiale' => $produite,
            ]);

            // Traçabilité : kg de chaque lot de matière dans le lot fabriqué
            foreach (collect($conso)->groupBy('lot_id') as $lotId => $rows) {
                LotOrigine::create(['lot_id' => $lot->id, 'source_lot_id' => $lotId, 'quantite_kg' => round($rows->sum('kg'), 3)]);
            }

            $this->stock->entrerLot($lot, $emp->id, $produite, 'fabrication_production', $fab);

            Journal::log('fabrication.creee', $fab, ['lot' => $lot->numero, 'kg' => $produite]);

            return $fab->load('lot', 'article.produit', 'article.couleur', 'consommations.lot.article.produit', 'emplacement.depot');
        });
    }
}
