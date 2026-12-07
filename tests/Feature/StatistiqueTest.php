<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\BonLivraison;
use App\Models\Client;
use App\Models\CommercialSetting;
use App\Models\Couleur;
use App\Models\Emplacement;
use App\Models\Format;
use App\Models\Lot;
use App\Models\Produit;
use App\Models\Reglement;
use App\Models\User;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StatistiqueTest extends TestCase
{
    use RefreshDatabase;

    public function test_statistiques_admin_et_portefeuille_commercial(): void
    {
        $this->seed(ReferentielSeeder::class);
        $admin = User::factory()->create(['role' => User::ADMIN, 'username' => 'adm']);
        $com = User::factory()->create(['role' => User::COMMERCIAL, 'username' => 'com']);
        CommercialSetting::create(['user_id' => $com->id]);

        $article = Article::create([
            'produit_id' => Produit::create(['code' => 'VIN', 'nom_fr' => 'Vinylique'])->id,
            'couleur_id' => Couleur::create(['code' => 'BL', 'nom_fr' => 'Blanc', 'hex' => '#ffffff'])->id,
            'reference' => 'VIN-BL',
        ]);
        $format = Format::where('code', '25KG')->first();
        $lot = Lot::create(['numero' => 'L-1', 'type' => 'interne', 'article_id' => $article->id, 'format_id' => $format->id, 'poids_unitaire_kg' => 25, 'quantite_initiale' => 100]);
        $empl = Emplacement::first();

        $mien = Client::create(['uuid' => (string) Str::uuid(), 'code' => 'C1', 'nom' => 'Mien', 'commercial_id' => $com->id, 'plafond_credit' => 1000]);
        $autre = Client::create(['uuid' => (string) Str::uuid(), 'code' => 'C2', 'nom' => 'Autre']);

        $bl = function (Client $c, string $date, bool $facture, float $total, string $statut = 'livre') use ($article, $format, $lot, $empl, $admin) {
            $b = BonLivraison::create(['numero' => 'BL-'.Str::random(6), 'client_id' => $c->id, 'date' => $date, 'statut' => $statut, 'a_facturer' => $facture, 'total_ttc' => $total, 'user_id' => $admin->id]);
            DB::table('bl_lignes')->insert(['bon_livraison_id' => $b->id, 'article_id' => $article->id, 'format_id' => $format->id, 'lot_id' => $lot->id, 'emplacement_id' => $empl->id, 'poids_unitaire_kg' => 25, 'quantite' => 2, 'prix_unitaire_ttc' => $total / 2, 'montant_ttc' => $total]);
        };
        $bl($mien, '2026-11-10', true, 5000);
        $bl($autre, '2026-11-12', false, 3000);
        $bl($autre, '2026-11-12', false, 9999, 'annule');   // ignoré
        $bl($mien, '2026-10-20', false, 2000);              // période précédente
        Reglement::create(['uuid' => (string) Str::uuid(), 'numero' => 'RG-1', 'client_id' => $mien->id, 'date' => '2026-11-11', 'mode' => 'especes', 'montant' => 1500, 'user_id' => $admin->id]);

        Sanctum::actingAs($admin);
        $r = $this->getJson('/api/statistiques?du=2026-11-01&au=2026-11-30')->assertOk();
        $this->assertEquals(8000, $r->json('kpis.ca_ttc'));
        $this->assertEquals(5000, $r->json('kpis.ca_facture'));
        $this->assertEquals(3000, $r->json('kpis.ca_non_facture'));
        $this->assertEquals(100, $r->json('kpis.kg_vendus'));
        $this->assertEquals(1500, $r->json('kpis.encaissements'));
        $this->assertEquals(2000, $r->json('kpis_precedents.ca_ttc'));
        $this->assertSame('2026-10-02', $r->json('precedente.du'));
        $this->assertCount(30, $r->json('serie_ventes'));
        $this->assertSame('Mien', $r->json('top_clients.0.nom'));
        $this->assertEquals(8000, $r->json('top_articles.0.ca'));
        $this->assertSame('25 kg', $r->json('par_format.0.libelle'));
        // Créances : Mien 5000+2000-1500 = 5500 (> plafond 1000), Autre 3000
        $this->assertEquals(8500, $r->json('creances.total'));
        $this->assertTrue($r->json('creances.top.0.depasse'));

        // Par mois au-delà de 62 jours
        $this->assertSame('mois', $this->getJson('/api/statistiques?du=2026-01-01&au=2026-11-30')->json('periode.pas'));

        // Le commercial ne voit que son portefeuille
        Sanctum::actingAs($com);
        $r = $this->getJson('/api/statistiques?du=2026-11-01&au=2026-11-30')->assertOk();
        $this->assertEquals(5000, $r->json('kpis.ca_ttc'));
        $this->assertEquals(5500, $r->json('creances.total'));
        $this->assertSame([], $r->json('par_commercial'));
        $this->assertNull($r->json('kpis.kg_conditionnes'));

        // Les ouvriers et livreurs n'y ont pas accès
        Sanctum::actingAs(User::factory()->create(['role' => User::LIVREUR, 'username' => 'liv']));
        $this->getJson('/api/statistiques')->assertForbidden();
    }
}
