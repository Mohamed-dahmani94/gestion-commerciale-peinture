<?php

namespace App\Services;

use App\Models\BonLivraison;
use App\Models\Client;
use App\Models\Reglement;
use App\Models\Retour;

/**
 * Solde client = BL (facturés ou non) - règlements (les remboursements sont négatifs)
 *               - retours réceptionnés.
 * Un solde positif = le client doit de l'argent.
 */
class CompteClientService
{
    public function solde(Client|int $client): float
    {
        $id = $client instanceof Client ? $client->id : $client;

        $livre = (float) BonLivraison::where('client_id', $id)->where('statut', '!=', 'annule')->sum('total_ttc');
        $regle = (float) Reglement::where('client_id', $id)->sum('montant');
        $avoirs = (float) Retour::where('client_id', $id)->whereIn('statut', ['recu', 'traite'])->sum('montant_ttc');

        return round($livre - $regle - $avoirs, 2);
    }

    public function detail(Client $client): array
    {
        $bl = BonLivraison::where('client_id', $client->id)->where('statut', '!=', 'annule');

        return [
            'total_bl_factures' => round((float) (clone $bl)->where('a_facturer', true)->sum('total_ttc'), 2),
            'total_bl_non_factures' => round((float) (clone $bl)->where('a_facturer', false)->sum('total_ttc'), 2),
            'total_reglements' => round((float) Reglement::where('client_id', $client->id)->sum('montant'), 2),
            'total_avoirs' => round((float) Retour::where('client_id', $client->id)->whereIn('statut', ['recu', 'traite'])->sum('montant_ttc'), 2),
            'solde' => $this->solde($client),
            'plafond_credit' => (float) $client->plafond_credit,
        ];
    }
}
