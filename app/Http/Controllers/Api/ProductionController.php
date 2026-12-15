<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conditionnement;
use App\Models\Reception;
use App\Services\ConditionnementService;
use App\Services\ReceptionService;
use Illuminate\Http\Request;

/** Réceptions fournisseur et conditionnements (usine). */
class ProductionController extends Controller
{
    public function receptions(Request $request)
    {
        return Reception::with('fournisseur:id,raison_sociale', 'depot:id,code', 'user:id,name')
            ->when($request->fournisseur_id, fn ($q, $v) => $q->where('fournisseur_id', $v))
            ->latest('date')->latest('id')->paginate(50);
    }

    public function reception(Reception $reception)
    {
        return $reception->load('fournisseur', 'depot', 'user:id,name', 'lignes.lot', 'lignes.format', 'lignes.article.produit', 'lignes.article.couleur', 'lignes.composant', 'lignes.emplacement')
            ->setAttribute('societe', \App\Services\Societe::get());
    }

    public function creerReception(Request $request, ReceptionService $svc)
    {
        $data = $request->validate([
            'fournisseur_id' => 'required|exists:fournisseurs,id',
            'depot_id' => 'required|exists:depots,id',
            'date' => 'required|date',
            'reference_fournisseur' => 'nullable|string|max:60',
            'notes' => 'nullable|string',
            'montant_ttc' => 'nullable|numeric|min:0',
            'lignes' => 'required|array|min:1',
            'lignes.*.type' => 'required|in:vrac,negoce,composant',
            'lignes.*.article_id' => 'required_if:lignes.*.type,vrac,negoce|nullable|exists:articles,id',
            'lignes.*.format_id' => 'required_if:lignes.*.type,negoce|nullable|exists:formats,id',
            'lignes.*.poids_unitaire_kg' => 'nullable|numeric|gt:0',
            'lignes.*.composant_id' => 'required_if:lignes.*.type,composant|nullable|exists:composants,id',
            'lignes.*.numero_lot_fournisseur' => 'required_if:lignes.*.type,vrac|nullable|string|max:60',
            'lignes.*.dlu' => 'nullable|date',
            'lignes.*.date_fabrication' => 'nullable|date',
            'lignes.*.conditionnement_fournisseur' => 'nullable|string|max:40',
            'lignes.*.nb_colis' => 'nullable|integer|min:0',
            'lignes.*.quantite' => 'required|numeric|gt:0',
            'lignes.*.unite' => 'nullable|in:kg,L',
            'lignes.*.prix_unitaire' => 'nullable|numeric|min:0',
            'lignes.*.emplacement_id' => 'required|exists:emplacements,id',
        ]);

        return response()->json($svc->creer($data), 201);
    }

    public function conditionnements(Request $request)
    {
        return Conditionnement::with('article.produit', 'article.couleur', 'user:id,name', 'lots.format')
            ->when($request->article_id, fn ($q, $v) => $q->where('article_id', $v))
            ->latest('date')->latest('id')->paginate(50);
    }

    public function conditionnement(Conditionnement $conditionnement)
    {
        return $conditionnement->load('article.produit', 'article.couleur', 'user:id,name', 'lots.format', 'sources.lot');
    }

    public function conditionner(Request $request, ConditionnementService $svc)
    {
        $data = $request->validate([
            'article_id' => 'required|exists:articles,id',
            'date' => 'nullable|date',
            'notes' => 'nullable|string',
            'depot_emballages_id' => 'nullable|exists:depots,id',
            'sources' => 'required|array|min:1',
            'sources.*.lot_id' => 'required|exists:lots,id',
            'sources.*.emplacement_id' => 'required|exists:emplacements,id',
            'sources.*.quantite_kg' => 'required|numeric|gt:0',
            'sorties' => 'required|array|min:1',
            'sorties.*.format_id' => 'required|exists:formats,id',
            'sorties.*.quantite' => 'required|integer|min:1',
            'sorties.*.poids_unitaire_kg' => 'nullable|numeric|gt:0',
            'sorties.*.emplacement_id' => 'required|exists:emplacements,id',
        ]);

        return response()->json($svc->executer($data), 201);
    }
}
