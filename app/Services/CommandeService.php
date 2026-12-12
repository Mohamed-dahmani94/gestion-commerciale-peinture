<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\Client;
use App\Models\Commande;
use App\Models\Format;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CommandeService
{
    public function __construct(
        private Numerotation $num,
        private TarifService $tarifs,
        private CompteClientService $compte,
    ) {}

    /**
     * $data = [ uuid?, client_id, date?, mode_livraison, a_facturer, notes?, saisie_hors_ligne?,
     *           lignes: [ { article_id, format_id, quantite, poids_unitaire_kg? (libre), remise_pct? } ] ]
     * Idempotent sur uuid (synchronisation hors-ligne : renvoyer deux fois ne crée pas de doublon).
     */
    public function creer(array $data, User $user): Commande
    {
        if (! empty($data['uuid']) && ($existante = Commande::where('uuid', $data['uuid'])->first())) {
            return $existante->load('lignes');
        }

        return DB::transaction(function () use ($data, $user) {
            $client = Client::findOrFail($data['client_id']);
            $this->verifierAccesClient($user, $client);

            $date = Carbon::parse($data['date'] ?? now());
            $remiseMax = (float) $user->droitCommercial('remise_max_pct');

            $commande = Commande::create([
                'uuid' => $data['uuid'] ?? (string) \Illuminate\Support\Str::uuid(),
                'numero' => $this->num->document('CM', 5, $date),
                'client_id' => $client->id,
                'commercial_id' => $user->role === User::COMMERCIAL ? $user->id : $client->commercial_id,
                'date' => $date,
                'statut' => 'validee',
                'mode_livraison' => $data['mode_livraison'] ?? 'livraison',
                'a_facturer' => (bool) ($data['a_facturer'] ?? false),
                'notes' => $data['notes'] ?? null,
                'saisie_hors_ligne' => (bool) ($data['saisie_hors_ligne'] ?? false),
                'user_id' => $user->id,
            ]);

            $total = 0;
            foreach ($data['lignes'] as $l) {
                $format = Format::findOrFail($l['format_id']);
                $poids = $format->estLibre() ? (float) ($l['poids_unitaire_kg'] ?? 0) : (float) $format->poids_kg;
                if ($poids <= 0) {
                    throw new RegleMetier("Indiquez le poids pour le format {$format->libelle}.");
                }
                $remise = (float) ($l['remise_pct'] ?? 0);
                if ($remise > $remiseMax) {
                    throw new RegleMetier("Remise de {$remise}% non autorisée (maximum {$remiseMax}%).");
                }
                $pu = $this->tarifs->prix($client->id, (int) $l['article_id'], $format, $poids);
                $montant = round($pu * (int) $l['quantite'] * (1 - $remise / 100), 2);
                $commande->lignes()->create([
                    'article_id' => $l['article_id'],
                    'format_id' => $format->id,
                    'poids_unitaire_kg' => $poids,
                    'quantite' => (int) $l['quantite'],
                    'prix_unitaire_ttc' => $pu,
                    'remise_pct' => $remise,
                    'montant_ttc' => $montant,
                ]);
                $total += $montant;
            }
            $commande->total_ttc = round($total, 2);

            // Plafond de crédit : solde + commandes validées non livrées + cette commande.
            // Au-delà, la commande attend la validation de l'administrateur.
            $plafond = (float) $client->plafond_credit;
            $engage = $this->compte->solde($client) + $this->compte->encours($client, $commande->id);
            if ($plafond > 0 && $engage + $commande->total_ttc > $plafond
                && ! $user->droitCommercial('peut_depasser_plafond')) {
                $commande->statut = 'en_attente_validation';
                $commande->motif_attente = 'Dépassement du plafond de crédit';
            }
            $commande->save();

            Journal::log('commande.creee', $commande, ['statut' => $commande->statut], $user->id);

            return $commande->load('lignes');
        });
    }

    public function valider(Commande $commande, User $admin): Commande
    {
        if ($commande->statut !== 'en_attente_validation') {
            throw new RegleMetier('Cette commande n\'est pas en attente de validation.');
        }
        $commande->update(['statut' => 'validee', 'motif_attente' => null]);
        Journal::log('commande.validee', $commande, [], $admin->id);

        return $commande;
    }

    /**
     * Solde une commande servie en partie : le reste ne sera pas livré.
     * Il faut au moins un BL non annulé ; le reste sort de l'encours du client.
     */
    public function solder(Commande $commande, User $user, ?string $motif = null): Commande
    {
        return DB::transaction(function () use ($commande, $user, $motif) {
            $commande = Commande::lockForUpdate()->findOrFail($commande->id);
            if ($commande->statut !== 'validee') {
                throw new RegleMetier("La commande {$commande->numero} ne peut pas être soldée (statut : {$commande->statut}).");
            }
            if (! $commande->bonsLivraison()->where('statut', '!=', 'annule')->exists()) {
                throw new RegleMetier('Aucun BL sur cette commande : annulez-la plutôt que la solder.');
            }
            $commande->update(['statut' => 'soldee']);
            Journal::log('commande.soldee', $commande, array_filter(['motif' => $motif]), $user->id);

            return $commande;
        });
    }

    public function verifierAccesClient(User $user, Client $client): void
    {
        if ($user->role === User::COMMERCIAL && ! $user->droitCommercial('voit_tous_clients')
            && $client->commercial_id !== $user->id) {
            throw new RegleMetier('Ce client n\'est pas dans votre portefeuille.');
        }
    }
}
