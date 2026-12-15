<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegleMetier;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\PlanFabrication;
use App\Models\Recette;
use App\Services\FabricationService;
use App\Services\Journal;
use App\Services\Numerotation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Programme de fabrication (note 7) : fabrications prévues sur la semaine ou le mois,
 * besoins en matières comparés au stock, alerte quand une matière manque.
 */
class PlanFabricationController extends Controller
{
    private const ARTICLE = ['produit:id,code,nom_fr,nom_ar', 'couleur:id,code,nom_fr,nom_ar,hex'];

    public function index(Request $request, FabricationService $fab)
    {
        $f = $request->validate(['du' => 'required|date', 'au' => 'required|date|after_or_equal:du']);
        $plans = PlanFabrication::with(['article' => fn ($q) => $q->with(self::ARTICLE), 'recette:id,nom,quantite_base_kg', 'fabrication:id,numero,quantite_produite_kg', 'user:id,name'])
            ->whereBetween('date_prevue', [$f['du'], $f['au']])
            ->orderBy('date_prevue')->orderBy('id')->get();

        // Besoins : les fabrications encore à faire, de la plus proche à la plus lointaine, puisent dans le même stock.
        // Celles qui sont en retard (avant la période) passent en premier.
        $aFaire = PlanFabrication::with('recette.lignes')->whereIn('statut', [PlanFabrication::PREVUE, PlanFabrication::EN_COURS])
            ->where('date_prevue', '<=', $f['au'])->whereNotNull('recette_id')
            ->orderBy('date_prevue')->orderBy('id')->get();
        $restant = [];
        $besoins = [];
        $manques = [];
        foreach ($aFaire as $p) {
            $coef = (float) $p->recette->quantite_base_kg > 0 ? (float) $p->quantite_kg / (float) $p->recette->quantite_base_kg : 0;
            foreach ($p->recette->lignes as $l) {
                $id = $l->article_id;
                $restant[$id] ??= round((float) $fab->lotsDisponibles($id)->sum('quantite'), 3);
                $kg = round((float) $l->quantite_kg * $coef, 3);
                $besoins[$id] = ($besoins[$id] ?? 0) + $kg;
                if ($restant[$id] + 0.0005 < $kg) {
                    $manques[$p->id][] = ['article_id' => $id, 'manque_kg' => round($kg - max(0, $restant[$id]), 3)];
                }
                $restant[$id] = round($restant[$id] - $kg, 3);
            }
        }
        $articles = Article::with(self::ARTICLE)->whereIn('id', array_keys($besoins))->get()->keyBy('id');
        $plans->each(fn ($p) => $p->setAttribute('manques', collect($manques[$p->id] ?? [])->map(fn ($m) => $m + ['article' => $articles[$m['article_id']] ?? null])->values()));

        return [
            'plans' => $plans,
            'besoins' => collect($besoins)->map(fn ($kg, $id) => [
                'article' => $articles[$id] ?? null,
                'besoin_kg' => round($kg, 3),
                'disponible_kg' => round($restant[$id] + $kg, 3),
                'manque_kg' => round(max(0, -$restant[$id]), 3),
            ])->sortByDesc('manque_kg')->values(),
        ];
    }

    public function store(Request $request, Numerotation $num)
    {
        $d = $this->valider($request);
        $plan = PlanFabrication::create($d + ['numero' => $num->document('PF'), 'statut' => PlanFabrication::PREVUE, 'user_id' => $request->user()->id]);
        Journal::log('plan_fabrication.cree', $plan);

        return response()->json($plan, 201);
    }

    public function update(Request $request, PlanFabrication $plan)
    {
        if (in_array($plan->statut, [PlanFabrication::TERMINEE, PlanFabrication::ANNULEE], true)) {
            throw new RegleMetier('Cette fabrication programmée est '.($plan->statut === PlanFabrication::TERMINEE ? 'terminée' : 'annulée').' : elle ne se modifie plus.');
        }
        $d = $this->valider($request, true);
        $plan->update($d);
        Journal::log('plan_fabrication.modifie', $plan, $d);

        return $plan;
    }

    private function valider(Request $request, bool $modif = false): array
    {
        $req = $modif ? 'sometimes|required' : 'required';
        $d = $request->validate([
            'article_id' => [...explode('|', $req), Rule::exists('articles', 'id')->where('nature', Article::FINI)],
            'recette_id' => 'nullable|exists:recettes,id',
            'date_prevue' => "{$req}|date",
            'quantite_kg' => "{$req}|numeric|gt:0",
            'notes' => 'nullable|string|max:2000',
            'statut' => 'sometimes|in:prevue,en_cours,annulee',
        ], ['article_id.exists' => 'Choisissez un produit fini.']);
        if (! empty($d['recette_id'])) {
            $articleId = $d['article_id'] ?? $request->route('plan')?->article_id;
            if (Recette::whereKey($d['recette_id'])->value('article_id') != $articleId) {
                throw new RegleMetier('La recette ne correspond pas au produit choisi.');
            }
        }

        return $d;
    }
}
