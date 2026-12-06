<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\Emplacement;
use App\Models\Lot;
use App\Models\Mouvement;
use App\Models\Stock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Seul point d'entrée pour modifier le stock : chaque variation met à jour
 * la table stocks et écrit un mouvement. À appeler dans une transaction.
 */
class StockService
{
    private const EPSILON = 0.0005;

    public function entrerLot(Lot $lot, int $emplacementId, float $qte, string $type, ?Model $doc = null, ?string $motif = null): void
    {
        $this->mouvement($lot->id, null, $emplacementId, abs($qte), $type, $doc, $motif);
    }

    public function sortirLot(Lot $lot, int $emplacementId, float $qte, string $type, ?Model $doc = null, ?string $motif = null): void
    {
        $this->mouvement($lot->id, null, $emplacementId, -abs($qte), $type, $doc, $motif);
    }

    public function entrerComposant(int $composantId, int $emplacementId, float $qte, string $type, ?Model $doc = null): void
    {
        $this->mouvement(null, $composantId, $emplacementId, abs($qte), $type, $doc);
    }

    public function sortirComposant(int $composantId, int $emplacementId, float $qte, string $type, ?Model $doc = null): void
    {
        $this->mouvement(null, $composantId, $emplacementId, -abs($qte), $type, $doc, null, config('gestion.stock_emballage_negatif'));
    }

    public function transfererLot(Lot $lot, int $de, int $vers, float $qte, ?string $motif = null): void
    {
        if ($de === $vers) {
            throw new RegleMetier('Emplacement de départ et d\'arrivée identiques.');
        }
        $this->sortirLot($lot, $de, $qte, 'transfert_sortie', null, $motif);
        $this->entrerLot($lot, $vers, $qte, 'transfert_entree', null, $motif);
    }

    public function quantite(?int $lotId, ?int $composantId, int $emplacementId): float
    {
        return (float) Stock::where('lot_id', $lotId)->where('composant_id', $composantId)
            ->where('emplacement_id', $emplacementId)->value('quantite');
    }

    /**
     * Emplacements où prendre un composant, dans un dépôt, du plus fourni au moins fourni.
     *
     * @return Collection<int, Stock>
     */
    public function stocksComposantDansDepot(int $composantId, int $depotId): Collection
    {
        return Stock::where('composant_id', $composantId)
            ->whereIn('emplacement_id', Emplacement::where('depot_id', $depotId)->select('id'))
            ->orderByDesc('quantite')->get();
    }

    private function mouvement(?int $lotId, ?int $composantId, int $emplacementId, float $qte, string $type, ?Model $doc, ?string $motif = null, bool $negatifAutorise = false): void
    {
        $stock = Stock::where('lot_id', $lotId)->where('composant_id', $composantId)
            ->where('emplacement_id', $emplacementId)->lockForUpdate()->first();
        if (! $stock) {
            $stock = Stock::create(['lot_id' => $lotId, 'composant_id' => $composantId, 'emplacement_id' => $emplacementId, 'quantite' => 0]);
        }

        $nouveau = round((float) $stock->quantite + $qte, 3);
        if ($nouveau < -self::EPSILON && ! $negatifAutorise) {
            $quoi = $lotId ? 'lot '.Lot::find($lotId)?->numero : 'emballage #'.$composantId;
            $emp = Emplacement::with('depot')->find($emplacementId);
            throw new RegleMetier(sprintf(
                'Stock insuffisant pour le %s à l\'emplacement %s : disponible %s, demandé %s.',
                $quoi, $emp ? $emp->depot->code.'/'.$emp->code : $emplacementId,
                rtrim(rtrim(number_format((float) $stock->quantite, 3, '.', ''), '0'), '.'),
                rtrim(rtrim(number_format(abs($qte), 3, '.', ''), '0'), '.')
            ));
        }
        $stock->quantite = $nouveau;
        $stock->save();

        Mouvement::create([
            'type' => $type,
            'lot_id' => $lotId,
            'composant_id' => $composantId,
            'emplacement_id' => $emplacementId,
            'quantite' => $qte,
            'document_type' => $doc ? class_basename($doc) : null,
            'document_id' => $doc?->getKey(),
            'user_id' => auth()->id(),
            'motif' => $motif,
        ]);
    }
}
