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
use App\Services\CommandeService;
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

    private function vendre(Client $client, Lot $lot, int $n, string $format = '25KG')
    {
        $cmd = app(CommandeService::class)->creer([
            'client_id' => $client->id, 'mode_livraison' => 'livraison', 'a_facturer' => false,
            'lignes' => [['article_id' => $this->blanc->id, 'format_id' => $this->format($format)->id, 'quantite' => $n]],
        ], $this->admin);

        return app(LivraisonService::class)->preparer($cmd, [
            ['commande_ligne_id' => $cmd->lignes[0]->id, 'lot_id' => $lot->id, 'emplacement_id' => $this->a1->id, 'quantite' => $n],
        ], $this->admin);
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
        $bl = $this->vendre($client, $cond->lots->firstWhere('format_id', $this->format('25KG')->id), 1);
        Sanctum::actingAs($com);
        $res = $this->postJson('/api/sync/push', $op('livraison', ['bon_livraison_id' => $bl->id]))->assertOk();
        $this->assertFalse($res->json('resultats.0.ok'));
        $this->assertSame('prepare', $bl->fresh()->statut);
    }
}
