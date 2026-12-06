<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\Lot;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LotService
{
    public function __construct(private TracabiliteService $trace) {}

    /**
     * Bloque un lot (plus aucune vente / conditionnement possible).
     * Avec $cascade, bloque aussi tous les lots fabriqués à partir de lui.
     *
     * @return array<int,string> numéros des lots bloqués
     */
    public function bloquer(Lot $lot, string $motif, User $user, bool $cascade = true): array
    {
        if (trim($motif) === '') {
            throw new RegleMetier('Indiquez le motif du blocage.');
        }

        return DB::transaction(function () use ($lot, $motif, $user, $cascade) {
            $ids = $cascade ? $this->trace->idsAval($lot->id) : [$lot->id];
            $lots = Lot::whereIn('id', $ids)->where('statut', Lot::DISPONIBLE)->get();
            foreach ($lots as $l) {
                $l->update([
                    'statut' => Lot::BLOQUE,
                    'motif_blocage' => $l->id === $lot->id ? $motif : "{$motif} (lot source {$lot->numero})",
                    'bloque_par' => $user->id,
                    'bloque_le' => now(),
                ]);
                Journal::log('lot.bloque', $l, ['motif' => $motif], $user->id);
            }

            return $lots->pluck('numero')->all();
        });
    }

    public function debloquer(Lot $lot, User $user): Lot
    {
        if (! $lot->estBloque()) {
            throw new RegleMetier("Le lot {$lot->numero} n'est pas bloqué.");
        }
        $lot->update(['statut' => Lot::DISPONIBLE, 'motif_blocage' => null, 'bloque_par' => null, 'bloque_le' => null]);
        Journal::log('lot.debloque', $lot, [], $user->id);

        return $lot;
    }
}
