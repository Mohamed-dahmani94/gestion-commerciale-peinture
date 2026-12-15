<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Client;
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

/** Réunion du 15/12/2026, étape 3 : colisage (8), formats par produit (9), emplacements fixes (2), pages de stock (5), programme de fabrication (7). */
class ProduitsStockPlanningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $ouvrier;
    private Emplacement $vrac;
    private Emplacement $a1;
    private Article $resine;
    private Article $blanc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferentielSeeder::class);
        $this->admin = User::factory()->create(['role' => User::ADMIN, 'username' => 'adm']);
        $this->ouvrier = User::factory()->create(['role' => User::OUVRIER, 'username' => 'ouv']);
        $this->vrac = Emplacement::where('code', 'VRAC')->first();
        $this->a1 = Emplacement::where('code', 'A1')->first();
        $this->resine = Article::create(['produit_id' => Produit::create(['code' => 'RES', 'nom_fr' => 'Résine'])->id, 'reference' => 'MP-RES', 'nature' => 'matiere']);
        $this->blanc = Article::create(['produit_id' => Produit::create(['code' => 'VIN', 'nom_fr' => 'Vinylique'])->id,
            'couleur_id' => Couleur::create(['code' => 'B', 'nom_fr' => 'Blanc'])->id, 'reference' => 'VIN-B']);
        Sanctum::actingAs($this->admin);
    }

    private function format(string $code): Format
    {
        return Format::where('code', $code)->firstOrFail();
    }

    public function test_formats_par_produit_et_colisage(): void
    {
        $f1 = $this->format('1KG');
        $f25 = $this->format('25KG');
        $carton = $this->postJson('/api/ref/colisages', ['format_id' => $f1->id, 'libelle' => 'Carton', 'libelle_ar' => 'كرتون', 'unites' => 12])->assertCreated()->json('id');
        $autre = $this->postJson('/api/ref/colisages', ['format_id' => $f25->id, 'libelle' => 'Palette', 'unites' => 24])->assertCreated()->json('id');

        // Le colisage doit appartenir au format
        $this->postJson('/api/ref/produit-formats', ['produit_id' => $this->blanc->produit_id, 'format_id' => $f1->id, 'colisage_id' => $autre])->assertStatus(422);
        $this->postJson('/api/ref/produit-formats', ['produit_id' => $this->blanc->produit_id, 'format_id' => $f1->id, 'colisage_id' => $carton])->assertCreated();
        // Deuxième enregistrement du même couple : mise à jour, pas de doublon
        $this->postJson('/api/ref/produit-formats', ['produit_id' => $this->blanc->produit_id, 'format_id' => $f1->id, 'colisage_id' => $carton])->assertCreated();
        $this->assertSame(1, \App\Models\ProduitFormat::count());

        // Données hors ligne
        $pull = $this->getJson('/api/sync/pull')->assertOk();
        $this->assertCount(2, $pull->json('colisages'));
        $this->assertSame($carton, $pull->json('produit_formats.0.colisage_id'));

        // Commande : le format 25 kg n'est pas prévu pour la Vinylique
        $client = Client::create(['uuid' => (string) Str::uuid(), 'code' => 'C1', 'nom' => 'Client']);
        Tarif::create(['article_id' => $this->blanc->id, 'format_id' => $f1->id, 'prix_ttc' => 400]);
        Tarif::create(['article_id' => $this->blanc->id, 'format_id' => $f25->id, 'prix_ttc' => 5000]);
        $this->postJson('/api/commandes', ['client_id' => $client->id, 'lignes' => [['article_id' => $this->blanc->id, 'format_id' => $f25->id, 'quantite' => 1]]])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Commande : le format « '.$f25->libelle.' » n\'est pas prévu pour Vinylique.']);
        $id = $this->postJson('/api/commandes', ['client_id' => $client->id, 'lignes' => [['article_id' => $this->blanc->id, 'format_id' => $f1->id, 'quantite' => 27]]])
            ->assertCreated()->json('id');

        // La ligne de commande porte son colisage (affiché : 2 cartons de 12 + 3)
        $this->getJson("/api/commandes/{$id}")->assertOk()
            ->assertJsonPath('lignes.0.colisage', ['libelle' => 'Carton', 'libelle_ar' => 'كرتون', 'unites' => 12]);
    }

    public function test_emplacement_fixe_un_par_article_format_et_depot(): void
    {
        $f1 = $this->format('1KG');
        $this->postJson('/api/ref/emplacements-defaut', ['article_id' => $this->blanc->id, 'format_id' => $f1->id, 'emplacement_id' => $this->vrac->id])->assertCreated();
        $r = $this->postJson('/api/ref/emplacements-defaut', ['article_id' => $this->blanc->id, 'format_id' => $f1->id, 'emplacement_id' => $this->a1->id])->assertCreated();
        $this->assertSame(1, \App\Models\EmplacementDefaut::count());
        $r->assertJsonPath('emplacement_id', $this->a1->id)->assertJsonPath('depot_id', $this->a1->depot_id);

        Sanctum::actingAs($this->ouvrier);
        $this->getJson('/api/ref/emplacements-defaut')->assertOk()->assertJsonCount(1);
        $this->postJson('/api/ref/emplacements-defaut', ['article_id' => $this->blanc->id, 'emplacement_id' => $this->a1->id])->assertForbidden();
    }

    public function test_pages_de_stock_par_type_et_filtres(): void
    {
        Sanctum::actingAs($this->ouvrier);
        $fournisseur = Fournisseur::create(['code' => 'F1', 'raison_sociale' => 'Chimie']);
        $this->postJson('/api/receptions', [
            'fournisseur_id' => $fournisseur->id, 'depot_id' => $this->vrac->depot_id, 'date' => '2026-12-01',
            'lignes' => [
                ['type' => 'vrac', 'article_id' => $this->resine->id, 'numero_lot_fournisseur' => 'R-1', 'dlu' => now()->addDays(10)->toDateString(), 'quantite' => 200, 'unite' => 'kg', 'emplacement_id' => $this->vrac->id],
                ['type' => 'vrac', 'article_id' => $this->blanc->id, 'numero_lot_fournisseur' => 'B-1', 'quantite' => 50, 'unite' => 'kg', 'emplacement_id' => $this->vrac->id],
            ],
        ])->assertCreated();

        $this->getJson('/api/stock?type=matiere')->assertOk()->assertJsonCount(1)->assertJsonPath('0.numero_lot_fournisseur', 'R-1');
        $this->getJson('/api/stock?type=vrac')->assertJsonCount(1)->assertJsonPath('0.numero_lot_fournisseur', 'B-1');
        $this->getJson('/api/stock?type=fini')->assertJsonCount(0);
        $this->getJson('/api/stock?type=fournisseur')->assertJsonCount(2); // ancien écran
        $this->getJson('/api/stock?type=matiere&dlu=30')->assertJsonCount(1);
        $this->getJson('/api/stock?type=matiere&dlu=perime')->assertJsonCount(0);
        $this->getJson("/api/stock?type=vrac&emplacement_id={$this->a1->id}")->assertJsonCount(0);
        $this->getJson("/api/stock?type=vrac&produit_id={$this->blanc->produit_id}")->assertJsonCount(1);
    }

    public function test_programme_de_fabrication_besoins_et_lancement(): void
    {
        Sanctum::actingAs($this->ouvrier);
        $fournisseur = Fournisseur::create(['code' => 'F1', 'raison_sociale' => 'Chimie']);
        $this->postJson('/api/receptions', ['fournisseur_id' => $fournisseur->id, 'depot_id' => $this->vrac->depot_id, 'date' => '2026-12-01',
            'lignes' => [['type' => 'vrac', 'article_id' => $this->resine->id, 'numero_lot_fournisseur' => 'R-1', 'quantite' => 100, 'unite' => 'kg', 'emplacement_id' => $this->vrac->id]],
        ])->assertCreated();
        Sanctum::actingAs($this->admin);
        $recette = $this->postJson('/api/recettes', ['article_id' => $this->blanc->id, 'nom' => 'Std', 'quantite_base_kg' => 100,
            'lignes' => [['article_id' => $this->resine->id, 'quantite_kg' => 50]]])->assertCreated()->json('id');

        Sanctum::actingAs($this->ouvrier);
        // 100 kg de produit = 50 kg de résine, deux fois : la deuxième passe juste, la troisième manque
        $p1 = $this->postJson('/api/plans-fabrication', ['article_id' => $this->blanc->id, 'recette_id' => $recette, 'date_prevue' => '2026-12-16', 'quantite_kg' => 100])->assertCreated()->json();
        $this->postJson('/api/plans-fabrication', ['article_id' => $this->blanc->id, 'recette_id' => $recette, 'date_prevue' => '2026-12-17', 'quantite_kg' => 100])->assertCreated();
        $this->postJson('/api/plans-fabrication', ['article_id' => $this->blanc->id, 'recette_id' => $recette, 'date_prevue' => '2026-12-18', 'quantite_kg' => 40])->assertCreated();
        $this->postJson('/api/plans-fabrication', ['article_id' => $this->resine->id, 'date_prevue' => '2026-12-18', 'quantite_kg' => 40])->assertStatus(422);
        $this->assertStringStartsWith('PF-', $p1['numero']);

        $r = $this->getJson('/api/plans-fabrication?du=2026-12-14&au=2026-12-20')->assertOk();
        $r->assertJsonCount(3, 'plans')->assertJsonCount(0, 'plans.0.manques')->assertJsonCount(0, 'plans.1.manques')
            ->assertJsonPath('plans.2.manques.0.manque_kg', 20)
            ->assertJsonPath('besoins.0.besoin_kg', 120)->assertJsonPath('besoins.0.disponible_kg', 100)->assertJsonPath('besoins.0.manque_kg', 20);

        // Lancement : la fabrication faite marque le plan terminé ; il ne se relance plus
        $lot = \App\Models\Lot::where('article_id', $this->resine->id)->first();
        $fab = ['article_id' => $this->blanc->id, 'recette_id' => $recette, 'quantite_produite_kg' => 100, 'emplacement_id' => $this->vrac->id,
            'consommations' => [['lot_id' => $lot->id, 'emplacement_id' => $this->vrac->id, 'quantite_kg' => 50]], 'plan_id' => $p1['id']];
        $this->postJson('/api/fabrications', $fab)->assertCreated();
        $this->assertDatabaseHas('plans_fabrication', ['id' => $p1['id'], 'statut' => 'terminee']);
        $this->postJson('/api/fabrications', $fab)->assertStatus(422);
        $this->putJson("/api/plans-fabrication/{$p1['id']}", ['quantite_kg' => 10])->assertStatus(422);

        // Le livreur et le commercial n'y ont pas accès
        Sanctum::actingAs(User::factory()->create(['role' => User::COMMERCIAL, 'username' => 'com']));
        $this->getJson('/api/plans-fabrication?du=2026-12-14&au=2026-12-20')->assertForbidden();
    }
}
