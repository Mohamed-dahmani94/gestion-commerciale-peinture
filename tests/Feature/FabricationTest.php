<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Client;
use App\Models\Couleur;
use App\Models\Emplacement;
use App\Models\Format;
use App\Models\Fournisseur;
use App\Models\Lot;
use App\Models\Produit;
use App\Models\Tarif;
use App\Models\User;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fabrication (matières -> produit fini) et négoce (acheté -> vendu tel quel). */
class FabricationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $ouvrier;
    private Fournisseur $fournisseur;
    private Emplacement $vrac;
    private Emplacement $a1;
    private Article $resine;
    private Article $pigment;
    private Article $blanc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferentielSeeder::class);
        $this->admin = User::factory()->create(['role' => User::ADMIN, 'username' => 'adm']);
        $this->ouvrier = User::factory()->create(['role' => User::OUVRIER, 'username' => 'ouv']);
        $this->fournisseur = Fournisseur::create(['code' => 'F1', 'raison_sociale' => 'Chimie SARL']);
        $this->vrac = Emplacement::where('code', 'VRAC')->first();
        $this->a1 = Emplacement::where('code', 'A1')->first();

        $this->resine = Article::create(['produit_id' => Produit::create(['code' => 'RES', 'nom_fr' => 'Résine acrylique'])->id, 'reference' => 'MP-RES', 'nature' => 'matiere']);
        $this->pigment = Article::create(['produit_id' => Produit::create(['code' => 'TIO2', 'nom_fr' => 'Dioxyde de titane'])->id, 'reference' => 'MP-TIO2', 'nature' => 'matiere']);
        $this->blanc = Article::create(['produit_id' => Produit::create(['code' => 'VIN', 'nom_fr' => 'Vinylique'])->id,
            'couleur_id' => Couleur::create(['code' => 'B', 'nom_fr' => 'Blanc'])->id, 'reference' => 'VIN-B']);
    }

    private function recevoirMatieres(): void
    {
        Sanctum::actingAs($this->ouvrier);
        $this->postJson('/api/receptions', [
            'fournisseur_id' => $this->fournisseur->id, 'depot_id' => $this->vrac->depot_id, 'date' => '2026-12-01',
            'lignes' => [
                ['type' => 'vrac', 'article_id' => $this->resine->id, 'numero_lot_fournisseur' => 'R-1', 'dlu' => '2027-05-01', 'quantite' => 200, 'unite' => 'kg', 'prix_unitaire' => 300, 'emplacement_id' => $this->vrac->id],
                ['type' => 'vrac', 'article_id' => $this->pigment->id, 'numero_lot_fournisseur' => 'T-1', 'quantite' => 100, 'unite' => 'kg', 'prix_unitaire' => 500, 'emplacement_id' => $this->vrac->id],
            ],
        ])->assertCreated();
    }

    private function recette(): array
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson('/api/recettes', [
            'article_id' => $this->blanc->id, 'nom' => 'Vinylique blanc standard', 'quantite_base_kg' => 100,
            'lignes' => [['article_id' => $this->resine->id, 'quantite_kg' => 60], ['article_id' => $this->pigment->id, 'quantite_kg' => 40]],
        ])->assertCreated()->json();
    }

    public function test_fabrication_puis_conditionnement_avec_tracabilite(): void
    {
        $this->recevoirMatieres();
        $recette = $this->recette();

        Sanctum::actingAs($this->ouvrier);
        // Besoins pour 150 kg : 90 kg de résine, 60 kg de pigment, lots proposés
        $b = $this->getJson("/api/fabrications/besoins?recette_id={$recette['id']}&quantite_kg=150")->assertOk()->json('lignes');
        $this->assertEquals([90, 60], array_column($b, 'quantite_kg'));
        $this->assertEquals(90, $b[0]['lots'][0]['propose']);
        $this->assertEquals(0, $b[1]['manque_kg']);

        $conso = [];
        foreach ($b as $l) {
            foreach ($l['lots'] as $lot) {
                $conso[] = ['lot_id' => $lot['lot_id'], 'emplacement_id' => $lot['emplacement_id'], 'quantite_kg' => $lot['propose']];
            }
        }
        $fab = $this->postJson('/api/fabrications', [
            'article_id' => $this->blanc->id, 'recette_id' => $recette['id'], 'date' => '2026-12-05', 'quantite_prevue_kg' => 150,
            'quantite_produite_kg' => 148, 'emplacement_id' => $this->vrac->id, 'consommations' => $conso,
        ])->assertCreated()->json();

        $this->assertSame('OF-2026-00001', $fab['numero']);
        $this->assertSame('M-261205-01', $fab['lot']['numero']);
        $lotFab = Lot::find($fab['lot']['id']);
        $this->assertSame(Lot::FABRICATION, $lotFab->type);
        $this->assertSame(148.0, $lotFab->stockTotal());
        $this->assertSame('2027-05-01', $lotFab->dlu->toDateString()); // DLU la plus proche des matières
        $this->assertEquals(110, Lot::where('numero_lot_fournisseur', 'R-1')->first()->stockTotal());

        // Le vrac fabriqué apparaît dans l'onglet Vrac du stock
        $this->assertContains('fabrication', array_column($this->getJson('/api/stock?type=fournisseur')->json(), 'type_lot'));

        // Conditionnement du lot fabriqué en bidons
        $cd = $this->postJson('/api/conditionnements', [
            'article_id' => $this->blanc->id, 'date' => '2026-12-06',
            'sources' => [['lot_id' => $lotFab->id, 'emplacement_id' => $this->vrac->id, 'quantite_kg' => 125]],
            'sorties' => [['format_id' => Format::where('code', '25KG')->first()->id, 'quantite' => 5, 'emplacement_id' => $this->a1->id]],
        ])->assertCreated()->json();
        $bidons = Lot::where('conditionnement_id', $cd['id'])->first();

        // Traçabilité amont : bidons -> OF -> matières et fournisseur
        $amont = $this->getJson("/api/lots/{$bidons->id}/amont")->assertOk()->json();
        $this->assertSame('OF-2026-00001', $amont['fabrications'][0]['numero']);
        $this->assertEqualsCanonicalizing(['R-1', 'T-1'], array_column($amont['origines_fournisseur'], 'numero_lot_fournisseur'));

        // Traçabilité aval depuis la résine : remonte jusqu'aux bidons
        $resineLot = Lot::where('numero_lot_fournisseur', 'R-1')->first();
        $aval = $this->getJson("/api/lots/{$resineLot->id}/aval")->assertOk()->json('lots_concernes');
        $this->assertContains($bidons->numero, array_column($aval, 'numero'));

        // Mouvements : consommation et production rattachées à l'OF
        $m = $this->getJson('/api/stock/mouvements?q=M-261205-01')->json('data');
        $this->assertContains('OF-2026-00001', array_column($m, 'document_numero'));
    }

    public function test_fabrication_refusee_si_stock_insuffisant_ou_produit_matiere(): void
    {
        $this->recevoirMatieres();
        $lot = Lot::where('numero_lot_fournisseur', 'R-1')->first();

        $this->postJson('/api/fabrications', [
            'article_id' => $this->blanc->id, 'quantite_produite_kg' => 300, 'emplacement_id' => $this->vrac->id,
            'consommations' => [['lot_id' => $lot->id, 'emplacement_id' => $this->vrac->id, 'quantite_kg' => 250]],
        ])->assertStatus(422)->assertJsonFragment(['message' => 'Stock insuffisant pour le lot '.$lot->numero.' à l\'emplacement D1/VRAC : disponible 200, demandé 250.']);

        $this->postJson('/api/fabrications', [
            'article_id' => $this->resine->id, 'quantite_produite_kg' => 10, 'emplacement_id' => $this->vrac->id,
            'consommations' => [['lot_id' => $lot->id, 'emplacement_id' => $this->vrac->id, 'quantite_kg' => 10]],
        ])->assertStatus(422);

        // Rien n'a bougé
        $this->assertSame(200.0, $lot->stockTotal());

        // Recettes : réservées à l'administrateur en écriture
        $this->postJson('/api/recettes', ['article_id' => $this->blanc->id, 'nom' => 'X', 'quantite_base_kg' => 100,
            'lignes' => [['article_id' => $this->resine->id, 'quantite_kg' => 1]]])->assertForbidden();
    }

    public function test_negoce_achete_puis_vendu_tel_quel(): void
    {
        $rouleau = Article::create(['produit_id' => Produit::create(['code' => 'ROUL', 'nom_fr' => 'Rouleau 22 cm'])->id, 'reference' => 'NEG-ROUL', 'nature' => 'negoce']);
        $unite = Format::create(['code' => 'U', 'libelle' => 'Unité', 'poids_kg' => 1, 'ordre' => 99]);
        Tarif::create(['article_id' => $rouleau->id, 'format_id' => $unite->id, 'prix_ttc' => 450]);

        Sanctum::actingAs($this->ouvrier);
        $rec = $this->postJson('/api/receptions', [
            'fournisseur_id' => $this->fournisseur->id, 'depot_id' => $this->a1->depot_id, 'date' => '2026-12-02',
            'lignes' => [['type' => 'negoce', 'article_id' => $rouleau->id, 'format_id' => $unite->id, 'quantite' => 40, 'prix_unitaire' => 250, 'emplacement_id' => $this->a1->id]],
        ])->assertCreated()->json();
        $this->assertEquals(10000, \App\Models\Reception::find($rec['id'])->montant_ttc);

        $lot = Lot::where('article_id', $rouleau->id)->first();
        $this->assertSame(Lot::INTERNE, $lot->type);
        $this->assertSame(40.0, $lot->stockTotal());

        // Le commercial le voit dans le catalogue, mais pas les matières premières
        $com = User::factory()->create(['role' => User::COMMERCIAL, 'username' => 'com']);
        Sanctum::actingAs($com);
        $refs = array_column($this->getJson('/api/ref/articles')->json(), 'reference');
        $this->assertContains('NEG-ROUL', $refs);
        $this->assertNotContains('MP-RES', $refs);

        // Vente : commande puis BL depuis le lot acheté
        Sanctum::actingAs($this->admin);
        $client = Client::create(['uuid' => (string) Str::uuid(), 'code' => 'C1', 'nom' => 'Quincaillerie']);
        $cmd = $this->postJson('/api/commandes', ['client_id' => $client->id, 'lignes' => [['article_id' => $rouleau->id, 'format_id' => $unite->id, 'quantite' => 12]]])->assertCreated()->json();
        $this->assertEquals(5400, $cmd['total_ttc']);
        $sugg = $this->getJson("/api/stock/suggestions?article_id={$rouleau->id}&format_id={$unite->id}&quantite=12")->json();
        $this->assertSame($lot->id, $sugg[0]['lot_id']);
        $this->postJson("/api/commandes/{$cmd['id']}/preparer", ['lignes' => [
            ['commande_ligne_id' => $cmd['lignes'][0]['id'], 'lot_id' => $lot->id, 'emplacement_id' => $this->a1->id, 'quantite' => 12],
        ]])->assertCreated();
        $this->assertSame(28.0, $lot->fresh()->stockTotal());

        // Traçabilité : le lot de négoce garde son fournisseur
        $amont = $this->getJson("/api/lots/{$lot->id}/amont")->json('origines_fournisseur');
        $this->assertSame('Chimie SARL', $amont[0]['fournisseur']);
    }
}
