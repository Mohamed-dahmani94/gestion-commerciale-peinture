<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BonLivraison;
use App\Models\Client;
use App\Models\Fournisseur;
use App\Models\MouvementTresorerie;
use App\Models\Reglement;
use App\Models\Retour;
use App\Services\ReleveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Soldes de tous les clients (ce qu'ils nous doivent) et fournisseurs (ce qu'on leur doit). */
class SoldeController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['du' => 'nullable|date', 'au' => 'nullable|date']);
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

        // Note 18 : période « du … au … » : solde d'ouverture, mouvements de la période, solde de clôture
        if (! empty($f['du']) || ! empty($f['au'])) {
            [$clients, $fournisseurs] = $this->surPeriode($clients, $fournisseurs, $f['du'] ?? null, $f['au'] ?? null);
        }

        return [
            'periode' => ['du' => $f['du'] ?? null, 'au' => $f['au'] ?? null],
            'clients' => $clients,
            'fournisseurs' => $fournisseurs,
            'totaux' => [
                'a_recevoir' => round($clients->where('solde', '>', 0)->sum('solde'), 2),
                'ventes_periode' => round($clients->sum('periode.plus'), 2),
                'encaisse_periode' => round($clients->sum('periode.moins'), 2),
                'achats_periode' => round($fournisseurs->sum('periode.plus'), 2),
                'paye_periode' => round($fournisseurs->sum('periode.moins'), 2),
                'avances_clients' => round(-$clients->where('solde', '<', 0)->sum('solde'), 2),
                'a_payer' => round($fournisseurs->where('solde', '>', 0)->sum('solde'), 2),
                'avances_fournisseurs' => round(-$fournisseurs->where('solde', '<', 0)->sum('solde'), 2),
            ],
        ];
    }

    /** Ajoute à chaque ligne : période {ouverture, plus, moins, cloture} ; le solde devient celui de clôture. */
    private function surPeriode($clients, $fournisseurs, ?string $du, ?string $au): array
    {
        $date = fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10);
        $parClient = BonLivraison::where('statut', '!=', 'annule')->get(['client_id', 'date', 'total_ttc'])
            ->map(fn ($b) => ['id' => $b->client_id, 'date' => $date($b->date), 'montant' => (float) $b->total_ttc])
            ->concat(Retour::whereIn('statut', ['recu', 'traite'])->get(['client_id', 'date', 'montant_ttc'])
                ->map(fn ($r) => ['id' => $r->client_id, 'date' => $date($r->date), 'montant' => -(float) $r->montant_ttc]))
            ->concat(Reglement::get(['client_id', 'date', 'montant'])
                ->map(fn ($r) => ['id' => $r->client_id, 'date' => $date($r->date), 'montant' => -(float) $r->montant]))
            ->groupBy('id');
        $parFournisseur = DB::table('receptions')->get(['fournisseur_id', 'date', 'montant_ttc'])
            ->map(fn ($r) => ['id' => $r->fournisseur_id, 'date' => $date($r->date), 'montant' => (float) $r->montant_ttc])
            ->concat(MouvementTresorerie::where('type', 'paiement_fournisseur')->where('annule', false)->get(['fournisseur_id', 'date', 'montant'])
                ->map(fn ($m) => ['id' => $m->fournisseur_id, 'date' => $date($m->date), 'montant' => (float) $m->montant]))
            ->groupBy('id');

        $appliquer = fn ($lignes, $mvts) => $lignes->map(function ($l) use ($mvts, $du, $au) {
            $p = ReleveService::periode($mvts[$l['id']] ?? collect(), $du, $au);

            return array_merge($l, ['periode' => $p, 'solde' => $p['cloture']]);
        })->sortByDesc('solde')->values();

        return [$appliquer($clients, $parClient), $appliquer($fournisseurs, $parFournisseur)];
    }
}
