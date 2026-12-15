<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegleMetier;
use App\Http\Controllers\Controller;
use App\Models\Lot;
use App\Models\Mouvement;
use App\Services\Journal;
use App\Services\LivraisonService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    /**
     * Stock détaillé lot x emplacement. type : matiere | vrac | fini | negoce (note 5), fournisseur | interne (anciens écrans)
     * ou composant (emballages). Filtres : dépôt, emplacement, produit, couleur, format, statut, DLU (perime | jours), recherche.
     */
    public function index(Request $request)
    {
        $type = $request->input('type', 'interne');

        if ($type === 'composant') {
            return DB::table('stocks')
                ->join('composants as c', 'c.id', '=', 'stocks.composant_id')
                ->join('emplacements as e', 'e.id', '=', 'stocks.emplacement_id')
                ->join('depots as d', 'd.id', '=', 'e.depot_id')
                ->when($request->depot_id, fn ($q, $v) => $q->where('d.id', $v))
                ->when($request->emplacement_id, fn ($q, $v) => $q->where('e.id', $v))
                ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('c.nom', 'like', "%{$t}%")->orWhere('c.code', 'like', "%{$t}%")))
                ->where('stocks.quantite', '!=', 0)
                ->orderBy('c.nom')
                ->get(['c.id as composant_id', 'c.code', 'c.nom', 'c.seuil_alerte', 'd.code as depot', 'e.code as emplacement', 'e.id as emplacement_id', 'stocks.quantite']);
        }

        return DB::table('stocks')
            ->join('lots as l', 'l.id', '=', 'stocks.lot_id')
            ->join('articles as a', 'a.id', '=', 'l.article_id')
            ->join('produits as p', 'p.id', '=', 'a.produit_id')
            ->leftJoin('couleurs as co', 'co.id', '=', 'a.couleur_id')
            ->leftJoin('formats as f', 'f.id', '=', 'l.format_id')
            ->join('emplacements as e', 'e.id', '=', 'stocks.emplacement_id')
            ->join('depots as d', 'd.id', '=', 'e.depot_id')
            // Note 5 : une page par type de stock
            ->tap(match ($type) {
                'matiere' => fn ($q) => $q->whereIn('l.type', Lot::VRAC)->where('a.nature', \App\Models\Article::MATIERE),
                'vrac' => fn ($q) => $q->whereIn('l.type', Lot::VRAC)->where('a.nature', '!=', \App\Models\Article::MATIERE),
                'fini' => fn ($q) => $q->where('l.type', Lot::INTERNE)->where('a.nature', '!=', \App\Models\Article::NEGOCE),
                'negoce' => fn ($q) => $q->where('l.type', Lot::INTERNE)->where('a.nature', \App\Models\Article::NEGOCE),
                Lot::FOURNISSEUR => fn ($q) => $q->whereIn('l.type', Lot::VRAC),
                default => fn ($q) => $q->where('l.type', $type),
            })
            ->where('stocks.quantite', '>', 0)
            ->when($request->article_id, fn ($q, $v) => $q->where('a.id', $v))
            ->when($request->produit_id, fn ($q, $v) => $q->where('p.id', $v))
            ->when($request->couleur_id, fn ($q, $v) => $q->where('co.id', $v))
            ->when($request->format_id, fn ($q, $v) => $q->where('f.id', $v))
            ->when($request->emplacement_id, fn ($q, $v) => $q->where('e.id', $v))
            ->when($request->statut, fn ($q, $v) => $q->where('l.statut', $v))
            ->when($request->type_emplacement, fn ($q, $v) => $q->where('e.type', $v))
            ->when($request->dlu, fn ($q, $v) => $v === 'perime'
                ? $q->whereNotNull('l.dlu')->where('l.dlu', '<', now()->toDateString())
                : $q->whereNotNull('l.dlu')->where('l.dlu', '<=', now()->addDays((int) $v)->toDateString()))
            ->when($request->depot_id, fn ($q, $v) => $q->where('d.id', $v))
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('l.numero', 'like', "%{$t}%")->orWhere('p.nom_fr', 'like', "%{$t}%")->orWhere('co.nom_fr', 'like', "%{$t}%")->orWhere('l.numero_lot_fournisseur', 'like', "%{$t}%")))
            ->orderBy('p.nom_fr')->orderBy('co.nom_fr')->orderBy('f.ordre')->orderBy('l.dlu')
            ->get([
                'l.id as lot_id', 'l.numero as lot', 'l.type as type_lot', 'l.numero_lot_fournisseur', 'l.statut', 'l.dlu', 'l.date_fabrication', 'l.poids_unitaire_kg',
                'a.id as article_id', 'a.nature', 'p.nom_fr as produit', 'p.nom_ar as produit_ar', 'co.nom_fr as couleur', 'co.nom_ar as couleur_ar', 'co.hex',
                'f.id as format_id', 'f.libelle as format', 'd.code as depot', 'e.id as emplacement_id', 'e.code as emplacement', 'e.type as type_emplacement',
                'stocks.quantite',
            ]);
    }

    /** Synthèse par article et format (bidons disponibles hors quarantaine et lots bloqués). */
    public function synthese(Request $request)
    {
        return DB::table('stocks')
            ->join('lots as l', 'l.id', '=', 'stocks.lot_id')
            ->join('articles as a', 'a.id', '=', 'l.article_id')
            ->join('produits as p', 'p.id', '=', 'a.produit_id')
            ->leftJoin('couleurs as co', 'co.id', '=', 'a.couleur_id')
            ->join('formats as f', 'f.id', '=', 'l.format_id')
            ->join('emplacements as e', 'e.id', '=', 'stocks.emplacement_id')
            ->where('l.type', Lot::INTERNE)->where('l.statut', Lot::DISPONIBLE)->where('e.type', 'stockage')
            ->groupBy('a.id', 'a.nature', 'f.id', 'p.nom_fr', 'p.nom_ar', 'co.nom_fr', 'co.nom_ar', 'co.hex', 'f.libelle', 'f.ordre')
            ->orderBy('p.nom_fr')->orderBy('co.nom_fr')->orderBy('f.ordre')
            ->selectRaw('a.id as article_id, a.nature, f.id as format_id, p.nom_fr as produit, p.nom_ar as produit_ar, co.nom_fr as couleur, co.nom_ar as couleur_ar, co.hex, f.libelle as format, sum(stocks.quantite) as quantite')
            ->get();
    }

    /** Alertes : stock vrac sous le seuil, emballages sous le seuil, DLU proche, lots bloqués avec stock. */
    public function alertes()
    {
        $jours = (int) config('gestion.alerte_dlu_jours');

        $vrac = DB::table('articles as a')
            ->join('produits as p', 'p.id', '=', 'a.produit_id')
            ->leftJoin('couleurs as co', 'co.id', '=', 'a.couleur_id')
            ->leftJoin('lots as l', fn ($j) => $j->on('l.article_id', '=', 'a.id')->whereIn('l.type', Lot::VRAC))
            ->leftJoin('stocks as s', 's.lot_id', '=', 'l.id')
            ->where('a.seuil_alerte_kg', '>', 0)
            ->groupBy('a.id', 'p.nom_fr', 'co.nom_fr', 'a.seuil_alerte_kg')
            ->havingRaw('coalesce(sum(s.quantite), 0) < a.seuil_alerte_kg')
            ->selectRaw('a.id, p.nom_fr as produit, co.nom_fr as couleur, a.seuil_alerte_kg as seuil, coalesce(sum(s.quantite), 0) as stock_kg')
            ->get();

        $emballages = DB::table('composants as c')
            ->leftJoin('stocks as s', 's.composant_id', '=', 'c.id')
            ->where('c.seuil_alerte', '>', 0)
            ->groupBy('c.id', 'c.nom', 'c.seuil_alerte')
            ->havingRaw('coalesce(sum(s.quantite), 0) < c.seuil_alerte')
            ->selectRaw('c.id, c.nom, c.seuil_alerte as seuil, coalesce(sum(s.quantite), 0) as stock')
            ->get();

        $urgent = (int) config('gestion.alerte_dlu_urgent_jours');
        $aujourdhui = now()->startOfDay();
        $dlu = Lot::with('article.produit', 'article.couleur', 'format')
            ->withSum(['stocks as quantite_stock' => fn ($q) => $q->where('quantite', '>', 0)], 'quantite')
            ->whereNotNull('dlu')->where('dlu', '<=', now()->addDays($jours)->toDateString())
            ->whereHas('stocks', fn ($q) => $q->where('quantite', '>', 0))
            ->orderBy('dlu')->get()
            ->each(function (Lot $l) use ($aujourdhui, $urgent) {
                $reste = (int) $aujourdhui->diffInDays($l->dlu->copy()->startOfDay(), false);
                $l->setAttribute('jours_restants', $reste);
                $l->setAttribute('niveau', $reste < 0 ? 'perime' : ($reste <= $urgent ? 'urgent' : 'attention'));
            });

        $bloques = Lot::with('article.produit', 'article.couleur', 'format')->where('statut', Lot::BLOQUE)
            ->whereHas('stocks', fn ($q) => $q->where('quantite', '>', 0))->get();

        return compact('vrac', 'emballages', 'dlu', 'bloques');
    }

    public function transfert(Request $request, StockService $stock)
    {
        $data = $request->validate([
            'lot_id' => 'nullable|required_without:composant_id|exists:lots,id',
            'composant_id' => 'nullable|required_without:lot_id|exists:composants,id',
            'de' => 'required|exists:emplacements,id',
            'vers' => 'required|exists:emplacements,id|different:de',
            'quantite' => 'required|numeric|gt:0',
            'motif' => 'nullable|string|max:200',
        ]);

        DB::transaction(function () use ($data, $stock) {
            if (! empty($data['lot_id'])) {
                $stock->transfererLot(Lot::findOrFail($data['lot_id']), $data['de'], $data['vers'], $data['quantite'], $data['motif'] ?? null);
            } else {
                $stock->sortirComposant($data['composant_id'], $data['de'], $data['quantite'], 'transfert_sortie');
                $stock->entrerComposant($data['composant_id'], $data['vers'], $data['quantite'], 'transfert_entree');
            }
            Journal::log('stock.transfert', null, $data);
        });

        return response()->json(['ok' => true]);
    }

    /** Inventaire : fixe la quantité comptée ; l'écart devient un mouvement d'ajustement. */
    public function inventaire(Request $request, StockService $stock)
    {
        $data = $request->validate([
            'lignes' => 'required|array|min:1',
            'lignes.*.lot_id' => 'nullable|exists:lots,id',
            'lignes.*.composant_id' => 'nullable|exists:composants,id',
            'lignes.*.emplacement_id' => 'required|exists:emplacements,id',
            'lignes.*.quantite_comptee' => 'required|numeric|min:0',
        ]);

        $ecarts = DB::transaction(function () use ($data, $stock) {
            $ecarts = [];
            foreach ($data['lignes'] as $l) {
                $lotId = $l['lot_id'] ?? null;
                $compId = $l['composant_id'] ?? null;
                if (! $lotId && ! $compId) {
                    throw new RegleMetier('Chaque ligne d\'inventaire doit viser un lot ou un emballage.');
                }
                $actuel = $stock->quantite($lotId, $compId, $l['emplacement_id']);
                $ecart = round($l['quantite_comptee'] - $actuel, 3);
                if (abs($ecart) < 0.0005) {
                    continue;
                }
                if ($lotId) {
                    $lot = Lot::findOrFail($lotId);
                    $ecart > 0 ? $stock->entrerLot($lot, $l['emplacement_id'], $ecart, 'inventaire', null, 'Inventaire')
                        : $stock->sortirLot($lot, $l['emplacement_id'], -$ecart, 'inventaire', null, 'Inventaire');
                } else {
                    $ecart > 0 ? $stock->entrerComposant($compId, $l['emplacement_id'], $ecart, 'inventaire')
                        : $stock->sortirComposant($compId, $l['emplacement_id'], -$ecart, 'inventaire');
                }
                $ecarts[] = $l + ['avant' => $actuel, 'ecart' => $ecart];
            }
            Journal::log('stock.inventaire', null, ['ecarts' => $ecarts]);

            return $ecarts;
        });

        return ['ecarts' => $ecarts];
    }

    /**
     * Historique des mouvements de stock (le plus récent d'abord).
     * Filtres : sens=entrees|sorties, categorie=vrac|fini|emballage, type, q (lot, n° lot fournisseur, emballage), du, au, lot_id, composant_id.
     */
    public function mouvements(Request $request)
    {
        $page = Mouvement::with('lot:id,numero,type,numero_lot_fournisseur,article_id,format_id', 'lot.article.produit:id,nom_fr,nom_ar', 'lot.article.couleur:id,nom_fr,nom_ar,hex',
            'lot.format:id,libelle', 'composant:id,code,nom', 'emplacement:id,code,type,depot_id', 'emplacement.depot:id,code', 'user:id,name')
            ->when($request->lot_id, fn ($q, $v) => $q->where('lot_id', $v))
            ->when($request->composant_id, fn ($q, $v) => $q->where('composant_id', $v))
            ->when($request->type, fn ($q, $v) => $q->where('type', $v))
            ->when($request->sens === 'entrees', fn ($q) => $q->where('quantite', '>', 0))
            ->when($request->sens === 'sorties', fn ($q) => $q->where('quantite', '<', 0))
            ->when($request->categorie === 'emballage', fn ($q) => $q->whereNotNull('composant_id'))
            ->when(in_array($request->categorie, ['vrac', 'fini'], true), fn ($q) => $q->whereHas('lot', fn ($l) => $request->categorie === 'vrac' ? $l->whereIn('type', Lot::VRAC) : $l->where('type', Lot::INTERNE)))
            ->when($request->du, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($request->au, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w
                ->whereHas('lot', fn ($l) => $l->where('numero', 'like', "%{$t}%")->orWhere('numero_lot_fournisseur', 'like', "%{$t}%"))
                ->orWhereHas('composant', fn ($c) => $c->where('nom', 'like', "%{$t}%")->orWhere('code', 'like', "%{$t}%"))))
            ->latest('id')->paginate(50);

        // Numéro du document d'origine (réception, conditionnement, BL, retour)
        $modeles = ['Reception' => \App\Models\Reception::class, 'Conditionnement' => \App\Models\Conditionnement::class, 'Fabrication' => \App\Models\Fabrication::class,
            'BonLivraison' => \App\Models\BonLivraison::class, 'Retour' => \App\Models\Retour::class];
        $numeros = collect($page->items())->groupBy('document_type')->map(function ($rows, $type) use ($modeles) {
            return isset($modeles[$type]) ? $modeles[$type]::whereIn('id', $rows->pluck('document_id')->filter()->unique())->pluck('numero', 'id') : collect();
        });
        $page->getCollection()->each(fn ($m) => $m->document_numero = $m->document_type ? ($numeros[$m->document_type][$m->document_id] ?? null) : null);

        return $page;
    }

    public function suggestions(Request $request, LivraisonService $svc)
    {
        $d = $request->validate([
            'article_id' => 'required|exists:articles,id',
            'format_id' => 'required|exists:formats,id',
            'quantite' => 'required|integer|min:1',
            'poids_unitaire_kg' => 'nullable|numeric',
            'depot_id' => 'nullable|exists:depots,id',
        ]);

        return $svc->suggererLots($d['article_id'], $d['format_id'], $d['quantite'], $d['poids_unitaire_kg'] ?? null, $d['depot_id'] ?? null);
    }
}
