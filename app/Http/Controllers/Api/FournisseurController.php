<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Fournisseur;
use App\Models\Reception;
use App\Services\Journal;
use App\Services\TresorerieService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FournisseurController extends Controller
{
    public function __construct(private TresorerieService $tresorerie) {}

    public function index(Request $request)
    {
        $q = $request->query('q');

        return Fournisseur::query()
            ->when($q, fn ($w) => $w->where(fn ($x) => $x->where('raison_sociale', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")->orWhere('telephone', 'like', "%{$q}%")))
            ->with('categorie:id,nom,nom_ar,couleur')->withCount('receptions')->withMax('receptions', 'date')
            ->orderByDesc('actif')->orderBy('raison_sociale')->get()
            ->map(fn ($f) => $f->setAttribute('compte', $this->tresorerie->compteFournisseur($f)));
    }

    public function show(Fournisseur $fournisseur)
    {
        $receptions = $fournisseur->receptions()->with('lignes.article.produit', 'lignes.article.couleur', 'lignes.composant', 'lignes.lot:id,numero,statut')
            ->latest('date')->latest('id')->limit(100)->get();
        $paye = $this->tresorerie->payeParReception($receptions->pluck('id')->all());
        $receptions->each(function ($r) use ($paye) {
            $r->setAttribute('paye', $paye[$r->id] ?? 0.0);
            $r->setAttribute('reste', round(max(0, (float) $r->montant_ttc - ($paye[$r->id] ?? 0)), 2));
        });

        return [
            'fournisseur' => $fournisseur->load('categorie:id,nom,nom_ar,couleur'),
            'compte' => $this->tresorerie->compteFournisseur($fournisseur),
            'releve' => $this->tresorerie->releveFournisseur($fournisseur),
            'receptions' => $receptions,
            'paiements' => $fournisseur->paiements()->with('compte:id,nom,nom_ar', 'user:id,name', 'reception:id,numero')->latest('date')->latest('id')->limit(100)->get(),
        ];
    }

    public function store(Request $request)
    {
        $f = Fournisseur::create($this->valider($request));
        Journal::log('fournisseur.cree', $f);

        return response()->json($f, 201);
    }

    public function update(Request $request, Fournisseur $fournisseur)
    {
        $fournisseur->update($this->valider($request, $fournisseur->id));
        Journal::log('fournisseur.modifie', $fournisseur);

        return $fournisseur;
    }

    /** Corriger la valeur d'un achat (facture fournisseur différente du calcul, frais...). */
    public function montantReception(Request $request, Reception $reception)
    {
        $data = $request->validate(['montant_ttc' => 'required|numeric|min:0']);
        $ancien = $reception->montant_ttc;
        $reception->update($data);
        Journal::log('reception.montant', $reception, ['avant' => $ancien, 'apres' => $data['montant_ttc']]);

        return $reception;
    }

    private function valider(Request $request, ?int $id = null): array
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:30', Rule::unique('fournisseurs', 'code')->ignore($id)],
            'raison_sociale' => 'required|string|max:255',
            'telephone' => 'nullable|string|max:60', 'adresse' => 'nullable|string|max:255',
            'nif' => 'nullable|string|max:40', 'rc' => 'nullable|string|max:40', 'actif' => 'boolean',
        ]);
        if (empty($data['code']) && ! $id) {
            $n = Fournisseur::count() + 1;
            do {
                $data['code'] = sprintf('F%03d', $n++);
            } while (Fournisseur::where('code', $data['code'])->exists());
        }
        if (array_key_exists('code', $data) && empty($data['code'])) {
            unset($data['code']);
        }

        return $data;
    }

    /** Note 17 : relevé fournisseur sur une période ; nature = tout | marchandise | argent. */
    public function releve(Request $request, Fournisseur $fournisseur, \App\Services\ReleveService $releve)
    {
        $f = $request->validate(['du' => 'nullable|date', 'au' => 'nullable|date', 'nature' => 'nullable|in:'.implode(',', \App\Services\ReleveService::NATURES)]);

        return ['tiers' => ['id' => $fournisseur->id, 'code' => $fournisseur->code, 'nom' => $fournisseur->raison_sociale, 'telephone' => $fournisseur->telephone],
            'societe' => \App\Services\Societe::get()]
            + $releve->fournisseur($fournisseur, $f['du'] ?? null, $f['au'] ?? null, $f['nature'] ?? 'tout');
    }
}
