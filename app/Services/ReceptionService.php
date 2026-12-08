<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\Article;
use App\Models\Emplacement;
use App\Models\Format;
use App\Models\Lot;
use App\Models\Reception;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReceptionService
{
    public function __construct(private Numerotation $num, private StockService $stock) {}

    /**
     * $data = [
     *   fournisseur_id, depot_id, date, reference_fournisseur?, notes?,
     *   lignes: [
     *     { type: 'vrac', article_id, numero_lot_fournisseur, dlu, date_fabrication?,
     *       conditionnement_fournisseur?, nb_colis?, quantite, unite: 'kg'|'L', prix_unitaire?, emplacement_id },
     *     { type: 'negoce', article_id, format_id, quantite (unités), poids_unitaire_kg? (format libre),
     *       numero_lot_fournisseur?, dlu?, prix_unitaire? (par unité), emplacement_id },
     *     { type: 'composant', composant_id, quantite, prix_unitaire?, emplacement_id },
     *   ]
     * ]
     */
    public function creer(array $data): Reception
    {
        return DB::transaction(function () use ($data) {
            $date = Carbon::parse($data['date']);
            $reception = Reception::create([
                'numero' => $this->num->document('BR', 5, $date),
                'fournisseur_id' => $data['fournisseur_id'],
                'depot_id' => $data['depot_id'],
                'date' => $date,
                'reference_fournisseur' => $data['reference_fournisseur'] ?? null,
                'notes' => $data['notes'] ?? null,
                'user_id' => auth()->id(),
            ]);

            foreach ($data['lignes'] as $i => $l) {
                $emp = Emplacement::findOrFail($l['emplacement_id']);
                if ($emp->depot_id != $data['depot_id']) {
                    throw new RegleMetier('Ligne '.($i + 1).' : l\'emplacement n\'appartient pas au dépôt de la réception.');
                }

                if ($l['type'] === 'vrac') {
                    $this->ligneVrac($reception, $l, $date, $i);
                } elseif ($l['type'] === 'negoce') {
                    $this->ligneNegoce($reception, $l, $date, $i);
                } else {
                    $ligne = $reception->lignes()->create([
                        'type' => 'composant',
                        'composant_id' => $l['composant_id'],
                        'quantite_saisie' => $l['quantite'],
                        'unite' => 'pièce',
                        'quantite' => $l['quantite'],
                        'prix_unitaire' => $l['prix_unitaire'] ?? null,
                        'emplacement_id' => $emp->id,
                    ]);
                    $this->stock->entrerComposant($l['composant_id'], $emp->id, (float) $l['quantite'], 'reception', $reception);
                }
            }

            // Valeur de l'achat (dette envers le fournisseur) : montant saisi, sinon quantité × prix
            $calcule = $reception->lignes()->get()->sum(fn ($l) => (float) $l->quantite_saisie * (float) $l->prix_unitaire);
            $reception->update(['montant_ttc' => round(isset($data['montant_ttc']) && $data['montant_ttc'] !== '' ? (float) $data['montant_ttc'] : $calcule, 2)]);

            Journal::log('reception.creee', $reception);

            return $reception->load('lignes.lot');
        });
    }

    private function ligneVrac(Reception $reception, array $l, Carbon $date, int $i): void
    {
        $article = Article::with('produit')->findOrFail($l['article_id']);
        $unite = $l['unite'] ?? 'kg';
        $qteKg = (float) $l['quantite'];
        if ($unite === 'L') {
            $densite = (float) $article->produit->densite;
            if ($densite <= 0) {
                throw new RegleMetier('Ligne '.($i + 1).' : la densité du produit '.$article->produit->nom_fr.' est nécessaire pour convertir les litres en kg.');
            }
            $qteKg = round($qteKg * $densite, 3);
        }

        $lot = Lot::create([
            'numero' => $this->num->lotFournisseur($date),
            'type' => Lot::FOURNISSEUR,
            'statut' => Lot::DISPONIBLE,
            'article_id' => $article->id,
            'fournisseur_id' => $reception->fournisseur_id,
            'numero_lot_fournisseur' => $l['numero_lot_fournisseur'],
            'date_fabrication' => $l['date_fabrication'] ?? null,
            'dlu' => $l['dlu'] ?? null,
            'quantite_initiale' => $qteKg,
        ]);

        $ligne = $reception->lignes()->create([
            'type' => 'vrac',
            'article_id' => $article->id,
            'conditionnement_fournisseur' => $l['conditionnement_fournisseur'] ?? null,
            'nb_colis' => $l['nb_colis'] ?? null,
            'quantite_saisie' => $l['quantite'],
            'unite' => $unite,
            'quantite' => $qteKg,
            'prix_unitaire' => $l['prix_unitaire'] ?? null,
            'lot_id' => $lot->id,
            'emplacement_id' => $l['emplacement_id'],
        ]);
        $lot->update(['reception_ligne_id' => $ligne->id]);

        $this->stock->entrerLot($lot, (int) $l['emplacement_id'], $qteKg, 'reception', $reception);
    }

    /**
     * Négoce : produit acheté prêt à vendre (bidons d'une autre marque, outillage...).
     * Le lot est créé directement en unités vendables, comme un lot conditionné à l'usine.
     */
    private function ligneNegoce(Reception $reception, array $l, Carbon $date, int $i): void
    {
        $article = Article::findOrFail($l['article_id']);
        if ($article->nature === Article::MATIERE) {
            throw new RegleMetier('Ligne '.($i + 1).' : une matière première se reçoit en vrac, pas en négoce.');
        }
        $format = Format::findOrFail($l['format_id']);
        $poids = $format->estLibre() ? (float) ($l['poids_unitaire_kg'] ?? 0) : (float) $format->poids_kg;
        if ($poids <= 0) {
            throw new RegleMetier('Ligne '.($i + 1).' : indiquez le poids unitaire pour le format '.$format->libelle.'.');
        }
        $n = (float) $l['quantite'];
        if ($n != floor($n) || $n <= 0) {
            throw new RegleMetier('Ligne '.($i + 1).' : le nombre d\'unités doit être un entier positif.');
        }

        $lot = Lot::create([
            'numero' => $this->num->lotFournisseur($date),
            'type' => Lot::INTERNE,
            'statut' => Lot::DISPONIBLE,
            'article_id' => $article->id,
            'format_id' => $format->id,
            'poids_unitaire_kg' => $poids,
            'fournisseur_id' => $reception->fournisseur_id,
            'numero_lot_fournisseur' => $l['numero_lot_fournisseur'] ?? null,
            'date_fabrication' => $l['date_fabrication'] ?? null,
            'dlu' => $l['dlu'] ?? null,
            'quantite_initiale' => $n,
        ]);

        $ligne = $reception->lignes()->create([
            'type' => 'negoce',
            'article_id' => $article->id,
            'format_id' => $format->id,
            'poids_unitaire_kg' => $poids,
            'quantite_saisie' => $n,
            'unite' => 'unité',
            'quantite' => $n,
            'prix_unitaire' => $l['prix_unitaire'] ?? null,
            'lot_id' => $lot->id,
            'emplacement_id' => $l['emplacement_id'],
        ]);
        $lot->update(['reception_ligne_id' => $ligne->id]);

        $this->stock->entrerLot($lot, (int) $l['emplacement_id'], $n, 'reception', $reception);
    }
}
