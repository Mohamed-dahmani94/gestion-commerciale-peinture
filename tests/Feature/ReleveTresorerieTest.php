<?php

namespace Tests\Feature;

use App\Models\BonLivraison;
use App\Models\Client;
use App\Models\CommercialSetting;
use App\Models\CompteTresorerie;
use App\Models\Depot;
use App\Models\Fournisseur;
use App\Models\Reception;
use App\Models\Reglement;
use App\Models\User;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Réunion du 15/12/2026, étape 2 : relevés (17), soldes par période (18), reçu (16), journal (15) et rapport (20). */
class ReleveTresorerieTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferentielSeeder::class);
        $this->admin = User::factory()->create(['role' => User::ADMIN, 'username' => 'adm']);
        $this->client = Client::create(['uuid' => (string) Str::uuid(), 'code' => 'C1', 'nom' => 'Client 1']);
        Sanctum::actingAs($this->admin);
    }

    private function bl(string $date, float $montant): BonLivraison
    {
        static $n = 0;
        $n++;

        return BonLivraison::create(['numero' => "BL-T-{$n}", 'client_id' => $this->client->id, 'date' => $date, 'statut' => 'livre',
            'total_ttc' => $montant, 'user_id' => $this->admin->id]);
    }

    private function regler(string $date, float $montant, string $mode = 'especes', array $plus = []): int
    {
        return $this->postJson('/api/reglements', ['client_id' => $this->client->id, 'mode' => $mode, 'montant' => $montant, 'date' => $date] + $plus)
            ->assertCreated()->json('id');
    }

    public function test_releve_client_par_periode_et_par_nature(): void
    {
        $this->bl('2026-10-05', 10000);
        $this->regler('2026-10-20', 4000);
        $this->bl('2026-11-10', 6000);
        $this->regler('2026-11-25', 5000, 'cheque', ['cheque_numero' => 'CH1']);
        $this->bl('2026-12-02', 1000);

        $r = $this->getJson("/api/clients/{$this->client->id}/releve?du=2026-11-01&au=2026-11-30")->assertOk();
        $r->assertJsonPath('ouverture', 6000) // 10 000 livrés − 4 000 payés avant le 1er novembre
            ->assertJsonPath('cloture', 7000)
            ->assertJsonPath('totaux.debit', 6000)
            ->assertJsonPath('totaux.credit', 5000)
            ->assertJsonCount(2, 'lignes')
            ->assertJsonPath('lignes.0.solde', 12000)
            ->assertJsonPath('tiers.code', 'C1');
        $this->assertStringContainsString('CH1', $r->json('lignes.1.libelle'));

        // Argent seulement : les livraisons disparaissent, le solde reste le vrai solde
        $this->getJson("/api/clients/{$this->client->id}/releve?du=2026-11-01&au=2026-11-30&nature=argent")
            ->assertJsonCount(1, 'lignes')->assertJsonPath('lignes.0.solde', 7000)->assertJsonPath('cloture', 7000);

        // Sans période : tout l'historique
        $this->getJson("/api/clients/{$this->client->id}/releve")->assertJsonPath('ouverture', 0)->assertJsonPath('cloture', 8000)->assertJsonCount(5, 'lignes');
    }

    public function test_releve_interdit_au_commercial_sans_droit_credit(): void
    {
        $com = User::factory()->create(['role' => User::COMMERCIAL, 'username' => 'com']);
        CommercialSetting::create(['user_id' => $com->id, 'voit_tous_clients' => true, 'voit_credit' => false]);
        Sanctum::actingAs($com);
        $this->getJson("/api/clients/{$this->client->id}/releve")->assertForbidden();

        $com->commercialSetting->update(['voit_credit' => true]);
        $this->getJson("/api/clients/{$this->client->id}/releve")->assertOk();
    }

    public function test_releve_fournisseur_et_soldes_par_periode(): void
    {
        $f = Fournisseur::create(['code' => 'F1', 'raison_sociale' => 'Chimie SA']);
        $depot = Depot::first();
        Reception::create(['numero' => 'RC-1', 'fournisseur_id' => $f->id, 'depot_id' => $depot->id, 'date' => '2026-10-01', 'user_id' => $this->admin->id, 'montant_ttc' => 50000]);
        Reception::create(['numero' => 'RC-2', 'fournisseur_id' => $f->id, 'depot_id' => $depot->id, 'date' => '2026-11-15', 'user_id' => $this->admin->id, 'montant_ttc' => 20000]);
        $banque = CompteTresorerie::where('code', 'BANQUE')->first();
        $this->postJson('/api/tresorerie/operations', ['type' => 'paiement_fournisseur', 'compte_id' => $banque->id, 'montant' => 30000,
            'fournisseur_id' => $f->id, 'date' => '2026-11-20', 'mode' => 'virement'])->assertCreated();

        $this->getJson("/api/fournisseurs/{$f->id}/releve?du=2026-11-01&au=2026-11-30")->assertOk()
            ->assertJsonPath('ouverture', 50000)->assertJsonPath('cloture', 40000)
            ->assertJsonPath('totaux.debit', 20000)->assertJsonPath('totaux.credit', 30000);

        $this->bl('2026-10-05', 10000);
        $this->regler('2026-11-20', 3000);
        $s = $this->getJson('/api/soldes?du=2026-11-01&au=2026-11-30')->assertOk();
        $cli = collect($s->json('clients'))->firstWhere('id', $this->client->id);
        $this->assertEquals(['ouverture' => 10000, 'plus' => 0, 'moins' => 3000, 'cloture' => 7000], $cli['periode']);
        $this->assertEquals(7000, $cli['solde']);
        $fou = collect($s->json('fournisseurs'))->firstWhere('id', $f->id);
        $this->assertEquals(40000, $fou['solde']);
        $s->assertJsonPath('totaux.achats_periode', 20000)->assertJsonPath('totaux.paye_periode', 30000);

        // Sans période : rien ne change par rapport à avant
        $this->getJson('/api/soldes')->assertJsonPath('periode.du', null);
    }

    public function test_recu_de_reglement_et_visibilite(): void
    {
        $this->bl('2026-12-01', 9000);
        $id = $this->regler('2026-12-10', 4000, 'cheque', ['cheque_numero' => '778', 'cheque_banque' => 'BNA']);

        $this->getJson("/api/reglements/{$id}")->assertOk()
            ->assertJsonPath('cheque_banque', 'BNA')
            ->assertJsonPath('solde_apres', 5000)
            ->assertJsonPath('client.code', 'C1')
            ->assertJsonPath('mouvement.compte.nom', CompteTresorerie::where('code', 'CHEQUES')->value('nom'));

        // Un livreur ne voit que ses propres encaissements, et jamais le solde du client
        $livreur = User::factory()->create(['role' => User::LIVREUR, 'username' => 'liv']);
        Sanctum::actingAs($livreur);
        $this->getJson("/api/reglements/{$id}")->assertForbidden();
        $sien = $this->regler('2026-12-11', 500);
        $this->getJson("/api/reglements/{$sien}")->assertOk()->assertJsonPath('solde_apres', null);

        // Un ouvrier n'a pas accès aux reçus
        Sanctum::actingAs(User::factory()->create(['role' => User::OUVRIER, 'username' => 'ouv']));
        $this->getJson("/api/reglements/{$id}")->assertForbidden();
    }

    public function test_journal_filtre_totaux_et_rapport(): void
    {
        $com = User::factory()->create(['role' => User::COMMERCIAL, 'username' => 'com']);
        CommercialSetting::create(['user_id' => $com->id, 'voit_tous_clients' => true]);
        $this->regler('2026-12-01', 1000);
        $this->regler('2026-12-02', 2500, 'cheque', ['cheque_numero' => '1']);
        Sanctum::actingAs($com);
        $this->regler('2026-12-03', 700);
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/tresorerie/mouvements?du=2026-12-01&au=2026-12-31')->assertOk()
            ->assertJsonPath('totaux.entrees', 4200)->assertJsonPath('totaux.nombre', 3);
        $this->getJson('/api/tresorerie/mouvements?mode=especes')->assertJsonPath('totaux.entrees', 1700);
        $this->getJson("/api/tresorerie/mouvements?user_id={$com->id}")->assertJsonPath('totaux.entrees', 700)->assertJsonCount(1, 'data');
        $tout = $this->getJson('/api/tresorerie/mouvements?tout=1')->assertOk();
        $this->assertCount(3, $tout->json('data'));
        $this->assertArrayNotHasKey('last_page', $tout->json());

        $r = $this->getJson('/api/tresorerie/rapport?du=2026-12-01&au=2026-12-31')->assertOk()
            ->assertJsonPath('resume.entrees', 4200)->assertJsonPath('resume.net', 4200)
            ->assertJsonCount(12, 'mois')
            ->assertJsonPath('top_encaissements.0.client', 'Client 1');
        $this->assertEquals(1700, collect($r->json('par_mode'))->firstWhere('mode', 'especes')['total']);
        $this->assertEquals(4200, collect($r->json('caisse'))->sum('entrees'));

        // Rapport et journal : administrateur seulement
        Sanctum::actingAs($com);
        $this->getJson('/api/tresorerie/rapport')->assertForbidden();
    }

    public function test_reception_affiche_son_bon(): void
    {
        $f = Fournisseur::create(['code' => 'F1', 'raison_sociale' => 'Chimie SA']);
        $r = Reception::create(['numero' => 'RC-9', 'fournisseur_id' => $f->id, 'depot_id' => Depot::first()->id, 'date' => '2026-12-01',
            'user_id' => $this->admin->id, 'montant_ttc' => 1234]);
        $this->getJson("/api/receptions/{$r->id}")->assertOk()->assertJsonPath('numero', 'RC-9')->assertJsonStructure(['societe', 'fournisseur', 'lignes']);
        $this->getJson('/api/receptions')->assertOk()->assertJsonPath('data.0.numero', 'RC-9');
        $this->assertEquals(1234, $this->getJson('/api/receptions')->json('data.0.montant_ttc'));
    }
}
