<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\CategorieTresorerie;
use App\Models\Client;
use App\Models\CompteTresorerie;
use App\Models\Couleur;
use App\Models\Emplacement;
use App\Models\Fournisseur;
use App\Models\MouvementTresorerie;
use App\Models\Produit;
use App\Models\User;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TresorerieTest extends TestCase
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
    }

    private function compte(string $code): CompteTresorerie
    {
        return CompteTresorerie::where('code', $code)->firstOrFail();
    }

    public function test_reglements_alimentent_les_comptes(): void
    {
        $livreur = User::factory()->create(['role' => User::LIVREUR, 'username' => 'liv']);
        $caisseLivreur = CompteTresorerie::create(['code' => 'CAISSE-LIV', 'nom' => 'Caisse Yacine', 'type' => 'caisse', 'user_id' => $livreur->id]);

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/reglements', ['client_id' => $this->client->id, 'mode' => 'especes', 'montant' => 1000])->assertCreated();
        $this->postJson('/api/reglements', ['client_id' => $this->client->id, 'mode' => 'cheque', 'montant' => 2500, 'cheque_numero' => '123'])->assertCreated();
        $this->postJson('/api/reglements', ['client_id' => $this->client->id, 'mode' => 'virement', 'montant' => 400])->assertCreated();
        Sanctum::actingAs($livreur);
        $this->postJson('/api/reglements', ['client_id' => $this->client->id, 'mode' => 'especes', 'montant' => 300])->assertCreated();

        $this->assertEquals(1000, $this->compte('CAISSE')->solde());
        $this->assertEquals(2500, $this->compte('CHEQUES')->solde());
        $this->assertEquals(400, $this->compte('BANQUE')->solde());
        $this->assertEquals(300, $caisseLivreur->solde());
        $this->assertSame('123', MouvementTresorerie::where('mode', 'cheque')->value('reference'));

        // « Ma caisse » du livreur
        $this->getJson('/api/ma-caisse')->assertOk()->assertJsonPath('solde', 300);
        // La trésorerie générale lui est fermée
        $this->getJson('/api/tresorerie')->assertForbidden();

        // Le règlement ne s'annule pas depuis la trésorerie
        Sanctum::actingAs($this->admin);
        $m = MouvementTresorerie::where('type', 'encaissement')->first();
        $this->postJson("/api/tresorerie/mouvements/{$m->id}/annuler")->assertStatus(422);
    }

    public function test_depenses_virements_et_annulation(): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/reglements', ['client_id' => $this->client->id, 'mode' => 'especes', 'montant' => 50000])->assertCreated();
        $caisse = $this->compte('CAISSE');
        $banque = $this->compte('BANQUE');
        $loyer = CategorieTresorerie::where('nom', 'Loyer')->first();
        $recette = CategorieTresorerie::where('sens', 'entree')->first();

        $this->postJson('/api/tresorerie/operations', ['type' => 'depense', 'compte_id' => $caisse->id, 'montant' => 20000, 'categorie_id' => $loyer->id])->assertCreated();
        $this->assertEquals(30000, $caisse->solde());

        // Pas de caisse négative ; catégorie cohérente ; montant positif
        $this->postJson('/api/tresorerie/operations', ['type' => 'depense', 'compte_id' => $caisse->id, 'montant' => 40000, 'categorie_id' => $loyer->id])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Solde insuffisant sur « Caisse principale » : 30 000,00 DA disponibles.']);
        $this->postJson('/api/tresorerie/operations', ['type' => 'depense', 'compte_id' => $caisse->id, 'montant' => 100, 'categorie_id' => $recette->id])->assertStatus(422);
        $this->postJson('/api/tresorerie/operations', ['type' => 'depense', 'compte_id' => $caisse->id, 'montant' => -5, 'categorie_id' => $loyer->id])->assertStatus(422);
        // La banque peut être à découvert
        $this->postJson('/api/tresorerie/operations', ['type' => 'depense', 'compte_id' => $banque->id, 'montant' => 1000, 'categorie_id' => $loyer->id])->assertCreated();
        $this->assertEquals(-1000, $banque->solde());

        // Versement caisse -> banque, puis annulation des deux jambes
        $v = $this->postJson('/api/tresorerie/virements', ['de' => $caisse->id, 'vers' => $banque->id, 'montant' => 25000])->assertCreated()->json();
        $this->assertEquals(5000, $caisse->solde());
        $this->assertEquals(24000, $banque->solde());
        $this->postJson("/api/tresorerie/mouvements/{$v[0]['id']}/annuler")->assertOk();
        $this->assertEquals(30000, $caisse->solde());
        $this->assertEquals(-1000, $banque->solde());

        $r = $this->getJson('/api/tresorerie')->assertOk();
        $this->assertEquals(29000, $r->json('total'));
        $this->assertEquals(21000, $r->json('sorties'));
        $this->assertEquals(-21000, $r->json("par_categorie.{$loyer->id}"));
        // Les deux jambes annulées restent visibles dans l'historique
        $this->assertSame([true, true], array_column($this->getJson('/api/tresorerie/mouvements?type=virement')->json('data'), 'annule'));
    }

    public function test_compte_fournisseur_et_soldes(): void
    {
        Sanctum::actingAs($this->admin);
        $f = $this->postJson('/api/fournisseurs', ['raison_sociale' => 'Résines SARL', 'telephone' => '0550'])->assertCreated()->json();
        $this->assertSame('F001', $f['code']);

        $article = Article::create(['produit_id' => Produit::create(['code' => 'V', 'nom_fr' => 'Vinylique'])->id, 'couleur_id' => Couleur::create(['code' => 'B', 'nom_fr' => 'Blanc'])->id, 'reference' => 'V-B']);
        $vrac = Emplacement::where('code', 'VRAC')->first();
        $rec = $this->postJson('/api/receptions', [
            'fournisseur_id' => $f['id'], 'depot_id' => $vrac->depot_id, 'date' => '2026-12-01',
            'lignes' => [['type' => 'vrac', 'article_id' => $article->id, 'numero_lot_fournisseur' => 'X1', 'quantite' => 200, 'unite' => 'kg', 'prix_unitaire' => 150, 'emplacement_id' => $vrac->id]],
        ])->assertCreated()->json();
        $this->assertEquals(30000, \App\Models\Reception::find($rec['id'])->montant_ttc);

        // Correction du montant (facture avec transport)
        $this->putJson("/api/receptions/{$rec['id']}/montant", ['montant_ttc' => 31500])->assertOk();

        $banque = $this->compte('BANQUE');
        $this->postJson('/api/tresorerie/operations', ['type' => 'paiement_fournisseur', 'compte_id' => $banque->id, 'montant' => 20000, 'reference' => 'VIR-1'])->assertStatus(422);
        $this->postJson('/api/tresorerie/operations', ['type' => 'paiement_fournisseur', 'compte_id' => $banque->id, 'fournisseur_id' => $f['id'], 'date' => '2026-12-03', 'montant' => 20000, 'reference' => 'VIR-1'])->assertCreated();

        $d = $this->getJson("/api/fournisseurs/{$f['id']}")->assertOk();
        $this->assertEquals(['achats' => 31500, 'paiements' => 20000, 'solde' => 11500], $d->json('compte'));
        $this->assertSame([31500, 11500], array_column($d->json('releve'), 'solde'));
        $this->assertEquals(11500, $this->getJson('/api/fournisseurs')->json('0.compte.solde'));

        // Soldes clients et fournisseurs
        Client::create(['uuid' => (string) Str::uuid(), 'code' => 'C2', 'nom' => 'Avance']);
        $this->postJson('/api/reglements', ['client_id' => Client::where('code', 'C2')->value('id'), 'mode' => 'especes', 'montant' => 700])->assertCreated();
        $s = $this->getJson('/api/soldes')->assertOk();
        $this->assertEquals(11500, $s->json('totaux.a_payer'));
        $this->assertEquals(700, $s->json('totaux.avances_clients'));
        $this->assertSame('Résines SARL', $s->json('fournisseurs.0.nom'));

        Sanctum::actingAs(User::factory()->create(['role' => User::COMMERCIAL, 'username' => 'com']));
        $this->getJson('/api/soldes')->assertForbidden();
        $this->getJson('/api/fournisseurs')->assertForbidden();
        $this->getJson('/api/ref/comptes-tresorerie')->assertForbidden();
    }
}
