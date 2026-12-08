<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models;
use App\Services\Journal;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * CRUD générique des tables de référence (lecture : tous ; écriture : admin).
 * Route : /api/ref/{ressource}
 */
class ReferentielController extends Controller
{
    private function config(string $ressource): array
    {
        $c = [
            'depots' => [Models\Depot::class, ['code' => 'required|string|max:20', 'nom' => 'required|string', 'adresse' => 'nullable|string', 'actif' => 'boolean'], ['emplacements'], 'code'],
            'emplacements' => [Models\Emplacement::class, ['depot_id' => 'required|exists:depots,id', 'code' => 'required|string|max:30', 'libelle' => 'nullable|string', 'type' => 'required|in:stockage,quarantaine,rebut', 'actif' => 'boolean'], ['depot'], 'code'],
            'produits' => [Models\Produit::class, ['code' => 'required|string|max:30', 'nom_fr' => 'required|string', 'nom_ar' => 'nullable|string', 'densite' => 'nullable|numeric|min:0', 'actif' => 'boolean'], [], 'nom_fr'],
            'couleurs' => [Models\Couleur::class, ['code' => 'required|string|max:30', 'nom_fr' => 'required|string', 'nom_ar' => 'nullable|string', 'hex' => 'nullable|string|max:7', 'actif' => 'boolean'], [], 'nom_fr'],
            'articles' => [Models\Article::class, ['produit_id' => 'required|exists:produits,id', 'couleur_id' => 'nullable|exists:couleurs,id', 'reference' => 'required|string|max:40', 'nature' => 'required|in:fini,matiere,negoce', 'seuil_alerte_kg' => 'nullable|numeric|min:0', 'actif' => 'boolean'], ['produit', 'couleur'], 'reference'],
            'formats' => [Models\Format::class, ['code' => 'required|string|max:20', 'libelle' => 'required|string', 'poids_kg' => 'nullable|numeric|min:0', 'ordre' => 'integer', 'actif' => 'boolean'], ['composants'], 'ordre'],
            'composants' => [Models\Composant::class, ['code' => 'required|string|max:30', 'nom' => 'required|string', 'unite' => 'nullable|string', 'seuil_alerte' => 'nullable|numeric|min:0', 'actif' => 'boolean'], [], 'nom'],
            'fournisseurs' => [Models\Fournisseur::class, ['code' => 'required|string|max:30', 'raison_sociale' => 'required|string', 'telephone' => 'nullable|string', 'adresse' => 'nullable|string', 'nif' => 'nullable|string', 'rc' => 'nullable|string', 'actif' => 'boolean'], [], 'raison_sociale'],
            'comptes-tresorerie' => [Models\CompteTresorerie::class, ['code' => 'required|string|max:20', 'nom' => 'required|string', 'nom_ar' => 'nullable|string', 'type' => 'required|in:caisse,cheques,banque', 'usage' => 'nullable|in:especes,cheque,virement', 'user_id' => 'nullable|exists:users,id', 'banque' => 'nullable|string', 'rib' => 'nullable|string', 'solde_initial' => 'nullable|numeric', 'actif' => 'boolean'], ['user:id,name'], 'id', true],
            'categories-tresorerie' => [Models\CategorieTresorerie::class, ['nom' => 'required|string', 'nom_ar' => 'nullable|string', 'sens' => 'required|in:entree,sortie', 'actif' => 'boolean'], [], 'nom', true],
        ];
        abort_unless(isset($c[$ressource]), 404);

        return $c[$ressource];
    }

    public function index(Request $request, string $ressource)
    {
        [$model, , $with, $ordre] = $this->config($ressource);
        abort_if(($this->config($ressource)[4] ?? false) && $request->user()->role !== Models\User::ADMIN, 403);
        $q = $model::query()->with($with)->orderBy($ordre);
        if (! $request->boolean('tous')) {
            $q->where('actif', true);
        }
        // Les matières premières ne sont pas proposées à la vente
        if ($ressource === 'articles' && ! $request->user()->aRole(Models\User::OUVRIER)) {
            $q->where('nature', '!=', Models\Article::MATIERE);
        }

        return $q->get();
    }

    public function store(Request $request, string $ressource)
    {
        [$model, $rules] = $this->config($ressource);
        $data = $request->validate($this->unique($rules, $model));
        $obj = $model::create($data);
        Journal::log("ref.{$ressource}.cree", $obj);

        return response()->json($obj, 201);
    }

    public function update(Request $request, string $ressource, int $id)
    {
        [$model, $rules] = $this->config($ressource);
        $obj = $model::findOrFail($id);
        $rules = $this->unique(array_map(fn ($r) => str_replace('required|', 'sometimes|required|', $r), $rules), $model, $id);
        $obj->update($request->validate($rules));
        Journal::log("ref.{$ressource}.modifie", $obj);

        return $obj;
    }

    /** Nomenclature d'emballage d'un format : [{composant_id, quantite}] */
    public function nomenclature(Request $request, int $formatId)
    {
        $data = $request->validate(['composants' => 'present|array', 'composants.*.composant_id' => 'required|exists:composants,id', 'composants.*.quantite' => 'required|numeric|min:0']);
        $format = Models\Format::findOrFail($formatId);
        $format->composants()->sync(collect($data['composants'])->mapWithKeys(fn ($c) => [$c['composant_id'] => ['quantite' => $c['quantite']]]));

        return $format->load('composants');
    }

    private function unique(array $rules, string $model, ?int $id = null): array
    {
        $table = (new $model)->getTable();
        foreach (['code', 'reference'] as $champ) {
            if (isset($rules[$champ])) {
                $u = Rule::unique($table, $champ)->ignore($id);
                if ($table === 'emplacements') {
                    $u = $u->where('depot_id', request('depot_id', $id ? Models\Emplacement::find($id)?->depot_id : null));
                }
                $rules[$champ] = [...explode('|', $rules[$champ]), $u];
            }
        }

        return $rules;
    }
}
