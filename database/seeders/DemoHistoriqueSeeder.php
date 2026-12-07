<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\Client;
use App\Models\Composant;
use App\Models\Emplacement;
use App\Models\Format;
use App\Models\Fournisseur;
use App\Models\User;
use App\Services\CommandeService;
use App\Services\CompteClientService;
use App\Services\ConditionnementService;
use App\Services\LivraisonService;
use App\Services\ReceptionService;
use App\Services\ReglementService;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Démo uniquement : rejoue ~3 mois d'activité (réceptions, conditionnements, commandes,
 * BL livrés, encaissements) à travers les vrais services, pour remplir les statistiques.
 * Appelé par DemoSeeder sur une base vide. Tirages aléatoires reproductibles (graine fixe).
 */
class DemoHistoriqueSeeder extends Seeder
{
    public int $jours = 90;

    public function run(): void
    {
        mt_srand(2026);
        $admin = User::where('username', 'admin')->firstOrFail();
        $com = User::where('username', 'commercial')->firstOrFail();
        $livreur = User::where('username', 'livreur')->firstOrFail();
        $fourn = Fournisseur::firstOrFail();
        $articles = Article::with('produit')->get();
        $clients = Client::all();
        $vrac = Emplacement::where('code', 'VRAC')->firstOrFail();
        $a1 = Emplacement::where('code', 'A1')->firstOrFail();
        $formats = Format::whereIn('code', ['1KG', '15KG', '20KG', '25KG'])->get()->keyBy('code');

        $svcRec = app(ReceptionService::class);
        $svcCond = app(ConditionnementService::class);
        $svcCmd = app(CommandeService::class);
        $svcLiv = app(LivraisonService::class);
        $svcReg = app(ReglementService::class);
        $compte = app(CompteClientService::class);

        $debut = now()->startOfDay()->subDays($this->jours);
        Carbon::setTestNow($debut->copy()->setTime(8, 0));
        auth()->login($admin);
        foreach (Composant::all() as $c) {
            app(StockService::class)->entrerComposant($c->id, Emplacement::where('code', 'EMB')->value('id'), 5000, 'inventaire');
        }

        for ($j = 0; $j < $this->jours - 3; $j++) {
            $jour = $debut->copy()->addDays($j);
            if ($jour->isFriday()) {
                continue;
            }
            Carbon::setTestNow($jour->copy()->setTime(8, 30));

            // Chaque lundi : arrivage de vrac puis mise en bidons
            if ($j === 0 || $jour->isMonday()) {
                $choix = $articles->shuffle()->take(3);
                $rec = $svcRec->creer([
                    'fournisseur_id' => $fourn->id, 'depot_id' => $vrac->depot_id, 'date' => $jour->toDateString(),
                    'reference_fournisseur' => 'BL-F-'.(2000 + $j),
                    'lignes' => $choix->map(fn ($a) => [
                        'type' => 'vrac', 'article_id' => $a->id, 'numero_lot_fournisseur' => 'RS-'.mt_rand(100, 999),
                        'dlu' => $jour->copy()->addMonths(mt_rand(6, 14))->toDateString(), 'conditionnement_fournisseur' => 'Fût',
                        'nb_colis' => 3, 'quantite' => 600, 'unite' => 'kg', 'prix_unitaire' => mt_rand(150, 190), 'emplacement_id' => $vrac->id,
                    ])->values()->all(),
                ]);
                foreach ($rec->lignes as $ligne) {
                    $sorties = [
                        ['format_id' => $formats['25KG']->id, 'quantite' => mt_rand(8, 10), 'emplacement_id' => $a1->id],
                        ['format_id' => $formats['20KG']->id, 'quantite' => mt_rand(4, 6), 'emplacement_id' => $a1->id],
                        ['format_id' => $formats['15KG']->id, 'quantite' => mt_rand(4, 6), 'emplacement_id' => $a1->id],
                        ['format_id' => $formats['1KG']->id, 'quantite' => mt_rand(30, 50), 'emplacement_id' => $a1->id],
                    ];
                    $kg = 25 * $sorties[0]['quantite'] + 20 * $sorties[1]['quantite'] + 15 * $sorties[2]['quantite'] + $sorties[3]['quantite'];
                    $svcCond->executer([
                        'article_id' => $ligne->article_id, 'date' => $jour->toDateString(),
                        'sources' => [['lot_id' => $ligne->lot_id, 'emplacement_id' => $vrac->id, 'quantite_kg' => min(600, round($kg * (1 + mt_rand(3, 12) / 1000), 1))]],
                        'sorties' => $sorties,
                    ]);
                }
            }

            // Commandes du jour, préparées et livrées le jour même
            $nb = mt_rand(1, $jour->isSaturday() ? 2 : 4);
            for ($k = 0; $k < $nb; $k++) {
                $client = $clients->random();
                $lignes = [];
                foreach ($articles->random(mt_rand(1, 3)) as $a) {
                    $f = $formats->random();
                    $lignes[] = ['article_id' => $a->id, 'format_id' => $f->id, 'quantite' => $f->code === '1KG' ? mt_rand(10, 40) : mt_rand(1, 6)];
                }
                Carbon::setTestNow($jour->copy()->setTime(9 + $k, 0));
                try {
                    $cmd = $svcCmd->creer(['client_id' => $client->id, 'date' => $jour->toDateString(), 'a_facturer' => mt_rand(1, 100) <= 45, 'lignes' => $lignes], $client->commercial_id ? $com : $admin);
                    if ($cmd->statut !== 'validee') {
                        continue;
                    }
                    $prises = [];
                    foreach ($cmd->lignes as $cl) {
                        foreach ($svcLiv->suggererLots($cl->article_id, $cl->format_id, $cl->quantite) as $s) {
                            $prises[] = ['commande_ligne_id' => $cl->id, 'lot_id' => $s['lot_id'], 'emplacement_id' => $s['emplacement_id'], 'quantite' => $s['quantite']];
                        }
                    }
                    if (! $prises) {
                        continue;
                    }
                    $bl = $svcLiv->preparer($cmd, $prises, $admin, $livreur->id);
                    Carbon::setTestNow($jour->copy()->setTime(14 + $k, 0));
                    $svcLiv->confirmerLivraison($bl, $livreur);
                } catch (\App\Exceptions\RegleMetier) {
                    // stock ou plafond insuffisant ce jour-là : la démo passe à la suite
                }
            }

            Carbon::setTestNow($jour->copy()->setTime(17, 0));
            $this->tresorerie($jour, $admin, $fourn);

            // Encaissements : quelques clients règlent une partie de leur solde
            foreach ($clients->random(mt_rand(0, 2)) as $c) {
                $solde = $compte->solde($c);
                if ($solde > 5000) {
                    $svcReg->encaisser([
                        'client_id' => $c->id, 'date' => $jour->toDateString(),
                        'mode' => mt_rand(0, 1) ? 'especes' : 'virement', 'montant' => round($solde * mt_rand(40, 90) / 100, -2),
                    ], $c->commercial_id ? $com : $admin);
                }
            }
        }

        // Commandes jamais servies faute de stock : annulées, pour une liste « à préparer » réaliste
        \App\Models\Commande::where('statut', 'validee')->where('date', '<', now()->subDays(5))->update(['statut' => 'annulee']);

        Carbon::setTestNow();
        auth()->logout();
    }

