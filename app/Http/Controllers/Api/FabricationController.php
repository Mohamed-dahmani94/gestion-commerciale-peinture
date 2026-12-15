<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegleMetier;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Fabrication;
use App\Models\Recette;
use App\Services\FabricationService;
use App\Services\Journal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Recettes (formules) et ordres de fabrication. */
class FabricationController extends Controller
{
    private const ARTICLE = ['produit:id,code,nom_fr,nom_ar', 'couleur:id,code,nom_fr,nom_ar,hex'];

    public function recettes(Request $request)
    {
        return Recette::with(['article' => fn ($q) => $q->with(self::ARTICLE), 'lignes.article' => fn ($q) => $q->with(self::ARTICLE)])
            ->when(! $request->boolean('tous'), fn ($q) => $q->where('actif', true))
            ->orderBy('nom')->get();
    }

    public function enregistrerRecette(Request $request, ?Recette $recette = null)
    {
        $d = $request->validate([
            'article_id' => ['required', Rule::exists('articles', 'id')->where('nature', Article::FINI)],
            'nom' => 'required|string|max:150',
            'quantite_base_kg' => 'required|numeric|gt:0',
            'notes' => 'nullable|string',
            'actif' => 'boolean',
            'lignes' => 'required|array|min:1',
            'lignes.*.article_id' => 'required|exists:articles,id|distinct',
            'lignes.*.quantite_kg' => 'required|numeric|gt:0',
        ], ['article_id.exists' => 'Le produit obtenu doit être un article de nature « produit fini ».']);

        if (in_array((int) $d['article_id'], array_map('intval', array_column($d['lignes'], 'article_id')), true)) {
            throw new RegleMetier('Le produit obtenu ne peut pas être aussi une matière de sa propre recette.');
        }

        $recette = DB::transaction(function () use ($d, $recette) {
            $recette ??= new Recette;
            $recette->fill(collect($d)->except('lignes')->all())->save();
            $recette->lignes()->delete();
            foreach (array_values($d['lignes']) as $i => $l) {
                $recette->lignes()->create(['article_id' => $l['article_id'], 'quantite_kg' => $l['quantite_kg'], 'ordre' => $i]);
            }

            return $recette;
        });
        Journal::log($recette->wasRecentlyCreated ? 'recette.creee' : 'recette.modifiee', $recette);

        return response()->json($recette->load(['article' => fn ($q) => $q->with(self::ARTICLE), 'lignes.article' => fn ($q) => $q->with(self::ARTICLE)]), $recette->wasRecentlyCreated ? 201 : 200);
    }

    public function besoins(Request $request, FabricationService $svc)
    {
        $d = $request->validate(['recette_id' => 'required|exists:recettes,id', 'quantite_kg' => 'required|numeric|gt:0']);

        return $svc->besoins(Recette::findOrFail($d['recette_id']), (float) $d['quantite_kg']);
    }

    /** Lots vrac disponibles d'une matière (pour une fabrication sans recette ou un ajout). */
    public function lotsMatiere(Request $request, FabricationService $svc)
    {
        $d = $request->validate(['article_id' => 'required|exists:articles,id']);

        return $svc->lotsDisponibles((int) $d['article_id']);
    }

    public function index(Request $request)
    {
        return Fabrication::with(['article' => fn ($q) => $q->with(self::ARTICLE), 'lot:id,numero,fabrication_id,statut', 'user:id,name', 'recette:id,nom'])
            ->when($request->article_id, fn ($q, $v) => $q->where('article_id', $v))
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('numero', 'like', "%{$t}%")->orWhereHas('lot', fn ($l) => $l->where('numero', 'like', "%{$t}%"))))
            ->latest('date')->latest('id')->paginate(50);
    }

    public function show(Fabrication $fabrication)
    {
        return $fabrication->load(['article' => fn ($q) => $q->with(self::ARTICLE), 'lot', 'user:id,name', 'recette.lignes', 'emplacement.depot',
            'consommations.lot' => fn ($q) => $q->with(['article' => fn ($a) => $a->with(self::ARTICLE)]), 'consommations.emplacement.depot']);
    }

    public function store(Request $request, FabricationService $svc)
    {
        $d = $request->validate([
            'article_id' => 'required|exists:articles,id',
            'recette_id' => 'nullable|exists:recettes,id',
            'date' => 'nullable|date',
            'quantite_prevue_kg' => 'nullable|numeric|min:0',
            'quantite_produite_kg' => 'required|numeric|gt:0',
            'emplacement_id' => 'required|exists:emplacements,id',
            'dlu' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'consommations' => 'required|array|min:1',
            'consommations.*.lot_id' => 'required|exists:lots,id',
            'consommations.*.emplacement_id' => 'required|exists:emplacements,id',
            'consommations.*.quantite_kg' => 'required|numeric|min:0',
            'plan_id' => 'nullable|exists:plans_fabrication,id',
        ]);

        // Note 7 : une fabrication lancée depuis le programme le marque « terminée »
        $plan = ! empty($d['plan_id']) ? \App\Models\PlanFabrication::findOrFail($d['plan_id']) : null;
        if ($plan && ($plan->statut === \App\Models\PlanFabrication::TERMINEE || $plan->statut === \App\Models\PlanFabrication::ANNULEE || $plan->article_id !== (int) $d['article_id'])) {
            throw new RegleMetier('Cette fabrication programmée ne peut plus être lancée (déjà faite, annulée ou autre produit).');
        }
        $fabrication = DB::transaction(function () use ($svc, $d, $plan) {
            $fabrication = $svc->fabriquer(collect($d)->except('plan_id')->all());
            $plan?->update(['statut' => \App\Models\PlanFabrication::TERMINEE, 'fabrication_id' => $fabrication->id]);

            return $fabrication;
        });

        return response()->json($fabrication, 201);
    }
}
