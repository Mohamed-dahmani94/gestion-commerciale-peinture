<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BonLivraison;
use App\Models\Client;
use App\Models\Fournisseur;
use App\Models\MouvementTresorerie;
use App\Models\Reglement;
use App\Models\Retour;
use Illuminate\Support\Facades\DB;

/** Soldes de tous les clients (ce qu'ils nous doivent) et fournisseurs (ce qu'on leur doit). */
class SoldeController extends Controller
{
    public function index()
    {
        $somme = fn ($q, $col) => $q->groupBy('client_id')->selectRaw("client_id, SUM({$col}) as s")->pluck('s', 'client_id');
        $livre = $somme(BonLivraison::where('statut', '!=', 'annule'), 'total_ttc');
        $regle = $somme(Reglement::query(), 'montant');
        $avoirs = $somme(Retour::whereIn('statut', ['recu', 'traite']), 'montant_ttc');
        $dernierBl = BonLivraison::where('statut', '!=', 'annule')->groupBy('client_id')->selectRaw('client_id, MAX(date) as d')->pluck('d', 'client_id');
        $dernierReg = Reglement::where('montant', '>', 0)->groupBy('client_id')->selectRaw('client_id, MAX(date) as d')->pluck('d', 'client_id');

        $clients = Client::with('commercial:id,name')->get(['id', 'code', 'nom', 'telephone', 'wilaya', 'plafond_credit', 'commercial_id', 'actif'])
            ->map(function ($c) use ($livre, $regle, $avoirs, $dernierBl, $dernierReg) {
                $ventes = (float) ($livre[$c->id] ?? 0);
                $payes = (float) ($regle[$c->id] ?? 0) + (float) ($avoirs[$c->id] ?? 0);

                return [
                    'id' => $c->id, 'code' => $c->code, 'nom' => $c->nom, 'telephone' => $c->telephone, 'wilaya' => $c->wilaya,
                    'commercial' => $c->commercial?->name, 'actif' => $c->actif,
                    'ventes' => round($ventes, 2), 'paye' => round($payes, 2), 'solde' => round($ventes - $payes, 2),
                    'plafond' => (float) $c->plafond_credit,
                    'dernier_bl' => $dernierBl[$c->id] ?? null, 'dernier_reglement' => $dernierReg[$c->id] ?? null,
                ];
            })->sortByDesc('solde')->values();

        $achats = DB::table('receptions')->groupBy('fournisseur_id')->selectRaw('fournisseur_id, SUM(montant_ttc) as s, MAX(date) as d')->get()->keyBy('fournisseur_id');
        $payes = MouvementTresorerie::where('type', 'paiement_fournisseur')->where('annule', false)->groupBy('fournisseur_id')
            ->selectRaw('fournisseur_id, SUM(montant) as s, MAX(date) as d')->get()->keyBy('fournisseur_id');
        $fournisseurs = Fournisseur::get(['id', 'code', 'raison_sociale', 'telephone', 'actif'])->map(function ($f) use ($achats, $payes) {
            $a = (float) ($achats[$f->id]->s ?? 0);
            $p = -(float) ($payes[$f->id]->s ?? 0);

            return [
                'id' => $f->id, 'code' => $f->code, 'nom' => $f->raison_sociale, 'telephone' => $f->telephone, 'actif' => $f->actif,
                'achats' => round($a, 2), 'paye' => round($p, 2), 'solde' => round($a - $p, 2),
                'derniere_reception' => $achats[$f->id]->d ?? null, 'dernier_paiement' => $payes[$f->id]->d ?? null,
            ];
        })->sortByDesc('solde')->values();

        return [
            'clients' => $clients,
            'fournisseurs' => $fournisseurs,
            'totaux' => [
                'a_recevoir' => round($clients->where('solde', '>', 0)->sum('solde'), 2),
                'avances_clients' => round(-$clients->where('solde', '<', 0)->sum('solde'), 2),
                'a_payer' => round($fournisseurs->where('solde', '>', 0)->sum('solde'), 2),
                'avances_fournisseurs' => round(-$fournisseurs->where('solde', '<', 0)->sum('solde'), 2),
            ],
        ];
    }
}
