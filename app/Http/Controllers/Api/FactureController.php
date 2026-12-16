<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Facture;
use App\Services\FactureService;
use Illuminate\Http\Request;

/** Factures clients (administrateur). */
class FactureController extends Controller
{
    public function index(Request $request)
    {
        return Facture::with('client:id,code,nom')
            ->when($request->client_id, fn ($q, $v) => $q->where('client_id', $v))
            ->latest('date')->latest('id')->paginate(50);
    }

    public function aFacturer(Request $request, FactureService $svc)
    {
        $d = $request->validate(['client_id' => 'required|exists:clients,id']);

        return $svc->aFacturer((int) $d['client_id']);
    }

    public function show(Facture $facture)
    {
        $facture->load('client', 'user:id,name', 'bonsLivraison.commande:id,numero',
            'bonsLivraison.lignes.lot:id,numero', 'bonsLivraison.lignes.article.produit', 'bonsLivraison.lignes.article.couleur', 'bonsLivraison.lignes.format');
        $taux = (float) $facture->taux_tva;
        foreach ($facture->bonsLivraison as $bl) {
            foreach ($bl->lignes as $l) {
                $l->setAttribute('montant_ht', FactureService::ht((float) $l->montant_ttc, $taux));
            }
        }

        return $facture->setAttribute('societe', \App\Services\Societe::get());
    }

    public function store(Request $request, FactureService $svc)
    {
        $d = $request->validate([
            'client_id' => 'required|exists:clients,id',
            'bon_livraison_ids' => 'required|array|min:1',
            'bon_livraison_ids.*' => 'integer',
            'date' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json($svc->creer((int) $d['client_id'], $d['bon_livraison_ids'], $request->user(), $d['date'] ?? null, $d['notes'] ?? null), 201);
    }
}
