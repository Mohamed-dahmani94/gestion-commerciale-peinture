<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Client;
use App\Models\CommercialSetting;
use App\Models\Couleur;
use App\Models\Emplacement;
use App\Models\Format;
use App\Models\Fournisseur;
use App\Models\Produit;
use App\Models\Tarif;
use App\Models\User;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    private Article $article;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferentielSeeder::class);
        $p = Produit::create(['code' => 'VIN', 'nom_fr' => 'Vinylique']);
        $c = Couleur::create(['code' => 'BL', 'nom_fr' => 'Blanc']);
        $this->article = Article::create(['produit_id' => $p->id, 'couleur_id' => $c->id, 'reference' => 'VIN-BL']);
        Tarif::create(['article_id' => $this->article->id, 'format_id' => Format::where('code', '25KG')->value('id'), 'prix_ttc' => 4500]);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'username' => $role.Str::random(4)]);
    }

    public function test_login_par_identifiant(): void
    {
        $u = User::factory()->create(['username' => 'karim', 'password' => 'secret123', 'role' => User::OUVRIER]);

        $this->postJson('/api/login', ['username' => 'karim', 'password' => 'mauvais'])->assertStatus(422);
        $res = $this->postJson('/api/login', ['username' => 'karim', 'password' => 'secret123'])->assertOk();
        $this->assertNotEmpty($res->json('token'));
        $this->assertSame('ouvrier', $res->json('user.role'));

        $this->withToken($res->json('token'))->getJson('/api/me')->assertOk()->assertJsonPath('username', 'karim');

        $u->update(['actif' => false]);
        $this->postJson('/api/login', ['username' => 'karim', 'password' => 'secret123'])->assertStatus(422);
    }

    public function test_roles(): void
    {
        Sanctum::actingAs($this->user(User::LIVREUR));
        $this->getJson('/api/stock')->assertForbidden();
        $this->postJson('/api/ref/couleurs', ['code' => 'X', 'nom_fr' => 'X'])->assertForbidden();
        $this->getJson('/api/ref/formats')->assertOk()->assertJsonCount(6);

        Sanctum::actingAs($this->user(User::OUVRIER));
        $this->getJson('/api/stock')->assertOk();
        $this->postJson('/api/commandes', [])->assertForbidden();

        Sanctum::actingAs($this->user(User::ADMIN));
        $this->postJson('/api/ref/couleurs', ['code' => 'RAL3020', 'nom_fr' => 'Rouge', 'nom_ar' => 'أحمر'])->assertCreated();
        $this->postJson('/api/ref/couleurs', ['code' => 'RAL3020', 'nom_fr' => 'Doublon'])->assertStatus(422);
    }

    public function test_reception_conditionnement_scan_et_tracabilite_par_api(): void
    {
        Sanctum::actingAs($this->user(User::OUVRIER));
        $f = Fournisseur::create(['code' => 'F1', 'raison_sociale' => 'Fourn']);
        $vrac = Emplacement::where('code', 'VRAC')->first();

        $rec = $this->postJson('/api/receptions', [
            'fournisseur_id' => $f->id, 'depot_id' => $vrac->depot_id, 'date' => '2026-12-06',
            'lignes' => [['type' => 'vrac', 'article_id' => $this->article->id, 'numero_lot_fournisseur' => 'SUP-77',
                'quantite' => 100, 'unite' => 'kg', 'emplacement_id' => $vrac->id, 'dlu' => '2027-12-31']],
        ])->assertCreated();
        $lotF = $rec->json('lignes.0.lot.id');

        $cond = $this->postJson('/api/conditionnements', [
            'article_id' => $this->article->id, 'date' => '2026-12-06',
            'sources' => [['lot_id' => $lotF, 'emplacement_id' => $vrac->id, 'quantite_kg' => 100]],
            'sorties' => [['format_id' => Format::where('code', '25KG')->value('id'), 'quantite' => 4, 'emplacement_id' => Emplacement::where('code', 'A1')->value('id')]],
        ])->assertCreated();
        $numero = $cond->json('lots.0.numero');

        // Scan du QR collé sur le bidon
        $this->getJson("/api/lots/scan/{$numero}")->assertOk()
            ->assertJsonPath('stock', 4)
            ->assertJsonPath('amont.origines_fournisseur.0.numero_lot_fournisseur', 'SUP-77');
        // Scan du n° de lot fournisseur
        $this->getJson('/api/lots/scan/SUP-77')->assertOk()->assertJsonPath('type', 'fournisseur');
        $this->getJson('/api/lots/scan/INCONNU')->assertNotFound();

        $this->getJson("/api/lots/{$lotF}/aval")->assertOk()->assertJsonPath('nb_clients', 0);
        $this->postJson("/api/lots/{$lotF}/bloquer", ['motif' => 'Test'])->assertOk()->assertJsonCount(2, 'lots_bloques');

        // Erreur métier lisible
        $this->postJson('/api/conditionnements', [
            'article_id' => $this->article->id,
            'sources' => [['lot_id' => $lotF, 'emplacement_id' => $vrac->id, 'quantite_kg' => 1]],
            'sorties' => [['format_id' => Format::where('code', '1KG')->value('id'), 'quantite' => 1, 'emplacement_id' => $vrac->id]],
        ])->assertStatus(422)->assertJson(['message' => 'Le lot '.\App\Models\Lot::find($lotF)->numero.' est bloqué : Test']);
    }

    public function test_sync_hors_ligne_commercial(): void
    {
        $com = $this->user(User::COMMERCIAL);
        CommercialSetting::create(['user_id' => $com->id, 'peut_creer_client' => true, 'voit_credit' => true]);
        $mien = Client::create(['uuid' => (string) Str::uuid(), 'code' => 'C1', 'nom' => 'Mien', 'commercial_id' => $com->id]);
        $autre = Client::create(['uuid' => (string) Str::uuid(), 'code' => 'C2', 'nom' => 'Autre']);
        Sanctum::actingAs($com);

        $pull = $this->getJson('/api/sync/pull')->assertOk();
        $this->assertSame(['Mien'], collect($pull->json('clients'))->pluck('nom')->all());
        $this->assertNotEmpty($pull->json('tarifs'));

        $uuidCmd = (string) Str::uuid();
        $uuidClient = (string) Str::uuid();
        $ligne = ['article_id' => $this->article->id, 'format_id' => Format::where('code', '25KG')->value('id'), 'quantite' => 3];
        $ops = ['operations' => [
            ['type' => 'commande', 'uuid' => $uuidCmd, 'data' => ['client_id' => $mien->id, 'lignes' => [$ligne]]],
            ['type' => 'commande', 'uuid' => (string) Str::uuid(), 'data' => ['client_id' => $autre->id, 'lignes' => [$ligne]]],
            ['type' => 'client', 'uuid' => $uuidClient, 'data' => ['uuid' => $uuidClient, 'nom' => 'Nouveau client terrain']],
            ['type' => 'reglement', 'uuid' => (string) Str::uuid(), 'data' => ['client_id' => $mien->id, 'mode' => 'cheque', 'montant' => 1000]],
        ]];

        $res = $this->postJson('/api/sync/push', $ops)->assertOk()->json('resultats');
        $this->assertTrue($res[0]['ok']);
        $this->assertEquals(13500, \App\Models\Commande::where('uuid', $uuidCmd)->value('total_ttc'));
        $this->assertFalse($res[1]['ok']); // client hors portefeuille
        $this->assertTrue($res[2]['ok']);
        $this->assertFalse($res[3]['ok']); // chèque sans numéro
        $this->assertStringContainsString('chèque', $res[3]['erreur']);

        // Renvoi (réseau coupé pendant la réponse) : pas de doublon
        $this->postJson('/api/sync/push', $ops)->assertOk();
        $this->assertSame(1, \App\Models\Commande::where('client_id', $mien->id)->count());
        $this->assertSame(1, Client::where('nom', 'Nouveau client terrain')->count());
    }

    public function test_grille_tarifs_base_et_client(): void
    {
        Sanctum::actingAs($this->user(User::ADMIN));
        $f25 = Format::where('code', '25KG')->value('id');
        $f1 = Format::where('code', '1KG')->value('id');
        $client = Client::create(['uuid' => (string) Str::uuid(), 'code' => 'C9', 'nom' => 'Test']);

        $this->putJson('/api/tarifs', ['tarifs' => [
            ['article_id' => $this->article->id, 'format_id' => $f25, 'prix_ttc' => 4600],
            ['article_id' => $this->article->id, 'format_id' => $f1, 'prix_ttc' => 210],
        ]])->assertOk();
        $this->putJson("/api/clients/{$client->id}/tarifs", ['tarifs' => [['article_id' => $this->article->id, 'format_id' => $f25, 'prix_ttc' => 4400]]])->assertOk();

        $grille = collect($this->getJson("/api/tarifs?client_id={$client->id}")->assertOk()->json());
        $this->assertEquals(4600, $grille->where('client_id', null)->firstWhere('format_id', $f25)['prix_ttc']);
        $this->assertEquals(4400, $grille->where('client_id', $client->id)->firstWhere('format_id', $f25)['prix_ttc']);

        // Prix vide = suppression
        $this->putJson('/api/tarifs', ['tarifs' => [['article_id' => $this->article->id, 'format_id' => $f1, 'prix_ttc' => null]]])->assertOk();
        $this->assertNull(Tarif::whereNull('client_id')->where('format_id', $f1)->first());

        Sanctum::actingAs($this->user(User::COMMERCIAL));
        $this->putJson('/api/tarifs', ['tarifs' => []])->assertForbidden();
    }
}
