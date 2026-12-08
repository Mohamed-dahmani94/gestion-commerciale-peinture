<?php

namespace App\Services;

use App\Models\Lot;
use Illuminate\Support\Facades\DB;

/**
 * Traçabilité :
 *  - aval  (descendante) : lot -> lots dérivés -> BL -> clients
 *  - amont (ascendante)  : lot -> lots sources -> réception -> fournisseur
 */
class TracabiliteService
{
    /** @return array<int,int> le lot et tous les lots fabriqués à partir de lui */
    public function idsAval(int $lotId): array
    {
        return $this->parcourir($lotId, 'source_lot_id', 'lot_id');
    }

    /** @return array<int,int> le lot et tous ses lots sources */
    public function idsAmont(int $lotId): array
    {
        return $this->parcourir($lotId, 'lot_id', 'source_lot_id');
    }

    public function aval(Lot $lot): array
    {
        $ids = $this->idsAval($lot->id);
        $lots = Lot::with('article.produit', 'article.couleur', 'format')->whereIn('id', $ids)->get()->keyBy('id');

        $livraisons = DB::table('bl_lignes')
            ->join('bons_livraison as bl', 'bl.id', '=', 'bl_lignes.bon_livraison_id')
            ->join('clients as c', 'c.id', '=', 'bl.client_id')
            ->join('lots as l', 'l.id', '=', 'bl_lignes.lot_id')
            ->whereIn('bl_lignes.lot_id', $ids)
            ->where('bl.statut', '!=', 'annule')
            ->orderBy('c.nom')->orderBy('bl.date')
            ->select([
                'c.id as client_id', 'c.code as client_code', 'c.nom as client_nom', 'c.telephone as client_telephone',
                'c.adresse as client_adresse', 'c.wilaya as client_wilaya',
                'bl.id as bl_id', 'bl.numero as bl_numero', 'bl.date as bl_date', 'bl.statut as bl_statut',
                'l.numero as lot_numero', 'bl_lignes.quantite', 'bl_lignes.poids_unitaire_kg',
            ])->get();

        $retours = DB::table('retour_lignes')
            ->join('retours as r', 'r.id', '=', 'retour_lignes.retour_id')
            ->join('lots as l', 'l.id', '=', 'retour_lignes.lot_id')
            ->whereIn('retour_lignes.lot_id', $ids)
            ->select('r.client_id', 'r.numero', 'r.date', 'l.numero as lot_numero', 'retour_lignes.quantite', 'retour_lignes.decision')
            ->get();

        $clients = $livraisons->groupBy('client_id')->map(function ($rows) use ($retours) {
            $f = $rows->first();

            return [
                'client_id' => $f->client_id,
                'code' => $f->client_code,
                'nom' => $f->client_nom,
                'telephone' => $f->client_telephone,
                'adresse' => trim(($f->client_adresse ?? '').' '.($f->client_wilaya ?? '')),
                'quantite_bidons' => (int) $rows->sum('quantite'),
                'quantite_kg' => round($rows->sum(fn ($r) => $r->quantite * $r->poids_unitaire_kg), 3),
                'livraisons' => $rows->map(fn ($r) => [
                    'bl_id' => $r->bl_id, 'bl_numero' => $r->bl_numero, 'date' => $r->bl_date,
                    'statut' => $r->bl_statut, 'lot' => $r->lot_numero, 'quantite' => (int) $r->quantite,
                ])->values(),
                'retours' => $retours->where('client_id', $f->client_id)->values(),
            ];
        })->values();

        $enStock = DB::table('stocks')
            ->join('emplacements as e', 'e.id', '=', 'stocks.emplacement_id')
            ->join('depots as d', 'd.id', '=', 'e.depot_id')
            ->join('lots as l', 'l.id', '=', 'stocks.lot_id')
            ->whereIn('stocks.lot_id', $ids)->where('stocks.quantite', '>', 0)
            ->select('l.numero as lot', 'd.code as depot', 'e.code as emplacement', 'e.type', 'stocks.quantite')
            ->get();

        return [
            'lot' => $this->resumeLot($lot),
            'lots_concernes' => $lots->values()->map(fn ($l) => $this->resumeLot($l)),
            'nb_clients' => $clients->count(),
            'clients' => $clients,
            'stock_restant' => $enStock,
        ];
    }

