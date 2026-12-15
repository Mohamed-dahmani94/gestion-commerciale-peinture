<?php

namespace App\Services;

use App\Models\BonLivraison;
use App\Models\Client;
use App\Models\Commande;
use App\Models\Reglement;
use App\Models\Retour;

/**
 * Solde client = BL livrés (facturés ou non) - règlements (les remboursements sont négatifs)
 *               - retours réceptionnés.
 * Un BL préparé mais pas encore livré n'entre pas dans le solde : il compte dans l'encours.
 * Un solde positif = le client doit de l'argent.
 */
class CompteClientService
{
    public function solde(Client|int $client): float
    {
        $id = $client instanceof Client ? $client->id : $client;

        $livre = (float) BonLivraison::where('client_id', $id)->where('statut', 'livre')->sum('total_ttc');
        $regle = (float) Reglement::where('client_id', $id)->sum('montant');
        $avoirs = (float) Retour::where('client_id', $id)->whereIn('statut', ['recu', 'traite'])->sum('montant_ttc');

        return round($livre - $regle - $avoirs, 2);
    }

    /** Solde du client juste après un règlement donné (pour le reçu) : mouvements jusqu'à sa date, lui compris. */
    public function soldeAu(int $clientId, Reglement $reglement): float
    {
        $d = $reglement->date->toDateString();
        $livre = (float) BonLivraison::where('client_id', $clientId)->where('statut', '!=', 'annule')->whereDate('date', '<=', $d)->sum('total_ttc');
        $avoirs = (float) Retour::where('client_id', $clientId)->whereIn('statut', ['recu', 'traite'])->whereDate('date', '<=', $d)->sum('montant_ttc');
        $regle = (float) Reglement::where('client_id', $clientId)
            ->where(fn ($q) => $q->whereDate('date', '<', $d)->orWhere(fn ($w) => $w->whereDate('date', $d)->where('id', '<=', $reglement->id)))
            ->sum('montant');

        return round($livre - $avoirs - $regle, 2);
    }

    /**
     * Encours = ce qui est engagé mais pas encore dans le solde :
     *  - le montant restant des commandes validées (après leurs BL non annulés) ;
     *  - les BL préparés et pas encore livrés.
     * Sert au contrôle du plafond : sans lui, plusieurs commandes sous le plafond le dépassent ensemble.
     * Une commande soldée n'a plus de reste : il sort de l'encours.
     */
    public function encours(Client|int $client, ?int $saufCommandeId = null): float
    {
        $id = $client instanceof Client ? $client->id : $client;

        $prepares = (float) BonLivraison::where('client_id', $id)->where('statut', 'prepare')->sum('total_ttc');

        $commandes = Commande::where('client_id', $id)->where('statut', 'validee')
            ->when($saufCommandeId, fn ($q, $c) => $q->whereKeyNot($c))
            ->get(['id', 'total_ttc']);
        if ($commandes->isEmpty()) {
            return round($prepares, 2);
        }
        $servi = BonLivraison::whereIn('commande_id', $commandes->pluck('id'))->where('statut', '!=', 'annule')
            ->groupBy('commande_id')->selectRaw('commande_id, sum(total_ttc) as t')->pluck('t', 'commande_id');

        $reste = $commandes->sum(fn ($c) => max(0, (float) $c->total_ttc - (float) ($servi[$c->id] ?? 0)));

        return round($reste + $prepares, 2);
    }

    public function detail(Client $client): array
    {
        $bl = BonLivraison::where('client_id', $client->id)->where('statut', 'livre');

        return [
            'total_bl_factures' => round((float) (clone $bl)->where('a_facturer', true)->sum('total_ttc'), 2),
            'total_bl_non_factures' => round((float) (clone $bl)->where('a_facturer', false)->sum('total_ttc'), 2),
            'total_reglements' => round((float) Reglement::where('client_id', $client->id)->sum('montant'), 2),
            'total_avoirs' => round((float) Retour::where('client_id', $client->id)->whereIn('statut', ['recu', 'traite'])->sum('montant_ttc'), 2),
            'solde' => $this->solde($client),
            'encours' => $this->encours($client),
            'plafond_credit' => (float) $client->plafond_credit,
        ];
    }
}
