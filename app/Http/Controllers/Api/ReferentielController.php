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
            'colisages' => [Models\Colisage::class, ['format_id' => 'required|exists:formats,id', 'libelle' => 'required|string|max:40', 'libelle_ar' => 'nullable|string|max:40', 'unites' => 'required|integer|min:2|max:10000', 'actif' => 'boolean'], ['format:id,code,libelle'], 'format_id'],
            'produit-formats' => [Models\ProduitFormat::class, ['produit_id' => 'required|exists:produits,id', 'format_id' => 'required|exists:formats,id', 'colisage_id' => 'nullable|exists:colisages,id', 'actif' => 'boolean'], ['produit:id,code,nom_fr,nom_ar', 'format:id,code,libelle', 'colisage'], 'produit_id'],
            'emplacements-defaut' => [Models\EmplacementDefaut::class, ['article_id' => 'required|exists:articles,id', 'format_id' => 'nullable|exists:formats,id', 'emplacement_id' => 'required|exists:emplacements,id', 'actif' => 'boolean'], ['article.produit:id,nom_fr,nom_ar', 'article.couleur:id,nom_fr,nom_ar', 'format:id,code,libelle', 'emplacement:id,depot_id,code,libelle', 'depot:id,code'], 'article_id'],
            'categories-tiers' => [Models\CategorieTiers::class, ['type' => 'required|in:client,fournisseur', 'nom' => 'required|string|max:60', 'nom_ar' => 'nullable|string|max:60',
                'couleur' => 'nullable|string|max:7', 'ordre' => 'nullable|integer|min:0', 'regles' => 'nullable|array|max:10', 'regles.*.critere' => 'required|string|max:40',
                'regles.*.operateur' => 'required|in:'.implode(',', \App\Services\ClassificationService::OPERATEURS), 'regles.*.valeur' => 'nullable|string|max:60', 'actif' => 'boolean'], [], 'ordre', true],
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
        $data = $this->completer($ressource, $request->validate($this->unique($rules, $model)));
        // Une seule ligne par produit et format / par article, format et dépôt : on met à jour celle qui existe
        $obj = match ($ressource) {
            'produit-formats' => Models\ProduitFormat::updateOrCreate(['produit_id' => $data['produit_id'], 'format_id' => $data['format_id']], $data + ['actif' => true]),
            'emplacements-defaut' => Models\EmplacementDefaut::updateOrCreate(['article_id' => $data['article_id'], 'format_id' => $data['format_id'] ?? null, 'depot_id' => $data['depot_id']], $data + ['actif' => true]),
            default => $model::create($data),
        };
        Journal::log("ref.{$ressource}.cree", $obj);

        return response()->json($obj, 201);
    }

    public function update(Request $request, string $ressource, int $id)
    {
        [$model, $rules] = $this->config($ressource);
        $obj = $model::findOrFail($id);
        $rules = $this->unique(array_map(fn ($r) => str_replace('required|', 'sometimes|required|', $r), $rules), $model, $id);
        $obj->update($this->completer($ressource, $request->validate($rules), $obj));
        Journal::log("ref.{$ressource}.modifie", $obj);

        return $obj;
    }

    /** Contrôles et champs déduits des tables liées (colisage du bon format, dépôt de l'emplacement). */
    private function completer(string $ressource, array $data, ?\Illuminate\Database\Eloquent\Model $obj = null): array
    {
        if ($ressource === 'produit-formats' && ! empty($data['colisage_id'])) {
            $formatId = (int) ($data['format_id'] ?? $obj?->format_id);
            if ((int) Models\Colisage::whereKey($data['colisage_id'])->value('format_id') !== $formatId) {
                throw \Illuminate\Validation\ValidationException::withMessages(['colisage_id' => 'Ce colisage appartient à un autre format.']);
            }
        }
        if ($ressource === 'categories-tiers' && isset($data['regles'])) {
            $criteres = \App\Services\ClassificationService::CRITERES[$data['type'] ?? $obj?->type] ?? [];
            foreach ($data['regles'] as $i => $r) {
                if (! isset($criteres[$r['critere']])) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["regles.{$i}.critere" => 'Critère inconnu : '.$r['critere'].'.']);
                }
            }
            $data['regles'] = array_values($data['regles']);
        }
        if ($ressource === 'emplacements-defaut' && ! empty($data['emplacement_id'])) {
            $data['depot_id'] = Models\Emplacement::whereKey($data['emplacement_id'])->value('depot_id');
        }

        return $data;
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
