<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\Article;
use App\Models\Colisage;
use App\Models\Format;
use App\Models\ProduitFormat;

/**
 * Formats prévus par produit et colisage (notes 8 et 9).
 * On vend toujours à l'unité : le colis n'est qu'une équivalence affichée (2 cartons de 12 + 3).
 */
class ColisageService
{
    /** @var array<string, ?Colisage> */
    private array $memo = [];

    /** Colisage à afficher : celui choisi pour le produit, sinon le premier colisage actif du format. */
    public function pour(?int $produitId, ?int $formatId): ?Colisage
    {
        if (! $formatId) {
            return null;
        }
        $cle = "{$produitId}-{$formatId}";
        if (! array_key_exists($cle, $this->memo)) {
            $choisi = $produitId ? ProduitFormat::where('produit_id', $produitId)->where('format_id', $formatId)->where('actif', true)->value('colisage_id') : null;
            $this->memo[$cle] = $choisi
                ? Colisage::where('actif', true)->find($choisi)
                : Colisage::where('format_id', $formatId)->where('actif', true)->orderBy('id')->first();
        }

        return $this->memo[$cle];
    }

    /** Ajoute « colisage » {libelle, libelle_ar, unites} à chaque ligne qui a un article (chargé) et un format. */
    public function decorer(iterable $lignes): void
    {
        foreach ($lignes as $l) {
            $c = $this->pour($l->article?->produit_id, $l->format_id);
            $l->setAttribute('colisage', $c ? $c->only('libelle', 'libelle_ar', 'unites') : null);
        }
    }

    /** Refuse un format non prévu pour le produit (si le produit a une liste de formats). */
    public function verifierFormat(Article $article, int $formatId, string $prefixe = ''): void
    {
        $prevus = ProduitFormat::where('produit_id', $article->produit_id)->where('actif', true)->pluck('format_id');
        if ($prevus->isNotEmpty() && ! $prevus->contains($formatId)) {
            $article->loadMissing('produit');
            throw new RegleMetier($prefixe.'le format « '.Format::whereKey($formatId)->value('libelle').' » n\'est pas prévu pour '.$article->produit->nom_fr.'.');
        }
    }
}
