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
use App\Models\Reglement;
use App\Models\Tarif;
use App\Models\User;
use App\Models\BonLivraison;
use App\Models\CompteTresorerie;
use App\Services\CommandeService;
use App\Services\CompteClientService;
use App\Services\ConditionnementService;
use App\Services\LivraisonService;
use App\Services\ReceptionService;
use App\Services\RetourService;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Corrections de décembre 2026 : prix des retours, lots périmés, plafond de crédit,
 * droits sur l'annulation de commande, le détail d'un retour et la synchronisation.
 * Puis la procédure : solde aux BL livrés, commandes soldées, remboursement des retours
 * à part, remise en stock d'un lot périmé, paiement fournisseur par réception, factures.
 */
class CorrectifsTest extends TestCase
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

    private function commercial(array $droits = []): User
    {
        $com = User::factory()->create(['role' => User::COMMERCIAL, 'username' => 'com'.Str::random(4)]);
        CommercialSetting::create(['user_id' => $com->id] + $droits + ['remise_max_pct' => 0]);

        return $com;
    }

    public function test_retour_refuse_une_ligne_de_bl_d_un_autre_client(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        $lot25 = $cond->lots->firstWhere('format_id', $this->format('25KG')->id);
        $lot1 = $cond->lots->firstWhere('format_id', $this->format('1KG')->id);

        $ahmed = $this->client('Ahmed');
        $karim = $this->client('Karim');
        $this->vendre($ahmed, $lot1, 2, '1KG');     // 220 DA le pot
        $blKarim = $this->vendre($karim, $lot25, 1); // 4500 DA le bidon

        try {
            app(RetourService::class)->declarer(['client_id' => $ahmed->id, 'lignes' => [
                ['lot_id' => $lot1->id, 'quantite' => 1, 'bl_ligne_id' => $blKarim->lignes[0]->id],
            ]], $this->admin);
            $this->fail('Retour accepté avec la ligne de BL d\'un autre client');
        } catch (RegleMetier $e) {
            $this->assertStringContainsString('ne correspond pas', $e->getMessage());
        }

        // Sans ligne citée : le prix vient de la livraison à ce client
        $retour = app(RetourService::class)->declarer(['client_id' => $ahmed->id, 'lignes' => [['lot_id' => $lot1->id, 'quantite' => 1]]], $this->admin);
        $this->assertEquals(220, $retour->montant_ttc);
    }

    public function test_lot_perime_ni_propose_ni_livrable(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        $lot25 = $cond->lots->firstWhere('format_id', $this->format('25KG')->id);
        $lot25->update(['dlu' => now()->subDay()->toDateString()]);

        $sugg = app(LivraisonService::class)->suggererLots($this->blanc->id, $this->format('25KG')->id, 1);
        $this->assertCount(0, $sugg);

        $this->expectException(RegleMetier::class);
        $this->expectExceptionMessage('périmé');
        $this->vendre($this->client('Ahmed'), $lot25->fresh(), 1);
    }

    public function test_plafond_compte_les_commandes_validees_non_livrees(): void
    {
        $com = $this->commercial();
        $client = $this->client('Ahmed');
        $client->update(['commercial_id' => $com->id, 'plafond_credit' => 60000]);
        $ligne = ['article_id' => $this->blanc->id, 'format_id' => $this->format('25KG')->id, 'quantite' => 10]; // 45000 DA

        $svc = app(CommandeService::class);
        $this->assertSame('validee', $svc->creer(['client_id' => $client->id, 'lignes' => [$ligne]], $com)->statut);
        // 45000 encore à livrer + 45000 = 90000 > 60000
        $this->assertSame('en_attente_validation', $svc->creer(['client_id' => $client->id, 'lignes' => [$ligne]], $com)->statut);
    }

    public function test_commercial_n_annule_pas_la_commande_d_un_autre_portefeuille(): void
    {
        $com = $this->commercial();
        $autre = $this->client('Autre'); // client sans commercial
        $cmd = app(CommandeService::class)->creer(['client_id' => $autre->id, 'lignes' => [
            ['article_id' => $this->blanc->id, 'format_id' => $this->format('25KG')->id, 'quantite' => 1],
        ]], $this->admin);

        Sanctum::actingAs($com);
        $this->postJson("/api/commandes/{$cmd->id}/annuler")->assertForbidden();
        $this->assertSame('validee', $cmd->fresh()->statut);

        $sien = $this->client('Sien');
        $sien->update(['commercial_id' => $com->id]);
        $cmd2 = app(CommandeService::class)->creer(['client_id' => $sien->id, 'lignes' => [
            ['article_id' => $this->blanc->id, 'format_id' => $this->format('25KG')->id, 'quantite' => 1],
        ]], $com);
        $this->postJson("/api/commandes/{$cmd2->id}/annuler")->assertOk()->assertJsonPath('statut', 'annulee');
    }

    public function test_livreur_ne_voit_pas_le_retour_d_un_autre(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        $lot25 = $cond->lots->firstWhere('format_id', $this->format('25KG')->id);
        $ahmed = $this->client('Ahmed');
        $this->vendre($ahmed, $lot25, 2);
        $retour = app(RetourService::class)->declarer(['client_id' => $ahmed->id, 'lignes' => [['lot_id' => $lot25->id, 'quantite' => 1]]], $this->admin);

        $livreur = User::factory()->create(['role' => User::LIVREUR]);
        Sanctum::actingAs($livreur);
        $this->getJson("/api/retours/{$retour->id}")->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => User::OUVRIER]));
        $this->getJson("/api/retours/{$retour->id}")->assertOk();
    }

    public function test_synchro_respecte_les_roles(): void
    {
        $client = $this->client('Ahmed');
        $op = fn (string $type, array $data) => ['operations' => [['type' => $type, 'uuid' => (string) Str::uuid(), 'data' => $data]]];

        Sanctum::actingAs(User::factory()->create(['role' => User::OUVRIER]));
        $res = $this->postJson('/api/sync/push', $op('reglement', ['client_id' => $client->id, 'mode' => 'especes', 'montant' => 1000]))->assertOk();
        $this->assertFalse($res->json('resultats.0.ok'));
        $this->assertSame(0, Reglement::count());

        Sanctum::actingAs(User::factory()->create(['role' => User::LIVREUR]));
        $res = $this->postJson('/api/sync/push', $op('reglement', ['client_id' => $client->id, 'mode' => 'especes', 'montant' => 1000]))->assertOk();
        $this->assertTrue($res->json('resultats.0.ok'));

        // Un commercial ne confirme pas une livraison
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        $com = $this->commercial();
        $client->update(['commercial_id' => $com->id]);
        $bl = $this->vendre($client, $cond->lots->firstWhere('format_id', $this->format('25KG')->id), 1, '25KG', false);
        Sanctum::actingAs($com);
        $res = $this->postJson('/api/sync/push', $op('livraison', ['bon_livraison_id' => $bl->id]))->assertOk();
        $this->assertFalse($res->json('resultats.0.ok'));
        $this->assertSame('prepare', $bl->fresh()->statut);
    }

    public function test_solde_ne_compte_que_les_bl_livres_et_encours_les_bl_prepares(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        $lot25 = $cond->lots->firstWhere('format_id', $this->format('25KG')->id);
        $client = $this->client('Ahmed');
        $compte = app(CompteClientService::class);

        $bl = $this->vendre($client, $lot25, 2, '25KG', false); // 9000 DA, préparé seulement
        $this->assertEquals(0, $compte->solde($client));
        $this->assertEquals(9000, $compte->encours($client));

        app(LivraisonService::class)->confirmerLivraison($bl, $this->admin);
        $this->assertEquals(9000, $compte->solde($client));
        $this->assertEquals(0, $compte->encours($client));
        $this->assertSame('livree', $bl->commande->fresh()->statut);

        // Un retour ne se déclare que sur un BL livré
        $bl2 = $this->vendre($this->client('Karim'), $lot25, 1, '25KG', false);
        $this->expectException(RegleMetier::class);
        app(RetourService::class)->declarer(['client_id' => $bl2->client_id, 'lignes' => [['lot_id' => $lot25->id, 'quantite' => 1]]], $this->admin);
    }

    public function test_solder_une_commande_servie_en_partie(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        $lot25 = $cond->lots->firstWhere('format_id', $this->format('25KG')->id);
        $com = $this->commercial();
        $client = $this->client('Ahmed');
        $client->update(['commercial_id' => $com->id]);
        $compte = app(CompteClientService::class);

        $cmd = app(CommandeService::class)->creer(['client_id' => $client->id, 'lignes' => [
            ['article_id' => $this->blanc->id, 'format_id' => $this->format('25KG')->id, 'quantite' => 10],
        ]], $com);

        // Sans BL, on annule : solder est refusé
        Sanctum::actingAs($com);
        $this->postJson("/api/commandes/{$cmd->id}/solder")->assertStatus(422);

        // 4 bidons sur 10 servis et livrés : il reste 6 x 4500 dans l'encours
        $bl = app(LivraisonService::class)->preparer($cmd, [
            ['commande_ligne_id' => $cmd->lignes[0]->id, 'lot_id' => $lot25->id, 'emplacement_id' => $this->a1->id, 'quantite' => 4],
        ], $this->admin);
        app(LivraisonService::class)->confirmerLivraison($bl, $this->admin);
        $this->assertSame('validee', $cmd->fresh()->statut);
        $this->assertEquals(27000, $compte->encours($client));

        // Un autre commercial ne solde pas cette commande
        Sanctum::actingAs($this->commercial(['voit_tous_clients' => true]));
        $this->postJson("/api/commandes/{$cmd->id}/solder")->assertForbidden();

        Sanctum::actingAs($com);
        $this->postJson("/api/commandes/{$cmd->id}/solder", ['motif' => 'Client ne veut plus le reste'])->assertOk()->assertJsonPath('statut', 'soldee');
        $this->assertEquals(0, $compte->encours($client));
        $this->assertEquals(18000, $compte->solde($client));

        $this->expectException(RegleMetier::class);
        app(LivraisonService::class)->preparer($cmd->fresh(), [
            ['commande_ligne_id' => $cmd->lignes[0]->id, 'lot_id' => $lot25->id, 'emplacement_id' => $this->a1->id, 'quantite' => 1],
        ], $this->admin);
    }

    public function test_annuler_un_bl_ne_rouvre_pas_une_commande_soldee(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        $lot25 = $cond->lots->firstWhere('format_id', $this->format('25KG')->id);
        $cmd = app(CommandeService::class)->creer(['client_id' => $this->client('Ahmed')->id, 'lignes' => [
            ['article_id' => $this->blanc->id, 'format_id' => $this->format('25KG')->id, 'quantite' => 5],
        ]], $this->admin);
        $livraison = app(LivraisonService::class);
        $bl = $livraison->preparer($cmd, [
            ['commande_ligne_id' => $cmd->lignes[0]->id, 'lot_id' => $lot25->id, 'emplacement_id' => $this->a1->id, 'quantite' => 2],
        ], $this->admin);
        app(CommandeService::class)->solder($cmd, $this->admin);

        $livraison->annuler($bl, $this->admin);
        $this->assertSame('soldee', $cmd->fresh()->statut);
    }

    public function test_remboursement_d_un_retour_en_etape_a_part(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        $lot25 = $cond->lots->firstWhere('format_id', $this->format('25KG')->id);
        $com = $this->commercial();
        $client = $this->client('Ahmed');
        $client->update(['commercial_id' => $com->id]);
        $compte = app(CompteClientService::class);
        $svc = app(RetourService::class);

        $this->vendre($client, $lot25, 4); // 18000 DA
        Reglement::create(['uuid' => (string) Str::uuid(), 'numero' => 'RG-T-1', 'client_id' => $client->id,
            'date' => now()->toDateString(), 'mode' => 'especes', 'montant' => 18000, 'user_id' => $this->admin->id]);
        $caisse = CompteTresorerie::where('code', 'CAISSE')->first();
        $this->assertEquals(18000, $caisse->solde());

        $retour = $svc->declarer(['client_id' => $client->id, 'lignes' => [['lot_id' => $lot25->id, 'quantite' => 2]]], $com);
        Sanctum::actingAs($com);
        $this->postJson("/api/retours/{$retour->id}/rembourser", ['montant' => 1000])->assertStatus(422); // pas encore reçu

        $retour = $svc->receptionner($retour, $this->quar->id, $this->admin);
        $this->assertSame('avoir', $retour->mode_remboursement);
        $this->assertEquals(-9000, $compte->solde($client));
        $this->assertEquals(18000, $caisse->solde()); // aucune sortie d'argent à la réception

        // Le commercial voit ce qu'il peut rendre, mais sa caisse est vide
        CompteTresorerie::create(['code' => 'CAISSE-COM', 'nom' => 'Caisse commercial', 'type' => 'caisse', 'user_id' => $com->id]);
        $this->assertEquals(9000, $this->getJson("/api/retours/{$retour->id}")->assertOk()->json('remboursable'));
        $this->postJson("/api/retours/{$retour->id}/rembourser", ['montant' => 5000])->assertStatus(422);

        // Un livreur qui n'a pas saisi le retour ne rembourse pas
        Sanctum::actingAs(User::factory()->create(['role' => User::LIVREUR]));
        $this->postJson("/api/retours/{$retour->id}/rembourser", ['montant' => 5000])->assertForbidden();

        // L'admin rend 5000 depuis la caisse principale, puis le reste
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/retours/{$retour->id}/rembourser", ['montant' => 9500])->assertStatus(422);
        $this->postJson("/api/retours/{$retour->id}/rembourser", ['montant' => 5000])->assertCreated()->assertJsonPath('montant', '-5000.00');
        $this->assertSame('mixte', $retour->fresh()->mode_remboursement);
        $this->assertEquals(-4000, $compte->solde($client));
        $this->assertEquals(13000, $caisse->solde());

        $this->postJson("/api/retours/{$retour->id}/rembourser", ['montant' => 4000])->assertCreated();
        $this->assertSame('especes', $retour->fresh()->mode_remboursement);
        $this->assertEquals(0, $compte->solde($client));
        $this->postJson("/api/retours/{$retour->id}/rembourser", ['montant' => 1])->assertStatus(422);
    }

    public function test_remise_en_stock_refusee_pour_un_lot_perime(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        $lot25 = $cond->lots->firstWhere('format_id', $this->format('25KG')->id);
        $client = $this->client('Ahmed');
        $this->vendre($client, $lot25, 3);
        $svc = app(RetourService::class);
        $retour = $svc->declarer(['client_id' => $client->id, 'lignes' => [['lot_id' => $lot25->id, 'quantite' => 1]]], $this->admin);
        $retour = $svc->receptionner($retour, $this->quar->id, $this->admin);
        $ligne = $retour->lignes[0];

        // Option : la remise en stock est réservée à l'administrateur
        config(['gestion.retour_remise_stock_admin' => true]);
        $ouvrier = User::factory()->create(['role' => User::OUVRIER]);
        try {
            $svc->decider($ligne, 'remis_en_stock', $ouvrier, $this->a1->id);
            $this->fail('Remise en stock acceptée pour un ouvrier');
        } catch (RegleMetier $e) {
            $this->assertStringContainsString('administrateur', $e->getMessage());
        }
        config(['gestion.retour_remise_stock_admin' => false]);

        $lot25->update(['dlu' => now()->subDay()->toDateString()]);
        try {
            $svc->decider($ligne, 'remis_en_stock', $this->admin, $this->a1->id);
            $this->fail('Lot périmé remis en stock');
        } catch (RegleMetier $e) {
            $this->assertStringContainsString('périmé', $e->getMessage());
        }
        $this->assertSame('rebut', $svc->decider($ligne, 'rebut', $this->admin)->decision);
    }

    public function test_paiement_fournisseur_rattache_a_une_reception(): void
    {
        $r = app(ReceptionService::class)->creer([
            'fournisseur_id' => $this->fournisseur->id, 'depot_id' => $this->vrac->depot_id, 'date' => '2026-12-01',
            'lignes' => [['type' => 'vrac', 'article_id' => $this->blanc->id, 'numero_lot_fournisseur' => 'SUP-C', 'quantite' => 200, 'unite' => 'kg', 'prix_unitaire' => 150, 'emplacement_id' => $this->vrac->id]],
        ]);
        $this->assertEquals(30000, $r->fresh()->montant_ttc);
        $autre = Fournisseur::create(['code' => 'F02', 'raison_sociale' => 'Autre SARL']);
        $banque = CompteTresorerie::where('code', 'BANQUE')->first();
        $payer = fn (int $fournisseur, float $montant) => $this->postJson('/api/tresorerie/operations', [
            'type' => 'paiement_fournisseur', 'compte_id' => $banque->id, 'fournisseur_id' => $fournisseur, 'reception_id' => $r->id, 'montant' => $montant,
        ]);

        Sanctum::actingAs($this->admin);
        $payer($autre->id, 1000)->assertStatus(422);
        $payer($this->fournisseur->id, 20000)->assertCreated()->assertJsonPath('reception_id', $r->id);
        $payer($this->fournisseur->id, 15000)->assertStatus(422); // il ne reste que 10000

        $d = $this->getJson("/api/fournisseurs/{$this->fournisseur->id}")->assertOk();
        $rec = collect($d->json('receptions'))->firstWhere('id', $r->id);
        $this->assertEquals(20000, $rec['paye']);
        $this->assertEquals(10000, $rec['reste']);
        $this->assertSame($r->numero, $d->json('paiements.0.reception.numero'));
    }

    public function test_facture_regroupe_les_bl_livres_a_facturer(): void
    {
        [$a, $b] = $this->receptionner();
        $cond = $this->conditionner($a, $b);
        $lot25 = $cond->lots->firstWhere('format_id', $this->format('25KG')->id);
        $client = $this->client('Ahmed');

        $bl1 = $this->vendre($client, $lot25, 2, '25KG', true, true);   // 9000, livré, à facturer
        $bl2 = $this->vendre($client, $lot25, 1, '25KG', false, true);  // préparé seulement
        $bl3 = $this->vendre($client, $lot25, 1, '25KG', true, false);  // livré, sans facture

        Sanctum::actingAs($this->admin);
        $this->assertSame([$bl1->id], array_column($this->getJson("/api/factures/a-facturer?client_id={$client->id}")->assertOk()->json(), 'id'));
        $this->postJson('/api/factures', ['client_id' => $client->id, 'bon_livraison_ids' => [$bl2->id]])->assertStatus(422);
        $this->postJson('/api/factures', ['client_id' => $client->id, 'bon_livraison_ids' => [$bl3->id]])->assertStatus(422);

        $f = $this->postJson('/api/factures', ['client_id' => $client->id, 'bon_livraison_ids' => [$bl1->id], 'date' => '2026-12-10'])->assertCreated()->json();
        $this->assertSame('FA-2026-00001', $f['numero']);
        $this->assertEquals(9000, $f['total_ttc']);
        $this->assertEquals(7563.03, $f['total_ht']);
        $this->assertEquals(1436.97, $f['total_tva']);
        $this->assertSame($f['id'], BonLivraison::find($bl1->id)->facture_id);

        // Déjà facturé
        $this->postJson('/api/factures', ['client_id' => $client->id, 'bon_livraison_ids' => [$bl1->id]])->assertStatus(422);
        $this->assertSame([], $this->getJson("/api/factures/a-facturer?client_id={$client->id}")->json());

        $doc = $this->getJson("/api/factures/{$f['id']}")->assertOk();
        $this->assertEquals(7563.03, $doc->json('bons_livraison.0.lignes.0.montant_ht'));
        $this->assertSame($f['numero'], $this->getJson("/api/bons-livraison/{$bl1->id}")->json('facture.numero'));

        Sanctum::actingAs($this->commercial());
        $this->getJson('/api/factures')->assertForbidden();
    }
}
