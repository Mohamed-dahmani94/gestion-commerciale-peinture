<?php

namespace App\Services;

use App\Models\Sequence;
use Illuminate\Support\Facades\DB;

/**
 * Numérotation continue, sans trou, des documents.
 * À appeler à l'intérieur d'une transaction.
 */
class Numerotation
{
    /** Ex. document('BL') => BL-2026-00001 (repart à 1 chaque année). */
    public function document(string $prefixe, int $chiffres = 5, ?\DateTimeInterface $date = null): string
    {
        $annee = ($date ?? now())->format('Y');
        $n = $this->suivant("{$prefixe}-{$annee}");

        return sprintf('%s-%s-%0'.$chiffres.'d', $prefixe, $annee, $n);
    }

    /** Lot interne : L-AAMMJJ-NN (NN = rang du lot dans la journée). */
    public function lotInterne(\DateTimeInterface $date): string
    {
        $jour = $date->format('ymd');
        $n = $this->suivant("L-{$jour}");

        return sprintf('L-%s-%02d', $jour, $n);
    }

    /** Lot fournisseur enregistré : F-AAMMJJ-NN. */
    public function lotFournisseur(\DateTimeInterface $date): string
    {
        $jour = $date->format('ymd');
        $n = $this->suivant("F-{$jour}");

        return sprintf('F-%s-%02d', $jour, $n);
    }

    /** Lot de vrac fabriqué à l'usine : M-AAMMJJ-NN. */
    public function lotFabrication(\DateTimeInterface $date): string
    {
        $jour = $date->format('ymd');
        $n = $this->suivant("M-{$jour}");

        return sprintf('M-%s-%02d', $jour, $n);
    }

    private function suivant(string $cle): int
    {
        $seq = Sequence::where('cle', $cle)->lockForUpdate()->first();
        if (! $seq) {
            Sequence::insertOrIgnore(['cle' => $cle, 'dernier' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $seq = Sequence::where('cle', $cle)->lockForUpdate()->first();
        }
        $seq->dernier++;
        $seq->save();

        return $seq->dernier;
    }
}
