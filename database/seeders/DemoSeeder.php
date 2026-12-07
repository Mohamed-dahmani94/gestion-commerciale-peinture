<?php

namespace Database\Seeders;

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
use App\Services\ConditionnementService;
use App\Services\ReceptionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Données de démonstration (NE PAS lancer en production) :
 *   php artisan db:seed --class=DemoSeeder
 * Comptes : admin / commercial / ouvrier / livreur, mot de passe DEMO_PASSWORD (défaut "demo1234").
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferentielSeeder::class);

        $u = fn ($login, $nom, $role) => User::updateOrCreate(['username' => $login], ['name' => $nom, 'role' => $role, 'password' => env('DEMO_PASSWORD') ?: 'demo1234', 'locale' => 'fr', 'actif' => true]);
        $admin = $u('admin', 'Administrateur', User::ADMIN);
        $com = $u('commercial', 'Karim (commercial)', User::COMMERCIAL);
        $u('ouvrier', 'Sofiane (ouvrier)', User::OUVRIER);
        $liv = $u('livreur', 'Yacine (livreur)', User::LIVREUR);
        \App\Models\CompteTresorerie::firstOrCreate(['code' => 'CAISSE-YACINE'], ['nom' => 'Caisse Yacine (livreur)', 'nom_ar' => 'صندوق ياسين', 'type' => 'caisse', 'user_id' => $liv->id]);
        CommercialSetting::updateOrCreate(['user_id' => $com->id], ['peut_creer_client' => true, 'remise_max_pct' => 5, 'voit_stock' => true, 'voit_credit' => true]);

        $vin = Produit::firstOrCreate(['code' => 'VIN'], ['nom_fr' => 'Peinture vinylique', 'nom_ar' => 'طلاء فينيلي', 'densite' => 1.45]);
        $gly = Produit::firstOrCreate(['code' => 'GLY'], ['nom_fr' => 'Laque glycéro', 'nom_ar' => 'طلاء زيتي', 'densite' => 1.2]);
        $couleurs = [
            ['RAL9010', 'Blanc pur', 'أبيض', '#F1ECE1'],
            ['RAL1015', 'Ivoire clair', 'عاجي فاتح', '#E6D2B5'],
            ['RAL5015', 'Bleu ciel', 'أزرق سماوي', '#2271B3'],
        ];
        $articles = [];
        foreach ($couleurs as [$code, $fr, $ar, $hex]) {
            $c = Couleur::firstOrCreate(['code' => $code], ['nom_fr' => $fr, 'nom_ar' => $ar, 'hex' => $hex]);
            foreach ([$vin, $gly] as $p) {
                $articles[] = Article::firstOrCreate(['produit_id' => $p->id, 'couleur_id' => $c->id], ['reference' => "{$p->code}-{$code}", 'seuil_alerte_kg' => 200]);
            }
        }
        foreach ($articles as $a) {
            foreach (['1KG' => 260, '15KG' => 3300, '20KG' => 4300, '25KG' => 5200, 'LIBRE' => 215] as $f => $prix) {
                Tarif::firstOrCreate(['client_id' => null, 'article_id' => $a->id, 'format_id' => Format::where('code', $f)->value('id')], ['prix_ttc' => $prix]);
            }
        }

        $fourn = Fournisseur::firstOrCreate(['code' => 'F001'], ['raison_sociale' => 'Fournisseur Résines SARL', 'telephone' => '0550 00 00 00']);
        $clients = [
            ['C00001', 'Quincaillerie El Amel', 'Sétif', true], ['C00002', 'Droguerie Nour', 'Alger', true], ['C00003', 'Entreprise Bâtir', 'Oran', true],
            ['C00004', 'Déco Maison Benali', 'Blida', true], ['C00005', 'SARL Batimed', 'Béjaïa', false], ['C00006', 'Peintures du Sahel', 'Biskra', true],
            ['C00007', 'Quincaillerie Ennour', 'Tizi Ouzou', false], ['C00008', 'EURL Couleurs & Co', 'Constantine', true],
        ];
        foreach ($clients as [$code, $nom, $wilaya, $aCom]) {
            Client::firstOrCreate(['code' => $code], ['uuid' => (string) Str::uuid(), 'nom' => $nom, 'wilaya' => $wilaya, 'telephone' => '0661 00 00 0'.substr($code, -1), 'commercial_id' => $aCom ? $com->id : null, 'plafond_credit' => 2000000]);
        }

        // Historique de 3 mois pour les statistiques (une seule fois, tant qu'aucun BL n'existe)
        if (! \App\Models\BonLivraison::exists()) {
            \App\Models\CompteTresorerie::where('code', 'BANQUE')->where('solde_initial', 0)->update(['solde_initial' => 1500000]);
            $this->call(DemoHistoriqueSeeder::class);
        }
        if (\App\Models\Lot::exists()) {
            return;
        }
        auth()->login($admin);
        $vrac = Emplacement::where('code', 'VRAC')->first();
        $a1 = Emplacement::where('code', 'A1')->first();
        $rec = app(ReceptionService::class)->creer([
            'fournisseur_id' => $fourn->id, 'depot_id' => $vrac->depot_id, 'date' => now()->subDays(3)->toDateString(), 'reference_fournisseur' => 'BL-F-1029',
            'lignes' => [
                ['type' => 'vrac', 'article_id' => $articles[0]->id, 'numero_lot_fournisseur' => 'RS-24-118', 'dlu' => now()->addMonths(10)->toDateString(), 'conditionnement_fournisseur' => 'Fût', 'nb_colis' => 4, 'quantite' => 800, 'unite' => 'kg', 'emplacement_id' => $vrac->id],
                ['type' => 'vrac', 'article_id' => $articles[0]->id, 'numero_lot_fournisseur' => 'RS-24-131', 'dlu' => now()->addMonths(8)->toDateString(), 'conditionnement_fournisseur' => 'Cuve', 'nb_colis' => 1, 'quantite' => 300, 'unite' => 'L', 'emplacement_id' => $vrac->id],
                ['type' => 'vrac', 'article_id' => $articles[4]->id, 'numero_lot_fournisseur' => 'RS-24-140', 'dlu' => now()->addMonths(12)->toDateString(), 'conditionnement_fournisseur' => 'Fût', 'nb_colis' => 2, 'quantite' => 400, 'unite' => 'kg', 'emplacement_id' => $vrac->id],
            ],
        ]);
        foreach (['BID-25KG' => 300, 'BID-1KG' => 500, 'COU-25KG' => 300, 'COU-1KG' => 500, 'ETIQ' => 2000] as $code => $n) {
            app(\App\Services\StockService::class)->entrerComposant(\App\Models\Composant::where('code', $code)->value('id'), Emplacement::where('code', 'EMB')->value('id'), $n, 'inventaire');
        }
        $l = $rec->lignes;
        app(ConditionnementService::class)->executer([
            'article_id' => $articles[0]->id, 'date' => now()->subDays(1)->toDateString(),
            'sources' => [['lot_id' => $l[0]->lot_id, 'emplacement_id' => $vrac->id, 'quantite_kg' => 600], ['lot_id' => $l[1]->lot_id, 'emplacement_id' => $vrac->id, 'quantite_kg' => 52]],
            'sorties' => [
                ['format_id' => Format::where('code', '25KG')->value('id'), 'quantite' => 24, 'emplacement_id' => $a1->id],
                ['format_id' => Format::where('code', '1KG')->value('id'), 'quantite' => 50, 'emplacement_id' => $a1->id],
            ],
        ]);
        auth()->logout();
    }
}
