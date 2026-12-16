<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CategorieTresorerie;
use App\Models\CompteTresorerie;
use App\Models\MouvementTresorerie;
use App\Services\TresorerieService;
use Illuminate\Http\Request;

/** Trésorerie (réservée à l'administrateur, sauf « ma caisse »). */
class TresorerieController extends Controller
{
    public function __construct(private TresorerieService $svc) {}

    /** Comptes avec leur solde, catégories, et totaux de la période. */
    public function index(Request $request)
    {
        $data = $request->validate(['du' => 'nullable|date', 'au' => 'nullable|date']);
        $au = $data['au'] ?? now()->toDateString();
        $du = $data['du'] ?? now()->startOfMonth()->toDateString();

        $comptes = CompteTresorerie::with('user:id,name')->orderBy('id')->get()->map(function ($c) {
            $c->solde = $c->solde();

            return $c;
        });

        $periode = MouvementTresorerie::where('annule', false)->whereBetween('date', [$du, $au.' 23:59:59'])->where('type', '!=', 'virement');
        $parCategorie = (clone $periode)->whereNotNull('categorie_id')->groupBy('categorie_id')
            ->selectRaw('categorie_id, SUM(montant) as total')->pluck('total', 'categorie_id');
        $parType = (clone $periode)->groupBy('type')->selectRaw('type, SUM(montant) as total')->pluck('total', 'type');

        return [
            'periode' => ['du' => $du, 'au' => $au],
            'comptes' => $comptes,
            'total' => round($comptes->where('actif', true)->sum('solde'), 2),
            'categories' => CategorieTresorerie::orderBy('sens')->orderBy('nom')->get(),
            'entrees' => round((float) (clone $periode)->where('montant', '>', 0)->sum('montant'), 2),
            'sorties' => round(-(float) (clone $periode)->where('montant', '<', 0)->sum('montant'), 2),
            'par_type' => $parType->map(fn ($v) => round((float) $v, 2)),
            'par_categorie' => $parCategorie->map(fn ($v) => round((float) $v, 2)),
        ];
    }

    /**
     * Journal de trésorerie (note 15) : filtres, totaux du filtre, et `tout=1` pour l'export complet.
     */
    public function mouvements(Request $request)
    {
        $f = $request->validate([
            'compte_id' => 'nullable|integer', 'type' => 'nullable|string', 'du' => 'nullable|date', 'au' => 'nullable|date',
            'q' => 'nullable|string|max:60', 'fournisseur_id' => 'nullable|integer', 'categorie_id' => 'nullable|integer',
            'mode' => 'nullable|in:especes,cheque,virement', 'client_id' => 'nullable|integer', 'user_id' => 'nullable|integer',
            'annules' => 'nullable|boolean', 'tout' => 'nullable|boolean',
        ]);
        $q = $this->filtrer($f);
        $actifs = (clone $q)->where('annule', false)->where('type', '!=', 'virement');
        $totaux = [
            'entrees' => round((float) (clone $actifs)->where('montant', '>', 0)->sum('montant'), 2),
            'sorties' => round(-(float) (clone $actifs)->where('montant', '<', 0)->sum('montant'), 2),
            'nombre' => (clone $q)->count(),
        ];
        $totaux['net'] = round($totaux['entrees'] - $totaux['sorties'], 2);
        $q->with('compte:id,nom,nom_ar,type', 'categorie:id,nom,nom_ar', 'client:id,nom', 'fournisseur:id,raison_sociale', 'user:id,name')
            ->orderByDesc('date')->orderByDesc('id');

        if (! empty($f['tout'])) {
            return ['data' => $q->limit(5000)->get(), 'totaux' => $totaux];
        }

        return array_merge($q->paginate(50)->toArray(), ['totaux' => $totaux]);
    }

