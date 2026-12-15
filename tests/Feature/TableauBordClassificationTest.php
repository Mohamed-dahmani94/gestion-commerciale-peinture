<?php

namespace Tests\Feature;

use App\Models\BonLivraison;
use App\Models\CategorieTiers;
use App\Models\Client;
use App\Models\Fournisseur;
use App\Models\User;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Réunion du 15/12/2026, étape 4 : tableau de bord personnalisable (22) et classification des tiers (23). */
class TableauBordClassificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferentielSeeder::class);
        $this->admin = User::factory()->create(['role' => User::ADMIN, 'username' => 'adm']);
        Sanctum::actingAs($this->admin);
    }

    public function test_tableau_de_bord_enregistre_par_utilisateur(): void
    {
        $ouvrier = User::factory()->create(['role' => User::OUVRIER, 'username' => 'ouv']);
        Sanctum::actingAs($ouvrier);
        $cartes = [['id' => 'alertes', 'taille' => 'large', 'visible' => true], ['id' => 'actions', 'taille' => 'petit', 'visible' => false]];
        $this->putJson('/api/me/tableau-bord', ['cartes' => $cartes])->assertOk();
        $this->getJson('/api/me')->assertJsonPath('tableau_bord', $cartes);
        $this->putJson('/api/me/tableau-bord', ['cartes' => [['id' => 'x', 'taille' => 'géant', 'visible' => true]]])->assertStatus(422);
        // Revenir à la disposition par défaut
        $this->putJson('/api/me/tableau-bord', ['cartes' => null])->assertOk();
        $this->getJson('/api/me')->assertJsonPath('tableau_bord', null);
        // Chacun le sien
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/me')->assertJsonPath('tableau_bord', null);
    }

    private function client(string $code, array $plus = []): Client
    {
        return Client::create(['uuid' => (string) Str::uuid(), 'code' => $code, 'nom' => "Client {$code}"] + $plus);
    }

    private function bl(Client $c, float $montant, string $date): void
    {
        BonLivraison::create(['numero' => 'BL-'.Str::random(6), 'client_id' => $c->id, 'date' => $date, 'statut' => 'livre', 'total_ttc' => $montant, 'user_id' => $this->admin->id]);
    }

    public function test_classification_des_clients_par_regles(): void
    {
        $gros = $this->client('G', ['wilaya' => 'Oran']);
        $moyen = $this->client('M', ['wilaya' => 'Alger']);
        $dormant = $this->client('D');
        $manuel = $this->client('X');
        $this->bl($gros, 900000, now()->subMonths(2)->toDateString());
        $this->bl($moyen, 150000, now()->subMonths(1)->toDateString());
        $this->bl($dormant, 50000, now()->subMonths(14)->toDateString());

        $vip = $this->postJson('/api/ref/categories-tiers', ['type' => 'client', 'nom' => 'VIP', 'couleur' => '#d4a017', 'ordre' => 1,
            'regles' => [['critere' => 'ca_12m', 'operateur' => '>=', 'valeur' => '500000']]])->assertCreated()->json('id');
        $oranais = $this->postJson('/api/ref/categories-tiers', ['type' => 'client', 'nom' => 'Ouest', 'ordre' => 2,
            'regles' => [['critere' => 'wilaya', 'operateur' => '=', 'valeur' => 'oran']]])->assertCreated()->json('id');
        $dorm = $this->postJson('/api/ref/categories-tiers', ['type' => 'client', 'nom' => 'Dormant', 'ordre' => 3,
            'regles' => [['critere' => 'jours_sans_achat', 'operateur' => '>', 'valeur' => '180']]])->assertCreated()->json('id');
        $std = $this->postJson('/api/ref/categories-tiers', ['type' => 'client', 'nom' => 'Standard', 'ordre' => 9, 'regles' => []])->assertCreated()->json('id');
        // Critère d'un autre type refusé
        $this->postJson('/api/ref/categories-tiers', ['type' => 'client', 'nom' => 'X', 'regles' => [['critere' => 'achats_12m', 'operateur' => '>', 'valeur' => '1']]])->assertStatus(422);

        // Choix manuel : le calcul ne le remplace pas
        $this->putJson("/api/classification/clients/{$manuel->id}", ['categorie_id' => $vip, 'manuelle' => true])->assertOk();

        $r = $this->postJson('/api/classification/recalculer', ['type' => 'client'])->assertOk();
        $r->assertJsonPath('total', 4)->assertJsonPath('manuels', 1)->assertJsonPath('sans_categorie', 0);

        $this->assertSame($vip, $gros->fresh()->categorie_id); // VIP passe avant « Ouest » (ordre)
        $this->assertSame($std, $moyen->fresh()->categorie_id);
        $this->assertSame($dorm, $dormant->fresh()->categorie_id); // client jamais livré : « jours sans achat » très grand
        $this->assertSame($vip, $manuel->fresh()->categorie_id);
        $this->assertNotNull($moyen->fresh()->categorie_calculee_le);
        unset($oranais);

        // La catégorie apparaît dans la liste des clients
        $this->getJson('/api/clients')->assertOk()->assertJsonFragment(['nom' => 'VIP', 'couleur' => '#d4a017']);
    }

    public function test_classification_fournisseurs_et_droits(): void
    {
        $f = Fournisseur::create(['code' => 'F1', 'raison_sociale' => 'Chimie']);
        $cat = $this->postJson('/api/ref/categories-tiers', ['type' => 'fournisseur', 'nom' => 'Occasionnel',
            'regles' => [['critere' => 'nb_receptions_12m', 'operateur' => '<', 'valeur' => '3']]])->assertCreated()->json('id');
        $this->postJson('/api/classification/recalculer', ['type' => 'fournisseur'])->assertOk()->assertJsonPath("par_categorie.{$cat}", 1);
        $this->assertSame($cat, $f->fresh()->categorie_id);
        // Une catégorie de client ne s'attribue pas à un fournisseur
        $cli = CategorieTiers::create(['type' => 'client', 'nom' => 'C']);
        $this->putJson("/api/classification/fournisseurs/{$f->id}", ['categorie_id' => $cli->id, 'manuelle' => true])->assertStatus(422);

        Sanctum::actingAs(User::factory()->create(['role' => User::COMMERCIAL, 'username' => 'com']));
        $this->postJson('/api/classification/recalculer', ['type' => 'client'])->assertForbidden();
        $this->getJson('/api/ref/categories-tiers')->assertForbidden();
    }
}
