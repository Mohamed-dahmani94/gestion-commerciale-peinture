<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Comptes : pas de remise à zéro des mots de passe, longueur minimale, déconnexion au changement. */
class SecuriteComptesTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_seeder_de_demo_ne_remet_pas_le_mot_de_passe_admin_a_zero(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = User::where('username', 'admin')->first();
        $admin->update(['password' => 'nouveau-mot-de-passe']);

        // Chaque redémarrage du serveur relance le seeder
        $this->seed(DemoSeeder::class);

        $this->assertTrue(Hash::check('nouveau-mot-de-passe', $admin->fresh()->password));
    }

    public function test_sans_admin_password_le_compte_admin_a_un_mot_de_passe_aleatoire(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('username', 'admin')->first();
        $this->assertFalse(Hash::check('changez-moi', $admin->password));
    }

    public function test_mot_de_passe_de_moins_de_8_caracteres_refuse(): void
    {
        $admin = User::factory()->create(['role' => User::ADMIN]);
        $this->actingAs($admin)->postJson('/api/utilisateurs', [
            'name' => 'Test', 'username' => 'test', 'role' => User::OUVRIER, 'password' => 'court12',
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_changer_le_mot_de_passe_deconnecte_les_appareils(): void
    {
        $admin = User::factory()->create(['role' => User::ADMIN]);
        $ouvrier = User::factory()->create(['role' => User::OUVRIER]);
        $ouvrier->createToken('telephone');
        $this->assertSame(1, $ouvrier->tokens()->count());

        $this->actingAs($admin)->putJson("/api/utilisateurs/{$ouvrier->id}", ['password' => 'un-nouveau-mdp'])->assertOk();

        $this->assertSame(0, $ouvrier->tokens()->count());
    }
}