    /** Démo trésorerie : charges du mois, versements à la banque, paiements fournisseur. */
    private function tresorerie(\Carbon\Carbon $jour, User $admin, Fournisseur $fourn): void
    {
        $svc = app(\App\Services\TresorerieService::class);
        $caisse = \App\Models\CompteTresorerie::where('code', 'CAISSE')->first();
        $banque = \App\Models\CompteTresorerie::where('code', 'BANQUE')->first();
        if (! $caisse || ! $banque) {
            return;
        }
        $cat = fn ($nom) => \App\Models\CategorieTresorerie::where('nom', $nom)->value('id');
        $op = function (array $d) use ($svc, $admin, $jour) {
            try {
                $svc->operation($d + ['date' => $jour->toDateString()], $admin);
            } catch (\App\Exceptions\RegleMetier) {
                // caisse insuffisante ce jour-là
            }
        };
        if ($jour->day === 1 || $jour->day === 2) {
            $op(['type' => 'depense', 'compte_id' => $banque->id, 'categorie_id' => $cat('Loyer'), 'montant' => 60000, 'libelle' => 'Loyer local']);
        }
        if ($jour->day === 28 || ($jour->day === 27 && $jour->isThursday())) {
            $op(['type' => 'depense', 'compte_id' => $caisse->id, 'categorie_id' => $cat('Salaires'), 'montant' => 180000, 'libelle' => 'Salaires du mois']);
        }
        if ($jour->isTuesday()) {
            $op(['type' => 'depense', 'compte_id' => $caisse->id, 'categorie_id' => $cat('Carburant et transport'), 'montant' => mt_rand(6, 12) * 1000, 'libelle' => 'Carburant camion']);
        }
        if ($jour->day === 10) {
            $op(['type' => 'depense', 'compte_id' => $banque->id, 'categorie_id' => $cat('Électricité, eau, gaz'), 'montant' => mt_rand(18, 30) * 1000, 'libelle' => 'Facture Sonelgaz']);
        }
        if ($jour->isThursday()) {
            $dispo = $caisse->solde();
            if ($dispo > 150000) {
                $svc->virement(['de' => $caisse->id, 'vers' => $banque->id, 'montant' => round($dispo * 0.6, -3), 'date' => $jour->toDateString(), 'libelle' => 'Versement à la banque'], $admin);
            }
            $dette = $svc->compteFournisseur($fourn)['solde'];
            $enBanque = $banque->solde();
            if ($dette > 100000 && $enBanque > 100000) {
                $op(['type' => 'paiement_fournisseur', 'compte_id' => $banque->id, 'fournisseur_id' => $fourn->id, 'montant' => round(min($dette * mt_rand(50, 80) / 100, $enBanque * 0.8), -3), 'mode' => 'virement', 'reference' => 'VIR-'.$jour->format('md')]);
            }
        }
    }
}
