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

        // Comptes créés une seule fois : un mot de passe changé depuis l'application n'est jamais remis à zéro.
        $u = fn ($login, $nom, $role) => User::firstOrCreate(['username' => $login], ['name' => $nom, 'role' => $role, 'password' => env('DEMO_PASSWORD') ?: 'demo1234', 'locale' => 'fr', 'actif' => true]);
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
        // Fabrication et négoce (une seule fois)
        if (! \App\Models\Recette::exists()) {
            $this->fabricationDemo($admin, $articles);
        }
        // Exemples des écrans ajoutés depuis (chaque bloc une seule fois)
        $this->complementsDemo($admin, $com, $vin, $gly, $articles);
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

    /** Matières premières, recettes, une fabrication et deux articles de négoce. */
    private function fabricationDemo(User $admin, array $articles): void
    {
        $matiere = fn ($code, $fr, $ar, $densite = null) => Article::firstOrCreate(['reference' => "MP-{$code}"], [
            'produit_id' => Produit::firstOrCreate(['code' => $code], ['nom_fr' => $fr, 'nom_ar' => $ar, 'densite' => $densite])->id, 'nature' => 'matiere', 'seuil_alerte_kg' => 100,
        ]);
        $resine = $matiere('RES', 'Résine acrylique', 'راتنج أكريليك', 1.05);
        $tio2 = $matiere('TIO2', 'Dioxyde de titane', 'ثاني أكسيد التيتانيوم');
        $caco3 = $matiere('CACO3', 'Carbonate de calcium', 'كربونات الكالسيوم');

        $unite = Format::firstOrCreate(['code' => 'U'], ['libelle' => 'Unité', 'poids_kg' => 1, 'ordre' => 99]);
        $negoce = fn ($code, $fr, $ar, $prix) => tap(Article::firstOrCreate(['reference' => "NEG-{$code}"], [
            'produit_id' => Produit::firstOrCreate(['code' => $code], ['nom_fr' => $fr, 'nom_ar' => $ar])->id, 'nature' => 'negoce',
        ]), fn ($a) => Tarif::firstOrCreate(['client_id' => null, 'article_id' => $a->id, 'format_id' => $unite->id], ['prix_ttc' => $prix]));
        $rouleau = $negoce('ROUL22', 'Rouleau 22 cm', 'رولو 22 سم', 650);
        $pinceau = $negoce('PINC50', 'Pinceau 50 mm', 'فرشاة 50 مم', 280);

        $r1 = \App\Models\Recette::create(['article_id' => $articles[0]->id, 'nom' => 'Vinylique blanc pur', 'quantite_base_kg' => 100, 'notes' => 'Résine, puis TiO2 sous agitation, puis carbonate. Mélange 20 min.']);
        foreach ([[$resine, 35], [$tio2, 20], [$caco3, 45]] as $i => [$a, $kg]) {
            $r1->lignes()->create(['article_id' => $a->id, 'quantite_kg' => $kg, 'ordre' => $i]);
        }
        $r2 = \App\Models\Recette::create(['article_id' => $articles[2]->id, 'nom' => 'Vinylique ivoire clair', 'quantite_base_kg' => 100]);
        foreach ([[$resine, 35], [$tio2, 15], [$caco3, 50]] as $i => [$a, $kg]) {
            $r2->lignes()->create(['article_id' => $a->id, 'quantite_kg' => $kg, 'ordre' => $i]);
        }

        auth()->login($admin);
        $fourn = Fournisseur::firstOrCreate(['code' => 'F002'], ['raison_sociale' => 'Chimie Industrielle Algérie', 'telephone' => '0770 00 00 00']);
        $vrac = Emplacement::where('code', 'VRAC')->first();
        $a1 = Emplacement::where('code', 'A1')->first();
        app(ReceptionService::class)->creer([
            'fournisseur_id' => $fourn->id, 'depot_id' => $vrac->depot_id, 'date' => now()->subDays(6)->toDateString(), 'reference_fournisseur' => 'FC-2291',
            'lignes' => [
                ['type' => 'vrac', 'article_id' => $resine->id, 'numero_lot_fournisseur' => 'RA-5521', 'dlu' => now()->addMonths(9)->toDateString(), 'conditionnement_fournisseur' => 'Fût', 'nb_colis' => 3, 'quantite' => 600, 'unite' => 'kg', 'prix_unitaire' => 320, 'emplacement_id' => $vrac->id],
                ['type' => 'vrac', 'article_id' => $tio2->id, 'numero_lot_fournisseur' => 'TI-0907', 'dlu' => now()->addYears(2)->toDateString(), 'conditionnement_fournisseur' => 'Sac', 'nb_colis' => 14, 'quantite' => 350, 'unite' => 'kg', 'prix_unitaire' => 610, 'emplacement_id' => $vrac->id],
                ['type' => 'vrac', 'article_id' => $caco3->id, 'numero_lot_fournisseur' => 'CC-1184', 'conditionnement_fournisseur' => 'Sac', 'nb_colis' => 30, 'quantite' => 750, 'unite' => 'kg', 'prix_unitaire' => 28, 'emplacement_id' => $vrac->id],
            ],
        ]);
        app(ReceptionService::class)->creer([
            'fournisseur_id' => $fourn->id, 'depot_id' => $a1->depot_id, 'date' => now()->subDays(5)->toDateString(), 'reference_fournisseur' => 'FC-2302',
            'lignes' => [
                ['type' => 'negoce', 'article_id' => $rouleau->id, 'format_id' => $unite->id, 'quantite' => 60, 'prix_unitaire' => 380, 'emplacement_id' => $a1->id],
                ['type' => 'negoce', 'article_id' => $pinceau->id, 'format_id' => $unite->id, 'quantite' => 120, 'prix_unitaire' => 140, 'emplacement_id' => $a1->id],
            ],
        ]);

        // Un ordre de fabrication de 400 kg selon la recette 1
        $svc = app(\App\Services\FabricationService::class);
        $conso = collect($svc->besoins($r1, 400)['lignes'])->flatMap(fn ($l) => collect($l['lots'])->filter(fn ($x) => $x['propose'] > 0)
            ->map(fn ($x) => ['lot_id' => $x['lot_id'], 'emplacement_id' => $x['emplacement_id'], 'quantite_kg' => $x['propose']]))->values()->all();
        $svc->fabriquer(['article_id' => $articles[0]->id, 'recette_id' => $r1->id, 'date' => now()->subDays(2)->toDateString(), 'quantite_prevue_kg' => 400,
            'quantite_produite_kg' => 394, 'emplacement_id' => $vrac->id, 'notes' => 'Perte au nettoyage de la cuve', 'consommations' => $conso]);
        auth()->logout();
    }

    /**
     * Un exemple de chaque fonction ajoutée depuis la première démo, pour que les testeurs les voient sans rien paramétrer :
     * colisage et formats prévus, emplacements fixes, catégories de clients, programme de fabrication,
     * lot proche de sa DLU (alertes) et retour client à réceptionner.
     */
    private function complementsDemo(User $admin, User $com, Produit $vin, Produit $gly, array $articles): void
    {
        $format = fn ($code) => Format::where('code', $code)->value('id');

        if (! \App\Models\Colisage::exists()) {
            $carton = \App\Models\Colisage::create(['format_id' => $format('1KG'), 'libelle' => 'Carton de 12', 'libelle_ar' => 'كرتونة 12', 'unites' => 12]);
            foreach ([$vin, $gly] as $p) {
                foreach (['1KG', '15KG', '20KG', '25KG', 'LIBRE'] as $f) {
                    \App\Models\ProduitFormat::firstOrCreate(['produit_id' => $p->id, 'format_id' => $format($f)], ['colisage_id' => $f === '1KG' ? $carton->id : null]);
                }
            }
        }

        if (! \App\Models\EmplacementDefaut::exists()) {
            $vrac = Emplacement::where('code', 'VRAC')->first();
            $a1 = Emplacement::where('code', 'A1')->first();
            if ($vrac && $a1) {
                \App\Models\EmplacementDefaut::create(['article_id' => $articles[0]->id, 'format_id' => null, 'depot_id' => $vrac->depot_id, 'emplacement_id' => $vrac->id]);
                \App\Models\EmplacementDefaut::create(['article_id' => $articles[0]->id, 'format_id' => $format('25KG'), 'depot_id' => $a1->depot_id, 'emplacement_id' => $a1->id]);
            }
        }

        if (! \App\Models\CategorieTiers::exists()) {
            \App\Models\CategorieTiers::create(['type' => 'client', 'nom' => 'À relancer', 'nom_ar' => 'للتذكير', 'couleur' => '#dc2626', 'ordre' => 1,
                'regles' => [['critere' => 'solde', 'operateur' => '>', 'valeur' => 0], ['critere' => 'jours_sans_reglement', 'operateur' => '>=', 'valeur' => 10]]]);
            \App\Models\CategorieTiers::create(['type' => 'client', 'nom' => 'Gros client', 'nom_ar' => 'زبون كبير', 'couleur' => '#16a34a', 'ordre' => 2,
                'regles' => [['critere' => 'ca_12m', 'operateur' => '>=', 'valeur' => 370000]]]);
            \App\Models\CategorieTiers::create(['type' => 'fournisseur', 'nom' => 'Fournisseur principal', 'nom_ar' => 'مورد رئيسي', 'couleur' => '#2563eb', 'ordre' => 1,
                'regles' => [['critere' => 'achats_12m', 'operateur' => '>=', 'valeur' => 100000]]]);
            $classes = app(\App\Services\ClassificationService::class);
            $classes->recalculer('client');
            $classes->recalculer('fournisseur');
        }

        $recette = \App\Models\Recette::where('article_id', $articles[2]->id)->first();
        if ($recette && ! \App\Models\PlanFabrication::exists()) {
            \App\Models\PlanFabrication::create(['numero' => app(\App\Services\Numerotation::class)->document('PF'), 'article_id' => $articles[2]->id, 'recette_id' => $recette->id,
                'date_prevue' => now()->addDays(2)->toDateString(), 'quantite_kg' => 300, 'statut' => \App\Models\PlanFabrication::PREVUE, 'user_id' => $admin->id,
                'notes' => 'Exemple de démonstration']);
        }

        auth()->login($admin);
        // Un lot de vrac qui arrive bientôt à sa DLU : visible dans les alertes
        if (! \App\Models\Lot::where('numero_lot_fournisseur', 'DEMO-DLU-PROCHE')->exists()) {
            $vrac = Emplacement::where('code', 'VRAC')->first();
            $fourn = Fournisseur::where('code', 'F001')->first();
            if ($vrac && $fourn) {
                app(ReceptionService::class)->creer([
                    'fournisseur_id' => $fourn->id, 'depot_id' => $vrac->depot_id, 'date' => now()->subDays(1)->toDateString(), 'reference_fournisseur' => 'BL-F-DEMO',
                    'lignes' => [['type' => 'vrac', 'article_id' => $articles[5]->id, 'numero_lot_fournisseur' => 'DEMO-DLU-PROCHE', 'dlu' => now()->addDays(20)->toDateString(),
                        'quantite' => 120, 'unite' => 'kg', 'prix_unitaire' => 300, 'emplacement_id' => $vrac->id]],
                ]);
            }
        }
        // Un retour déclaré par le commercial, que l'ouvrier peut réceptionner
        if (! \App\Models\Retour::exists()) {
            $ligne = \App\Models\BlLigne::whereHas('bonLivraison', fn ($q) => $q->where('statut', 'livre')->whereHas('client', fn ($c) => $c->where('commercial_id', $com->id)))
                ->whereNotNull('lot_id')->latest('id')->first();
            if ($ligne) {
                app(\App\Services\RetourService::class)->declarer(['uuid' => (string) Str::uuid(), 'client_id' => $ligne->bonLivraison->client_id,
                    'bon_livraison_id' => $ligne->bon_livraison_id, 'motif' => 'Bidon abîmé (exemple de démonstration)',
                    'lignes' => [['lot_id' => $ligne->lot_id, 'quantite' => 1, 'bl_ligne_id' => $ligne->id]]], $com);
            }
        }
        auth()->logout();
    }
}