    public function amont(Lot $lot): array
    {
        $ids = $this->idsAmont($lot->id);
        $lots = Lot::with(['article.produit', 'article.couleur', 'format', 'fournisseur',
            'receptionLigne.reception', 'conditionnement.user', 'fabrication.user', 'origines.source'])
            ->whereIn('id', $ids)->get();

        return [
            'lot' => $this->resumeLot($lot),
            'conditionnement' => $lot->conditionnement ? [
                'numero' => $lot->conditionnement->numero,
                'date' => $lot->conditionnement->date?->toDateString(),
                'par' => $lot->conditionnement->user?->name,
                'perte_kg' => (float) $lot->conditionnement->perte_kg,
            ] : null,
            'composition' => $lot->origines()->with('source.article.produit', 'source.article.couleur')->get()->map(fn ($o) => [
                'lot_id' => $o->source_lot_id, 'lot' => $o->source->numero, 'quantite_kg' => (float) $o->quantite_kg,
                'article' => $o->source->article?->libelle(),
            ]),
            // Ordres de fabrication traversés (lot fabriqué lui-même ou vrac fabriqué dont il est issu)
            'fabrications' => $lots->where('type', Lot::FABRICATION)->filter(fn ($l) => $l->fabrication)->values()->map(fn ($l) => [
                'id' => $l->fabrication->id,
                'numero' => $l->fabrication->numero,
                'lot' => $l->numero,
                'date' => $l->fabrication->date?->toDateString(),
                'par' => $l->fabrication->user?->name,
                'quantite_kg' => (float) $l->fabrication->quantite_produite_kg,
            ]),
            // Lots achetés (vrac ou négoce) : ils portent la réception et le fournisseur
            'origines_fournisseur' => $lots->filter(fn ($l) => $l->reception_ligne_id !== null)->values()->map(fn ($l) => [
                'lot' => $l->numero,
                'numero_lot_fournisseur' => $l->numero_lot_fournisseur,
                'fournisseur' => $l->fournisseur?->raison_sociale,
                'fournisseur_telephone' => $l->fournisseur?->telephone,
                'reception' => $l->receptionLigne?->reception?->numero,
                'date_reception' => $l->receptionLigne?->reception?->date?->toDateString(),
                'reference_fournisseur' => $l->receptionLigne?->reception?->reference_fournisseur,
                'dlu' => $l->dlu?->toDateString(),
                'statut' => $l->statut,
            ]),
        ];
    }

    public function resumeLot(Lot $lot): array
    {
        $lot->loadMissing('article.produit', 'article.couleur', 'format');

        return [
            'id' => $lot->id,
            'numero' => $lot->numero,
            'type' => $lot->type,
            'article_id' => $lot->article_id,
            'format_id' => $lot->format_id,
            'produit' => $lot->article->produit->nom_fr,
            'produit_ar' => $lot->article->produit->nom_ar,
            'nature' => $lot->article->nature,
            'couleur' => $lot->article->couleur?->nom_fr,
            'couleur_ar' => $lot->article->couleur?->nom_ar,
            'couleur_hex' => $lot->article->couleur?->hex,
            'fabrication_id' => $lot->fabrication_id,
            'format' => $lot->format?->libelle,
            'poids_unitaire_kg' => $lot->poids_unitaire_kg !== null ? (float) $lot->poids_unitaire_kg : null,
            'numero_lot_fournisseur' => $lot->numero_lot_fournisseur,
            'date_fabrication' => $lot->date_fabrication?->toDateString(),
            'dlu' => $lot->dlu?->toDateString(),
            'quantite_initiale' => (float) $lot->quantite_initiale,
            'unite' => $lot->type === Lot::INTERNE ? 'bidon' : 'kg',
            'stock' => $lot->stockTotal(),
            'statut' => $lot->statut,
            'motif_blocage' => $lot->motif_blocage,
        ];
    }

    /** Parcours en largeur du graphe lot_origines. */
    private function parcourir(int $depart, string $de, string $vers): array
    {
        $vus = [$depart => true];
        $file = [$depart];
        while ($file) {
            $suivants = DB::table('lot_origines')->whereIn($de, $file)->pluck($vers)->all();
            $file = [];
            foreach ($suivants as $id) {
                if (! isset($vus[$id])) {
                    $vus[$id] = true;
                    $file[] = $id;
                }
            }
        }

        return array_keys($vus);
    }
}
