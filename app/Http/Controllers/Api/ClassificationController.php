<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CategorieTiers;
use App\Models\Client;
use App\Models\Fournisseur;
use App\Services\ClassificationService;
use App\Services\Journal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Note 23 : critères disponibles, recalcul à la demande, catégorie choisie à la main. Administrateur. */
class ClassificationController extends Controller
{
    public function criteres()
    {
        return ['criteres' => ClassificationService::CRITERES, 'operateurs' => ClassificationService::OPERATEURS];
    }

    public function recalculer(Request $request, ClassificationService $svc)
    {
        $d = $request->validate(['type' => 'required|in:client,fournisseur']);

        return $svc->recalculer($d['type']);
    }

    /** categorie_id null + manuelle false : la catégorie redevient calculée par les règles. */
    public function affecter(Request $request, string $type, int $id)
    {
        abort_unless(in_array($type, ['clients', 'fournisseurs'], true), 404);
        $tiers = $type === 'clients' ? Client::findOrFail($id) : Fournisseur::findOrFail($id);
        $d = $request->validate([
            'categorie_id' => ['nullable', Rule::exists('categories_tiers', 'id')->where('type', $type === 'clients' ? 'client' : 'fournisseur')],
            'manuelle' => 'required|boolean',
        ]);
        $tiers->forceFill(['categorie_id' => $d['categorie_id'], 'categorie_manuelle' => $d['manuelle']])->save();
        Journal::log('classification.affectee', $tiers, $d);

        return $tiers->load('categorie');
    }
}
