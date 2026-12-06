<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SocieteTest extends TestCase
{
    use RefreshDatabase;

    private const LOGO = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'username' => $role.Str::random(4)]);
    }

    public function test_seul_l_admin_modifie_et_tout_le_monde_lit(): void
    {
        Sanctum::actingAs($this->user(User::OUVRIER));
        $this->getJson('/api/societe')->assertOk()->assertJsonStructure(['nom', 'logo', 'nif']);
        $this->putJson('/api/societe', ['nom' => 'Pirate'])->assertForbidden();

        Sanctum::actingAs($this->user(User::COMMERCIAL));
        $this->putJson('/api/societe', ['nom' => 'Pirate'])->assertForbidden();

        Sanctum::actingAs($this->user(User::ADMIN));
        $this->putJson('/api/societe', [
            'nom' => 'Peintures El Nour', 'nom_ar' => 'دهانات النور', 'nif' => '000123456789012', 'rc' => '19/00-1234567B21', 'logo' => self::LOGO,
        ])->assertOk()->assertJsonPath('nom_ar', 'دهانات النور')->assertJsonPath('logo', self::LOGO);

        // Les autres utilisateurs voient la nouvelle valeur (documents imprimés, mode hors-ligne)
        Sanctum::actingAs($this->user(User::LIVREUR));
        $this->getJson('/api/societe')->assertJsonPath('nom', 'Peintures El Nour');
        $this->getJson('/api/sync/pull')->assertJsonPath('societe.nif', '000123456789012');

        // Modifier un champ garde les autres ; logo null le supprime
        Sanctum::actingAs($this->user(User::ADMIN));
        $this->putJson('/api/societe', ['nom' => 'Peintures El Nour SARL', 'logo' => null])->assertOk()
            ->assertJsonPath('rc', '19/00-1234567B21')->assertJsonPath('logo', null);
    }

    public function test_logo_refuse_si_pas_une_image(): void
    {
        Sanctum::actingAs($this->user(User::ADMIN));
        $this->putJson('/api/societe', ['nom' => 'X', 'logo' => 'data:text/html;base64,PHNjcmlwdD4='])->assertStatus(422);
        $this->putJson('/api/societe', ['nom' => 'X', 'logo' => 'javascript:alert(1)'])->assertStatus(422);
    }
}
