<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Couleur;
use App\Models\Emplacement;
use App\Models\Fournisseur;
use App\Models\Produit;
use App\Models\User;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StockMouvementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_reception_apparait_dans_le_stock_vrac_et_les_mouvements(): void
    {
        $this->seed(ReferentielSeeder::class);
        Sanctum::actingAs(User::factory()->create(['role' => User::OUVRIER, 'username' => 'ouv']));
        $f = Fournisseur::create(['code' => 'F1', 'raison_sociale' => 'Résines SARL']);
        $article = Article::create(['produit_id' => Produit::create(['code' => 'V', 'nom_fr' => 'Vinylique'])->id, 'couleur_id' => Couleur::create(['code' => 'B', 'nom_fr' => 'Blanc'])->id, 'reference' => 'V-B']);
        $vrac = Emplacement::where('code', 'VRAC')->first();

        $rec = $this->postJson('/api/receptions', [
            'fournisseur_id' => $f->id, 'depot_id' => $vrac->depot_id, 'date' => now()->toDateString(),
            'lignes' => [['type' => 'vrac', 'article_id' => $article->id, 'numero_lot_fournisseur' => 'FX-77', 'quantite' => 250, 'unite' => 'kg', 'emplacement_id' => $vrac->id]],
        ])->assertCreated()->json();

        $stock = $this->getJson('/api/stock?type=fournisseur')->assertOk()->json();
        $this->assertCount(1, $stock);
        $this->assertEquals(250, $stock[0]['quantite']);

        $m = $this->getJson('/api/stock/mouvements?sens=entrees&categorie=vrac&q=FX-77')->assertOk()->json('data');
        $this->assertCount(1, $m);
        $this->assertSame('reception', $m[0]['type']);
        $this->assertSame($rec['numero'], $m[0]['document_numero']);
        $this->assertSame('Vinylique', $m[0]['lot']['article']['produit']['nom_fr']);

        $this->assertCount(0, $this->getJson('/api/stock/mouvements?sens=sorties')->json('data'));
        $this->assertCount(0, $this->getJson('/api/stock/mouvements?categorie=emballage')->json('data'));
    }
}
