<?php

namespace App\Services;

use App\Models\BonLivraison;
use App\Models\Client;
use App\Models\Fournisseur;
use App\Models\MouvementTresorerie;
use App\Models\Reception;
use App\Models\Reglement;
use App\Models\Retour;
use Illuminate\Support\Collection;

/**
 * Relevés de compte (note 17) et soldes par période (note 18).
 *
 * Client : un BL augmente ce qu'il doit (débit) ; un retour et un règlement le diminuent (crédit).
 * Fournisseur : une réception augmente ce qu'on lui doit (crédit) ; un paiement le diminue (débit).
 * Le solde affiché est toujours le vrai solde, même quand on ne montre qu'une nature de mouvements.
 */
class ReleveService
{
    public const NATURES = ['tout', 'marchandise', 'argent'];

    /** @return array{ouverture: float, lignes: array, cloture: float, totaux: array} */
    public function client(Client $client, ?string $du, ?string $au, string $nature = 'tout'): array
    {
        return $this->releve($this->mouvementsClient($client->id), $du, $au, $nature);
    }

    public function fournisseur(Fournisseur $fournisseur, ?string $du, ?string $au, string $nature = 'tout'): array
    {
        return $this->releve($this->mouvementsFournisseur($fournisseur->id), $du, $au, $nature);
    }

    /** Mouvements d'un client : sens + = il nous doit plus. */
    public function mouvementsClient(int $clientId): Collection
    {
        $bl = BonLivraison::where('client_id', $clientId)->where('statut', '!=', 'annule')->get(['id', 'numero', 'date', 'total_ttc', 'a_facturer'])
            ->map(fn ($b) => ['date' => $b->date->toDateString(), 'nature' => 'marchandise', 'type' => 'bl', 'id' => $b->id, 'numero' => $b->numero,
                'libelle' => 'Livraison'.($b->a_facturer ? ' (à facturer)' : ''), 'montant' => (float) $b->total_ttc]);
        $retours = Retour::where('client_id', $clientId)->whereIn('statut', ['recu', 'traite'])->get(['id', 'numero', 'date', 'montant_ttc'])
            ->map(fn ($r) => ['date' => $r->date->toDateString(), 'nature' => 'marchandise', 'type' => 'retour', 'id' => $r->id, 'numero' => $r->numero,
                'libelle' => 'Retour (avoir)', 'montant' => -(float) $r->montant_ttc]);
        $reglements = Reglement::where('client_id', $clientId)->get(['id', 'numero', 'date', 'mode', 'montant', 'cheque_numero', 'cheque_banque'])
            ->map(fn ($r) => ['date' => $r->date->toDateString(), 'nature' => 'argent', 'type' => 'reglement', 'id' => $r->id, 'numero' => $r->numero,
                'libelle' => ((float) $r->montant < 0 ? 'Remboursement' : 'Règlement').' '.self::mode($r->mode).($r->cheque_numero ? " n° {$r->cheque_numero}" : ''),
                'montant' => -(float) $r->montant]);

        return $bl->concat($retours)->concat($reglements);
    }

    /** Mouvements d'un fournisseur : sens + = on lui doit plus. */
    public function mouvementsFournisseur(int $fournisseurId): Collection
    {
        $receptions = Reception::where('fournisseur_id', $fournisseurId)->get(['id', 'numero', 'date', 'montant_ttc', 'reference_fournisseur'])
            ->map(fn ($r) => ['date' => $r->date->toDateString(), 'nature' => 'marchandise', 'type' => 'reception', 'id' => $r->id, 'numero' => $r->numero,
                'libelle' => 'Réception'.($r->reference_fournisseur ? " (réf. {$r->reference_fournisseur})" : ''), 'montant' => (float) $r->montant_ttc]);
        $paiements = MouvementTresorerie::where('fournisseur_id', $fournisseurId)->where('type', 'paiement_fournisseur')->where('annule', false)
            ->get(['id', 'numero', 'date', 'montant', 'mode', 'reference'])
            ->map(fn ($m) => ['date' => $m->date->toDateString(), 'nature' => 'argent', 'type' => 'paiement', 'id' => $m->id, 'numero' => $m->numero,
                'libelle' => 'Paiement '.self::mode($m->mode).($m->reference ? " ({$m->reference})" : ''), 'montant' => (float) $m->montant]); // montant < 0

        return $receptions->concat($paiements);
    }

    private function releve(Collection $mouvements, ?string $du, ?string $au, string $nature): array
    {
        $tri = $mouvements->sortBy([['date', 'asc'], ['type', 'asc'], ['id', 'asc']])->values();
        $ouverture = $du ? round($tri->where('date', '<', $du)->sum('montant'), 2) : 0.0;
        $solde = $ouverture;
        $lignes = [];
        $debit = $credit = 0.0;
        foreach ($tri as $m) {
            if (($du && $m['date'] < $du) || ($au && $m['date'] > $au)) {
                continue;
            }
            $solde = round($solde + $m['montant'], 2);
            if ($nature !== 'tout' && $m['nature'] !== $nature) {
                continue;
            }
            $m['debit'] = $m['montant'] > 0 ? round($m['montant'], 2) : 0.0;
            $m['credit'] = $m['montant'] < 0 ? round(-$m['montant'], 2) : 0.0;
            $m['solde'] = $solde;
            $debit += $m['debit'];
            $credit += $m['credit'];
            $lignes[] = $m;
        }

        return [
            'du' => $du, 'au' => $au, 'nature' => $nature,
            'ouverture' => $ouverture,
            'lignes' => $lignes,
            'totaux' => ['debit' => round($debit, 2), 'credit' => round($credit, 2)],
            'cloture' => $solde,
        ];
    }

    /** Ouverture, mouvements de la période et clôture pour une liste de mouvements (note 18). */
    public static function periode(Collection $mouvements, ?string $du, ?string $au): array
    {
        $avant = $du ? $mouvements->where('date', '<', $du) : collect();
        $dans = $mouvements->filter(fn ($m) => (! $du || $m['date'] >= $du) && (! $au || $m['date'] <= $au));
        $ouverture = round($avant->sum('montant'), 2);
        $plus = round($dans->where('montant', '>', 0)->sum('montant'), 2);
        $moins = round(-$dans->where('montant', '<', 0)->sum('montant'), 2);

        return ['ouverture' => $ouverture, 'plus' => $plus, 'moins' => $moins, 'cloture' => round($ouverture + $plus - $moins, 2)];
    }

    public static function mode(?string $mode): string
    {
        return ['especes' => 'en espèces', 'cheque' => 'par chèque', 'virement' => 'par virement'][$mode] ?? '';
    }
}
