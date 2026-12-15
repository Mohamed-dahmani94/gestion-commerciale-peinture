<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\BonLivraison;
use App\Models\Client;
use App\Models\CommercialSetting;
use App\Models\Couleur;
use App\Models\Emplacement;
use App\Models\Format;
use App\Models\Fournisseur;
use App\Models\Lot;
use App\Models\Produit;
use App\Models\Tarif;
use App\Models\User;
use App\Services\CommandeService;
use App\Services\ConditionnementService;
use App\Services\LivraisonService;
use App\Services\ReceptionService;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Réunion du 15/12/2026, étape 1 : prix modifiable (10), signature sur le BL (13), modification du client (14), DLU (1). */
class VentesLivraisonTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Article $blanc;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferentielSeeder::class);
        $this->admin = User::factory()->create(['role' => User::ADMIN]);
        $this->actingAs($this->admin);

        $produit = Produit::create(['code' => 'VIN', 'nom_fr' => 'Vinylique', 'nom_ar' => 'فينيليك', 'densite' => 1.4]);
        $couleur = Couleur::create(['code' => 'RAL9010', 'nom_fr' => 'Blanc', 'nom_ar' => 'أبيض', 'hex' => '#F1ECE1']);
        $this->blanc = Article::create(['produit_id' => $produit->id, 'couleur_id' => $couleur->id, 'reference' => 'VIN-9010']);
        Tarif::create(['article_id' => $this->blanc->id, 'format_id' => $this->format('25KG')->id, 'prix_ttc' => 5000]);
        $this->client = Client::create(['uuid' => (string) Str::uuid(), 'code' => 'C01', 'nom' => 'Droguerie', 'telephone' => '0661']);
    }

    private function format(string $code): Format
    {
        return Format::where('code', $code)->first();
    }

    private function commercial(float $remiseMax = 5): User
    {
        $com = User::factory()->create(['role' => User::COMMERCIAL, 'username' => 'com'.Str::random(4)]);
        CommercialSetting::create(['user_id' => $com->id, 'remise_max_pct' => $remiseMax, 'voit_tous_clients' => true]);

        return $com;
    }

    private function commander(User $user, ?float $prix, string $article = null)
    {
        return app(CommandeService::class)->creer([
            'client_id' => $this->client->id,
            'lignes' => [['article_id' => $article ?? $this->blanc->id, 'format_id' => $this->format('25KG')->id, 'quantite' => 2, 'prix_unitaire_ttc' => $prix]],
        ], $user);
    }

    public function test_prix_modifie_dans_la_remise_autorisee_reste_valide(): void
    {
        $cmd = $this->commander($this->commercial(5), 4800); // -4 %

        $this->assertSame('validee', $cmd->statut);
        $this->assertEquals(4800, $cmd->lignes[0]->prix_unitaire_ttc);
        $this->assertEquals(5000, $cmd->lignes[0]->prix_tarif_ttc);
        $this->assertEquals(9600, $cmd->total_ttc);
    }

    public function test_prix_trop_bas_passe_en_validation_admin(): void
    {
        $cmd = $this->commander($this->commercial(5), 4000); // -20 %

        $this->assertSame('en_attente_validation', $cmd->statut);
        $this->assertStringContainsString('Prix sous le tarif', $cmd->motif_attente);
    }

    public function test_l_admin_fixe_le_prix_librement(): void
    {
        $this->assertSame('validee', $this->commander($this->admin, 3000)->statut);
    }

    public function test_sans_tarif_un_prix_saisi_est_accepte_mais_valide_par_l_admin(): void
    {
        $sansTarif = Article::create(['produit_id' => $this->blanc->produit_id, 'reference' => 'VIN-SANS', 'nature' => 'fini']);

        $cmd = $this->commander($this->commercial(5), 4200, $sansTarif->id);

        $this->assertSame('en_attente_validation', $cmd->statut);
        $this->assertNull($cmd->lignes[0]->prix_tarif_ttc);
    }

    public function test_le_commercial_modifie_son_client_mais_pas_le_plafond(): void
    {
        $com = $this->commercial();
        $this->actingAs($com);

        $this->putJson("/api/clients/{$this->client->id}", ['telephone' => '0770 11 22 33', 'wilaya' => 'Blida'])->assertOk();
        $this->assertSame('Blida', $this->client->fresh()->wilaya);

        $this->putJson("/api/clients/{$this->client->id}", ['plafond_credit' => 999999])->assertForbidden();
        $this->assertEquals(0, (float) $this->client->fresh()->plafond_credit);
    }

    public function test_un_commercial_ne_modifie_pas_le_client_d_un_autre(): void
    {
        $autre = User::factory()->create(['role' => User::COMMERCIAL, 'username' => 'autre']);
        CommercialSetting::create(['user_id' => $autre->id, 'voit_tous_clients' => false]);
        $this->actingAs($autre);

        $this->putJson("/api/clients/{$this->client->id}", ['nom' => 'Piraté'])->assertForbidden();
    }

    public function test_la_signature_est_gardee_en_base_et_affichee_sur_la_fiche_du_bl(): void
    {
        $bl = $this->blPret();
        $signature = 'data:image/png;base64,'.base64_encode('signature');

        $this->postJson("/api/bons-livraison/{$bl->id}/livrer", ['signature' => $signature])->assertOk();

        $this->assertSame($signature, $this->getJson("/api/bons-livraison/{$bl->id}")->json('signature_data'));
        // La liste reste légère
        $this->assertArrayNotHasKey('signature_data', $this->getJson('/api/bons-livraison')->json('data.0'));
    }

    public function test_alerte_dlu_par_niveau(): void
    {
        $perime = $this->lotEnStock(now()->subDays(2));
        $urgent = $this->lotEnStock(now()->addDays(10));
        $attention = $this->lotEnStock(now()->addDays(60));

        $dlu = collect($this->getJson('/api/stock/alertes')->json('dlu'))->keyBy('id');

        $this->assertSame('perime', $dlu[$perime->id]['niveau']);
        $this->assertSame('urgent', $dlu[$urgent->id]['niveau']);
        $this->assertSame('attention', $dlu[$attention->id]['niveau']);
        $this->assertEquals(40, $dlu[$urgent->id]['quantite_stock']);
    }

    private function lotEnStock($dlu): Lot
    {
        $vrac = Emplacement::where('code', 'VRAC')->first();
        $r = app(ReceptionService::class)->creer([
            'fournisseur_id' => Fournisseur::firstOrCreate(['code' => 'F01'], ['raison_sociale' => 'Fournisseur'])->id,
            'depot_id' => $vrac->depot_id, 'date' => now()->toDateString(),
            'lignes' => [['type' => 'vrac', 'article_id' => $this->blanc->id, 'numero_lot_fournisseur' => 'SUP-'.Str::random(4), 'dlu' => $dlu->toDateString(), 'quantite' => 40, 'unite' => 'kg', 'emplacement_id' => $vrac->id]],
        ]);

        return $r->lignes[0]->lot;
    }

    private function blPret(): BonLivraison
    {
        $vrac = Emplacement::where('code', 'VRAC')->first();
        $a1 = Emplacement::where('code', 'A1')->first();
        $source = $this->lotEnStock(now()->addYear());
        $cond = app(ConditionnementService::class)->executer([
            'article_id' => $this->blanc->id, 'date' => now()->toDateString(),
            'sources' => [['lot_id' => $source->id, 'emplacement_id' => $vrac->id, 'quantite_kg' => 25]],
            'sorties' => [['format_id' => $this->format('25KG')->id, 'quantite' => 1, 'emplacement_id' => $a1->id]],
        ]);
        $cmd = app(CommandeService::class)->creer([
            'client_id' => $this->client->id,
            'lignes' => [['article_id' => $this->blanc->id, 'format_id' => $this->format('25KG')->id, 'quantite' => 1]],
        ], $this->admin);

        return app(LivraisonService::class)->preparer($cmd, [
            ['commande_ligne_id' => $cmd->lignes[0]->id, 'lot_id' => $cond->lots[0]->id, 'emplacement_id' => $a1->id, 'quantite' => 1],
        ], $this->admin);
    }
}