    private function filtrer(array $f)
    {
        return MouvementTresorerie::query()
            ->when($f['compte_id'] ?? null, fn ($q, $v) => $q->where('compte_id', $v))
            ->when($f['mode'] ?? null, fn ($q, $v) => $q->where('mode', $v))
            ->when($f['client_id'] ?? null, fn ($q, $v) => $q->where('client_id', $v))
            ->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when(isset($f['annules']) && ! $f['annules'], fn ($q) => $q->where('annule', false))
            ->when($f['type'] ?? null, fn ($q, $v) => $v === 'entrees' ? $q->where('montant', '>', 0) : ($v === 'sorties' ? $q->where('montant', '<', 0) : $q->where('type', $v)))
            ->when($f['du'] ?? null, fn ($q, $v) => $q->where('date', '>=', $v))
            ->when($f['au'] ?? null, fn ($q, $v) => $q->where('date', '<=', $v.' 23:59:59'))
            ->when($f['fournisseur_id'] ?? null, fn ($q, $v) => $q->where('fournisseur_id', $v))
            ->when($f['categorie_id'] ?? null, fn ($q, $v) => $q->where('categorie_id', $v))
            ->when($f['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('numero', 'like', "%{$t}%")->orWhere('libelle', 'like', "%{$t}%")->orWhere('reference', 'like', "%{$t}%")));
    }

    /**
     * Rapport imprimable (note 20) : état des comptes sur la période, résumé de la période par mode et par
     * catégorie, classement des clients (encaissements, créances), évolution sur 12 mois.
     */
    public function rapport(Request $request, \App\Services\CompteClientService $comptes)
    {
        $data = $request->validate(['du' => 'nullable|date', 'au' => 'nullable|date']);
        $au = $data['au'] ?? now()->toDateString();
        $du = $data['du'] ?? now()->startOfMonth()->toDateString();
        $base = fn () => MouvementTresorerie::where('annule', false)->where('type', '!=', 'virement');
        $periode = fn () => $base()->whereBetween('date', [$du, $au.' 23:59:59']);

        // État des comptes sur la période : solde au début, entrées, sorties (virements internes compris), solde à la fin
        $caisse = CompteTresorerie::where('actif', true)->orderBy('id')->get()->map(function ($c) use ($du, $au) {
            $avant = (float) $c->solde_initial + (float) $c->mouvements()->where('annule', false)->where('date', '<', $du)->sum('montant');
            $jour = $c->mouvements()->where('annule', false)->whereBetween('date', [$du, $au.' 23:59:59']);
            $entrees = (float) (clone $jour)->where('montant', '>', 0)->sum('montant');
            $sorties = -(float) (clone $jour)->where('montant', '<', 0)->sum('montant');

            return ['compte' => $c->nom, 'type' => $c->type, 'ouverture' => round($avant, 2), 'entrees' => round($entrees, 2),
                'sorties' => round($sorties, 2), 'cloture' => round($avant + $entrees - $sorties, 2)];
        });

        $parMode = $periode()->where('montant', '>', 0)->groupBy('mode')->selectRaw('mode, SUM(montant) as total, COUNT(*) as n')->get()
            ->map(fn ($r) => ['mode' => $r->mode ?? 'autre', 'total' => round((float) $r->total, 2), 'nombre' => (int) $r->n]);
        $parCategorie = $periode()->where('montant', '<', 0)->leftJoin('categories_tresorerie as c', 'c.id', '=', 'mouvements_tresorerie.categorie_id')
            ->groupBy('mouvements_tresorerie.type', 'c.nom')->selectRaw('mouvements_tresorerie.type, c.nom as categorie, -SUM(montant) as total')
            ->orderByDesc('total')->get()->map(fn ($r) => ['libelle' => $r->categorie ?? $r->type, 'total' => round((float) $r->total, 2)]);
        $parType = $periode()->groupBy('type')->selectRaw('type, SUM(montant) as total')->pluck('total', 'type')->map(fn ($v) => round((float) $v, 2));

        $encaissements = $periode()->whereNotNull('client_id')->groupBy('client_id')->selectRaw('client_id, SUM(montant) as total')
            ->orderByDesc('total')->limit(10)->get();
        $noms = \App\Models\Client::whereIn('id', $encaissements->pluck('client_id'))->pluck('nom', 'id');
        $topEncaissements = $encaissements->map(fn ($r) => ['client' => $noms[$r->client_id] ?? '?', 'total' => round((float) $r->total, 2)]);
        $creances = \App\Models\Client::where('actif', true)->get(['id', 'nom', 'plafond_credit'])
            ->map(fn ($c) => ['client' => $c->nom, 'solde' => $comptes->solde($c), 'plafond' => (float) $c->plafond_credit])
            ->where('solde', '>', 0)->sortByDesc('solde')->take(10)->values();

        $mois = collect(range(11, 0))->map(function ($i) use ($base) {
            $d = now()->startOfMonth()->subMonths($i);
            $q = $base()->whereBetween('date', [$d->toDateString(), $d->copy()->endOfMonth()->toDateString().' 23:59:59']);

            return ['mois' => $d->format('Y-m'), 'entrees' => round((float) (clone $q)->where('montant', '>', 0)->sum('montant'), 2),
                'sorties' => round(-(float) (clone $q)->where('montant', '<', 0)->sum('montant'), 2)];
        });

        $entrees = round((float) $periode()->where('montant', '>', 0)->sum('montant'), 2);
        $sorties = round(-(float) $periode()->where('montant', '<', 0)->sum('montant'), 2);

        return [
            'periode' => ['du' => $du, 'au' => $au],
            'societe' => \App\Services\Societe::get(),
            'caisse' => $caisse,
            'resume' => ['entrees' => $entrees, 'sorties' => $sorties, 'net' => round($entrees - $sorties, 2)],
            'par_mode' => $parMode, 'par_categorie' => $parCategorie, 'par_type' => $parType,
            'top_encaissements' => $topEncaissements, 'top_creances' => $creances,
            'mois' => $mois,
        ];
    }

    public function operation(Request $request)
    {
        $data = $request->validate([
            'uuid' => 'nullable|uuid',
            'type' => 'required|in:depense,recette,paiement_fournisseur,apport,retrait,ajustement',
            'compte_id' => 'required|exists:comptes_tresorerie,id',
            'date' => 'nullable|date',
            'montant' => 'required|numeric',
            'categorie_id' => 'nullable|exists:categories_tresorerie,id',
            'fournisseur_id' => 'nullable|exists:fournisseurs,id',
            'reception_id' => 'nullable|exists:receptions,id',
            'mode' => 'nullable|in:especes,cheque,virement',
            'reference' => 'nullable|string|max:60',
            'libelle' => 'nullable|string|max:255',
        ]);

        return response()->json($this->svc->operation($data, $request->user()), 201);
    }

    public function virement(Request $request)
    {
        $data = $request->validate([
            'de' => 'required|exists:comptes_tresorerie,id', 'vers' => 'required|exists:comptes_tresorerie,id',
            'montant' => 'required|numeric', 'date' => 'nullable|date', 'reference' => 'nullable|string|max:60', 'libelle' => 'nullable|string|max:255',
        ]);

        return response()->json($this->svc->virement($data, $request->user()), 201);
    }

    public function annuler(Request $request, MouvementTresorerie $mouvement)
    {
        return $this->svc->annuler($mouvement, $request->user());
    }

    /** Caisse personnelle du commercial / livreur connecté (argent encaissé pas encore remis). */
    public function maCaisse(Request $request)
    {
        $c = CompteTresorerie::where('user_id', $request->user()->id)->where('type', 'caisse')->where('actif', true)->first();
        if (! $c) {
            return ['compte' => null];
        }

        return [
            'compte' => $c->only('id', 'nom', 'nom_ar'),
            'solde' => $c->solde(),
            'aujourdhui' => round((float) $c->mouvements()->where('annule', false)->whereDate('date', now()->toDateString())->where('montant', '>', 0)->sum('montant'), 2),
            'mouvements' => $c->mouvements()->with('client:id,nom')->where('annule', false)->latest('date')->latest('id')->limit(20)->get(),
        ];
    }
}
