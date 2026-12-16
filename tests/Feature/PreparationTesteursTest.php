<?php

namespace Tests\Feature;

use App\Models\CategorieTiers;
use App\Models\Colisage;
use App\Models\Lot;
use App\Models\PlanFabrication;
use App\Models\Retour;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Avant la livraison aux testeurs : messages en français ou en arabe, adresses mal formées, démo complète. */
class PreparationTesteursTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_messages_d_erreur_sont_en_francais_ou_en_arabe(): void
    {
        $admin = User::factory()->create(['role' => User::ADMIN]);

        $this->actingAs($admin)->postJson('/api/commandes', ['lignes' => []])
            ->assertStatus(422)
            ->assertJsonPath('errors.client_id.0', 'Le champ client est obligatoire.');

        $this->actingAs($admin)->postJson('/api/commandes', ['lignes' => []], ['Accept-Language' => 'ar'])
            ->assertStatus(422)
            ->assertJsonPath('errors.client_id.0', 'حقل الزبون إجباري.');
    }

    public function test_un_identifiant_non_numerique_donne_introuvable(): void
    {
        $admin = User::factory()->create(['role' => User::ADMIN]);

        $this->actingAs($admin)->getJson('/api/retours/abc')->assertNotFound();
        $this->actingAs($admin)->getJson('/api/clients/abc')->assertNotFound();
    }

    public function test_la_demo_montre_chaque_fonction_et_se_relance_sans_doublon(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(1, Colisage::count());
        $this->assertSame(3, CategorieTiers::count());
        $this->assertSame(1, PlanFabrication::count());
        $this->assertSame(1, Retour::where('statut', 'declare')->count());
        $this->assertSame(1, Lot::where('numero_lot_fournisseur', 'DEMO-DLU-PROCHE')->count());

        $ouvrier = User::where('username', 'ouvrier')->first();
        $alertes = $this->actingAs($ouvrier)->getJson('/api/stock/alertes')->assertOk()->json('dlu');
        $this->assertNotEmpty($alertes);
    }
}
