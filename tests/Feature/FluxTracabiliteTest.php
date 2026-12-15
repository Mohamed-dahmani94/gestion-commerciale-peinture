<?php

namespace Tests\Feature;

use App\Exceptions\RegleMetier;
use App\Models\Article;
use App\Models\Client;
use App\Models\CommercialSetting;
use App\Models\Couleur;
use App\Models\Emplacement;
use App\Models\Format;
use App\Models\Fournisseur;
use App\Models\Lot;
use App\Models\Produit;
use App\Models\Tarif;
use App\Models\User;
use App\Services\CommandeService;
use App\Services\CompteClientService;
use App\Services\ConditionnementService;
use App\Services\LivraisonService;
use App\Services\LotService;
use App\Services\ReceptionService;
use App\Services\RetourService;
use App\Services\StockService;
use App\Services\TracabiliteService;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Scénario complet : réception de 2 lots fournisseur, mélange en conditionnement,
 * vente à 2 clients, rappel du lot fournisseur, retour.
 */
class FluxTracabiliteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Article $blanc;

    private Fournisseur $fournisseur;

    private Emplacement $vrac;

    private Emplacement $a1;

    private Emplacement $quar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferentielSeeder::class);

        $this->admin = User::factory()->create(['role' => User::ADMIN]);
        $this->actingAs($this->admin);

        $produit = Produit::create(['code' => 'VIN', 'nom_fr' => 'Vinylique', 'nom_ar' => 'فينيليك', 'densite' => 1.4]);
        $couleur = Couleur::create(['code' => 'RAL9010', 'nom_fr' => 'Blanc', 'nom_ar' => 'أبيض', 'hex' => '#F1ECE1']);
        $this->blanc = Article::create(['produit_id' => $produit->id, 'couleur_id' => $couleur->id, 'reference' => 'VIN-9010']);
        $this->fournisseur = Fournisseur::create(['code' => 'F01', 'raison_sociale' => 'Fournisseur Peinture SARL', 'telephone' => '0550000000']);

        $this->vrac = Emplacement::where('code', 'VRAC')->first();
        $this->a1 = Emplacement::where('code', 'A1')->first();
        $this->quar = Emplacement::where('code', 'QUAR')->first();

        foreach (['25KG' => 4500, '1KG' => 220, 'LIBRE' => 190] as $code => $prix) {
            Tarif::create(['article_id' => $this->blanc->id, 'format_id' => $this->format($code)->id, 'prix_ttc' => $prix]);
        }
    }

    private function format(string $code): Format
    {
        return Format::where('code', $code)->first();
    }

    private function receptionner(): array
    {
        $r = app(ReceptionService::class)->creer([
            'fournisseur_id' => $this->fournisseur->id,
            'depot_id' => $this->vrac->depot_id,
            'date' => '2026-12-01',
            'reference_fournisseur' => 'BL-FOUR-778',
            'lignes' => [
                ['type' => 'vrac', 'article_id' => $this->blanc->id, 'numero_lot_fournisseur' => 'SUP-A', 'dlu' => '2027-06-30',
                    'conditionnement_fournisseur' => 'Fût', 'nb_colis' => 2, 'quantite' => 500, 'unite' => 'kg', 'emplacement_id' => $this->vrac->id],
                // 100 L x densité 1.4 = 140 kg
                ['type' => 'vrac', 'article_id' => $this->blanc->id, 'numero_lot_fournisseur' => 'SUP-B', 'dlu' => '2027-03-31',
                    'conditionnement_fournisseur' => 'Cuve', 'quantite' => 100, 'unite' => 'L', 'emplacement_id' => $this->vrac->id],
            ],
        ]);

        return [$r->lignes[0]->lot, $r->lignes[1]->lot];
    }

    private function conditionner(Lot $a, Lot $b)
    {
        return app(ConditionnementService::class)->executer([
            'article_id' => $this->blanc->id,
            'date' => '2026-12-06',
            'sources' => [
                ['lot_id' => $a->id, 'emplacement_id' => $this->vrac->id, 'quantite_kg' => 500],
                ['lot_id' => $b->id, 'emplacement_id' => $this->vrac->id, 'quantite_kg' => 40],
            ],
            'sorties' => [
                ['format_id' => $this->format('25KG')->id, 'quantite' => 20, 'emplacement_id' => $this->a1->id], // 500 kg
                ['format_id' => $this->format('1KG')->id, 'quantite' => 25, 'emplacement_id' => $this->a1->id],  // 25 kg
                ['format_id' => $this->format('LIBRE')->id, 'quantite' => 1, 'poids_unitaire_kg' => 12, 'emplacement_id' => $this->a1->id],
            ],
        ]);
    }

    private function client(string $nom): Client
    {
        return Client::create(['uuid' => (string) Str::uuid(), 'code' => strtoupper(substr($nom, 0, 3)), 'nom' => $nom, 'telephone' => '0661']);
    }

    /** Commande, BL préparé puis (par défaut) livré : seul un BL livré compte dans le solde du client. */
    private function vendre(Client $client, Lot $lot, int $n, string $format = '25KG', bool $livrer = true, bool $aFacturer = false)
    {
        $cmd = app(CommandeService::class)->creer([
            'client_id' => $client->id, 'mode_livraison' => 'livraison', 'a_facturer' => $aFacturer,
            'lignes' => [['article_id' => $this->blanc->id, 'format_id' => $this->format($format)->id, 'quantite' => $n]],
        ], $this->admin);

        $bl = app(LivraisonService::class)->preparer($cmd, [
            ['commande_ligne_id' => $cmd->lignes[0]->id, 'lot_id' => $lot->id, 'emplacement_id' => $this->a1->id, 'quantite' => $n],
        ], $this->admin);

        return $livrer ? app(LivraisonService::class)->confirmerLivraison($bl, $this->admin) : $bl;
    }

    public function test_reception_cree_lots_fournisseur_et_convertit_litres(): void
    {
        [$a, $b] = $this->receptionner();

        $this->assertSame('F-261201-01', $a->numero);
        $this->assertSame(500.0, $a->stockTotal());
        $this->assertSame(140.0, $b->stockTotal());
    }

    public function test_conditionnement_melange_cree_un_lot_par_format(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);

        $this->assertCount(3, $cond->lots);
        $this->assertSame(['L-261206-01', 'L-261206-02', 'L-261206-03'], $cond->lots->pluck('numero')->all());
        $this->assertEquals(540, $cond->quantite_consommee_kg);
        $this->assertEquals(537, $cond->quantite_conditionnee_kg);
        $this->assertEquals(3, $cond->perte_kg);

        $lot25 = $cond->lots[0];
        $this->assertSame(20.0, $lot25->stockTotal());
        // DLU = la plus proche des sources (SUP-B)
        $this->assertSame('2027-03-31', $lot25->dlu->toDateString());
        $this->assertCount(2, $lot25->origines);
        $this->assertSame(0.0, $a->fresh()->stockTotal());
        $this->assertSame(100.0, $b->fresh()->stockTotal());
    }

    public function test_conditionnement_refuse_si_plus_produit_que_consomme(): void
    {
        [$a] = $this->receptionner();
        $this->expectException(RegleMetier::class);
        app(ConditionnementService::class)->executer([
            'article_id' => $this->blanc->id,
            'sources' => [['lot_id' => $a->id, 'emplacement_id' => $this->vrac->id, 'quantite_kg' => 100]],
            'sorties' => [['format_id' => $this->format('25KG')->id, 'quantite' => 5, 'emplacement_id' => $this->a1->id]],
        ]);
    }

    public function test_rappel_lot_fournisseur_retrouve_tous_les_clients(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        [$lot25, $lot1] = [$cond->lots[0], $cond->lots[1]];

        $ahmed = $this->client('Ahmed');
        $karim = $this->client('Karim');
        $this->vendre($ahmed, $lot25, 5);
        $this->vendre($karim, $lot25, 12);
        $this->vendre($karim, $lot1, 10, '1KG');

        $trace = app(TracabiliteService::class);

        // Problème sur le lot fournisseur SUP-B : qui a reçu ?
        $aval = $trace->aval($b);
        $this->assertSame(2, $aval['nb_clients']);
        $parNom = collect($aval['clients'])->keyBy('nom');
        $this->assertSame(5, $parNom['Ahmed']['quantite_bidons']);
        $this->assertSame(22, $parNom['Karim']['quantite_bidons']);
        $this->assertEquals(310, $parNom['Karim']['quantite_kg']);

        // Bidon chez un client : d'où vient-il ?
        $amont = $trace->amont($lot25);
        $this->assertEqualsCanonicalizing(['SUP-A', 'SUP-B'], collect($amont['origines_fournisseur'])->pluck('numero_lot_fournisseur')->all());
        $this->assertSame('Fournisseur Peinture SARL', $amont['origines_fournisseur'][0]['fournisseur']);
    }

    public function test_lot_bloque_en_cascade_interdit_la_vente(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);

        $bloques = app(LotService::class)->bloquer($b, 'Défaut de séchage', $this->admin);
        $this->assertCount(4, $bloques); // SUP-B + 3 lots internes
        $this->assertTrue($cond->lots[0]->fresh()->estBloque());

        $this->expectException(RegleMetier::class);
        $this->expectExceptionMessage('BLOQUÉ');
        $this->vendre($this->client('Ahmed'), $cond->lots[0]->fresh(), 2);
    }

    public function test_suggestion_fefo_et_stock_insuffisant(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);

        $sugg = app(LivraisonService::class)->suggererLots($this->blanc->id, $this->format('25KG')->id, 30);
        $this->assertSame(20, $sugg->sum('quantite')); // il n'y a que 20 bidons

        $this->expectException(RegleMetier::class);
        $this->vendre($this->client('Ahmed'), $cond->lots[0], 21);
    }

    public function test_commercial_remise_plafond_et_portefeuille(): void
    {
        [$a, $b] = $this->receptionner();
        $this->conditionner($a, $b);

        $com = User::factory()->create(['role' => User::COMMERCIAL]);
        CommercialSetting::create(['user_id' => $com->id, 'remise_max_pct' => 5, 'peut_depasser_plafond' => false]);
        $client = $this->client('Ahmed');
        $client->update(['commercial_id' => $com->id, 'plafond_credit' => 50000]);
        Tarif::create(['client_id' => $client->id, 'article_id' => $this->blanc->id, 'format_id' => $this->format('25KG')->id, 'prix_ttc' => 4300]);

        $svc = app(CommandeService::class);
        $ligne = ['article_id' => $this->blanc->id, 'format_id' => $this->format('25KG')->id, 'quantite' => 10];

        // Prix spécial du client + remise autorisée ; 10 x 4300 x 0.95 = 40850 < plafond
        $cmd = $svc->creer(['client_id' => $client->id, 'lignes' => [$ligne + ['remise_pct' => 5]]], $com);
        $this->assertEquals(40850, $cmd->total_ttc);
        $this->assertSame('validee', $cmd->statut);

        // Une fois la 1re préparée, son BL compte dans l'encours (pas encore dans le solde) :
        // la 2e dépasse alors le plafond -> attente validation admin.
        app(LivraisonService::class)->preparer($cmd, [
            ['commande_ligne_id' => $cmd->lignes[0]->id, 'lot_id' => Lot::where('numero', 'L-261206-01')->value('id'), 'emplacement_id' => $this->a1->id, 'quantite' => 10],
        ], $this->admin);
        $cmd2 = $svc->creer(['client_id' => $client->id, 'lignes' => [$ligne]], $com);
        $this->assertSame('en_attente_validation', $cmd2->statut);

        // Remise trop forte
        try {
            $svc->creer(['client_id' => $client->id, 'lignes' => [$ligne + ['remise_pct' => 10]]], $com);
            $this->fail('Remise de 10% acceptée');
        } catch (RegleMetier $e) {
            $this->assertStringContainsString('Remise', $e->getMessage());
        }

        // Client d'un autre commercial
        $this->expectException(RegleMetier::class);
        $svc->creer(['client_id' => $this->client('Autre')->id, 'lignes' => [$ligne]], $com);
    }

    public function test_commande_hors_ligne_idempotente(): void
    {
        $client = $this->client('Ahmed');
        $uuid = (string) Str::uuid();
        $data = ['uuid' => $uuid, 'client_id' => $client->id, 'saisie_hors_ligne' => true,
            'lignes' => [['article_id' => $this->blanc->id, 'format_id' => $this->format('25KG')->id, 'quantite' => 2]]];
        $c1 = app(CommandeService::class)->creer($data, $this->admin);
        $c2 = app(CommandeService::class)->creer($data, $this->admin);
        $this->assertSame($c1->id, $c2->id);
    }

    public function test_retour_quarantaine_avoir_puis_especes_et_decision(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        $lot25 = $cond->lots[0];
        $client = $this->client('Ahmed');
        $bl = $this->vendre($client, $lot25, 4); // 18000 DA dus
        $compte = app(CompteClientService::class);
        $this->assertEquals(18000, $compte->solde($client));

        // Le client paie 13500 : il doit encore 4500
        \App\Models\Reglement::create(['uuid' => (string) Str::uuid(), 'numero' => 'RG-T-1', 'client_id' => $client->id,
            'date' => '2026-12-06', 'mode' => 'especes', 'montant' => 13500, 'user_id' => $this->admin->id]);

        $svc = app(RetourService::class);
        // Retourne 2 bidons (9000) : à la réception, tout passe en avoir
        $retour = $svc->declarer(['client_id' => $client->id, 'lignes' => [['lot_id' => $lot25->id, 'quantite' => 2]], 'motif' => 'Couleur non conforme'], $this->admin);
        $this->assertEquals(9000, $retour->montant_ttc);

        $retour = $svc->receptionner($retour, $this->quar->id, $this->admin);
        $this->assertSame('avoir', $retour->mode_remboursement);
        $this->assertEquals(-4500, $compte->solde($client));
        $this->assertSame(0, \App\Models\Reglement::where('montant', '<', 0)->count());

        // Remboursement à part : on rend au client ses 4500 de crédit, en espèces
        $this->assertEquals(4500, $svc->remboursable($retour));
        $svc->rembourser($retour, 4500, $this->admin);
        $this->assertSame('mixte', $retour->fresh()->mode_remboursement);
        $this->assertEquals(0, $compte->solde($client));
        $this->assertSame(2.0, app(StockService::class)->quantite($lot25->id, null, $this->quar->id));

        // Impossible de revendre depuis la quarantaine ; on décide : 1 en stock, l'autre... toute la ligne en rebut
        $svc->decider($retour->lignes[0], 'rebut', $this->admin);
        $this->assertSame(0.0, app(StockService::class)->quantite($lot25->id, null, $this->quar->id));
        $this->assertSame('traite', $retour->fresh()->statut);

        // On ne peut pas retourner plus que livré
        $this->expectException(RegleMetier::class);
        $svc->declarer(['client_id' => $client->id, 'lignes' => [['lot_id' => $lot25->id, 'quantite' => 3]]], $this->admin);
    }
}
