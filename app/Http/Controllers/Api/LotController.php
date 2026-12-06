<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lot;
use App\Services\LotService;
use App\Services\TracabiliteService;
use Illuminate\Http\Request;

class LotController extends Controller
{
    public function __construct(private TracabiliteService $trace) {}

    public function index(Request $request)
    {
        return Lot::with('article.produit', 'article.couleur', 'format', 'fournisseur:id,raison_sociale')
            ->when($request->type, fn ($q, $v) => $q->where('type', $v))
            ->when($request->statut, fn ($q, $v) => $q->where('statut', $v))
            ->when($request->article_id, fn ($q, $v) => $q->where('article_id', $v))
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('numero', 'like', "%{$t}%")->orWhere('numero_lot_fournisseur', 'like', "%{$t}%")))
            ->when($request->boolean('en_stock'), fn ($q) => $q->whereHas('stocks', fn ($s) => $s->where('quantite', '>', 0)))
            ->latest('id')->paginate(50);
    }

    /** Recherche par numéro interne, numéro de lot fournisseur ou contenu scanné (QR / code-barres). */
    public function scan(string $code)
    {
        $code = trim($code);
        $lot = Lot::where('numero', $code)->first()
            ?? Lot::where('numero_lot_fournisseur', $code)->latest('id')->first();
        abort_unless($lot, 404, "Aucun lot trouvé pour « {$code} ».");

        return $this->fiche($lot);
    }

    public function show(Lot $lot)
    {
        return $this->fiche($lot);
    }

    public function aval(Lot $lot)
    {
        return $this->trace->aval($lot);
    }

    public function amont(Lot $lot)
    {
        return $this->trace->amont($lot);
    }

    public function bloquer(Request $request, Lot $lot, LotService $svc)
    {
        $d = $request->validate(['motif' => 'required|string|max:500', 'cascade' => 'boolean']);

        return ['lots_bloques' => $svc->bloquer($lot, $d['motif'], $request->user(), $d['cascade'] ?? true)];
    }

    public function debloquer(Request $request, Lot $lot, LotService $svc)
    {
        return $this->trace->resumeLot($svc->debloquer($lot, $request->user()));
    }

    /** Données de l'étiquette (le QR / code-barres est dessiné par l'interface). */
    public function etiquette(Lot $lot)
    {
        $r = $this->trace->resumeLot($lot);

        return $r + [
            'code' => $lot->codeEtiquette(),
            'societe' => config('gestion.societe.nom'),
            'nb_etiquettes' => $lot->type === Lot::INTERNE ? (int) $lot->quantite_initiale : 1,
        ];
    }

    private function fiche(Lot $lot): array
    {
        $lot->load('stocks.emplacement.depot');

        return $this->trace->resumeLot($lot) + [
            'emplacements' => $lot->stocks->where('quantite', '>', 0)->values()->map(fn ($s) => [
                'emplacement_id' => $s->emplacement_id,
                'emplacement' => $s->emplacement->depot->code.'/'.$s->emplacement->code,
                'type' => $s->emplacement->type,
                'quantite' => (float) $s->quantite,
            ]),
            'amont' => $this->trace->amont($lot),
        ];
    }
}
