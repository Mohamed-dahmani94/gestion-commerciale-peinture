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

    public function mouvements(Request $request)
    {
        $f = $request->validate([
            'compte_id' => 'nullable|integer', 'type' => 'nullable|string', 'du' => 'nullable|date', 'au' => 'nullable|date',
            'q' => 'nullable|string|max:60', 'fournisseur_id' => 'nullable|integer', 'categorie_id' => 'nullable|integer',
        ]);

        return MouvementTresorerie::with('compte:id,nom,nom_ar,type', 'categorie:id,nom,nom_ar', 'client:id,nom', 'fournisseur:id,raison_sociale', 'user:id,name')
            ->when($f['compte_id'] ?? null, fn ($q, $v) => $q->where('compte_id', $v))
            ->when($f['type'] ?? null, fn ($q, $v) => $v === 'entrees' ? $q->where('montant', '>', 0) : ($v === 'sorties' ? $q->where('montant', '<', 0) : $q->where('type', $v)))
            ->when($f['du'] ?? null, fn ($q, $v) => $q->where('date', '>=', $v))
            ->when($f['au'] ?? null, fn ($q, $v) => $q->where('date', '<=', $v.' 23:59:59'))
            ->when($f['fournisseur_id'] ?? null, fn ($q, $v) => $q->where('fournisseur_id', $v))
            ->when($f['categorie_id'] ?? null, fn ($q, $v) => $q->where('categorie_id', $v))
            ->when($f['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('numero', 'like', "%{$t}%")->orWhere('libelle', 'like', "%{$t}%")->orWhere('reference', 'like', "%{$t}%")))
            ->orderByDesc('date')->orderByDesc('id')->paginate(50);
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
