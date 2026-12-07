<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Trésorerie : comptes (caisses, portefeuille de chèques, banques), catégories de dépenses/recettes
 * et mouvements. Le solde d'un compte = solde initial + somme des mouvements non annulés.
 * Les achats fournisseurs sont valorisés sur la réception (montant_ttc).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receptions', function (Blueprint $table) {
            $table->decimal('montant_ttc', 14, 2)->default(0);
        });

        Schema::create('comptes_tresorerie', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('nom');
            $table->string('nom_ar')->nullable();
            $table->string('type'); // caisse | cheques | banque
            $table->string('usage')->nullable(); // compte par défaut du mode : especes | cheque | virement
            $table->foreignId('user_id')->nullable()->constrained(); // caisse d'un commercial / livreur
            $table->string('banque')->nullable();
            $table->string('rib')->nullable();
            $table->decimal('solde_initial', 14, 2)->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('categories_tresorerie', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('nom_ar')->nullable();
            $table->string('sens'); // entree | sortie
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('mouvements_tresorerie', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('numero')->unique();
            $table->foreignId('compte_id')->constrained('comptes_tresorerie');
            $table->date('date');
            $table->decimal('montant', 14, 2); // > 0 entrée, < 0 sortie
            // encaissement | remboursement | paiement_fournisseur | depense | recette | apport | retrait | virement | ajustement
            $table->string('type');
            $table->foreignId('categorie_id')->nullable()->constrained('categories_tresorerie');
            $table->foreignId('client_id')->nullable()->constrained();
            $table->foreignId('fournisseur_id')->nullable()->constrained();
            $table->foreignId('reglement_id')->nullable()->unique()->constrained();
            $table->uuid('transfert')->nullable()->index(); // relie les deux jambes d'un virement interne
            $table->string('mode')->nullable(); // especes | cheque | virement
            $table->string('reference')->nullable(); // n° de chèque, de virement, de facture...
            $table->string('libelle')->nullable();
            $table->boolean('annule')->default(false);
            $table->foreignId('annule_par')->nullable()->constrained('users');
            $table->timestamp('annule_le')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
            $table->index(['compte_id', 'date']);
            $table->index(['fournisseur_id', 'type']);
        });

        $now = now();

        // Montant des réceptions déjà saisies : quantité saisie × prix unitaire
        foreach (DB::table('reception_lignes')->whereNotNull('prix_unitaire')->get() as $l) {
            DB::table('receptions')->where('id', $l->reception_id)
                ->increment('montant_ttc', round((float) $l->quantite_saisie * (float) $l->prix_unitaire, 2));
        }

        // Comptes et catégories de départ (modifiables ensuite dans les paramètres)
        $comptes = [
            ['CAISSE', 'Caisse principale', 'الصندوق الرئيسي', 'caisse', 'especes'],
            ['CHEQUES', 'Chèques à encaisser', 'شيكات للتحصيل', 'cheques', 'cheque'],
            ['BANQUE', 'Banque', 'البنك', 'banque', 'virement'],
        ];
        foreach ($comptes as [$code, $nom, $ar, $type, $usage]) {
            DB::table('comptes_tresorerie')->insert(['code' => $code, 'nom' => $nom, 'nom_ar' => $ar, 'type' => $type, 'usage' => $usage, 'solde_initial' => 0, 'actif' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        $categories = [
            ['Salaires', 'الأجور', 'sortie'], ['Loyer', 'الكراء', 'sortie'], ['Électricité, eau, gaz', 'الكهرباء والماء والغاز', 'sortie'],
            ['Carburant et transport', 'الوقود والنقل', 'sortie'], ['Entretien et réparations', 'الصيانة والتصليح', 'sortie'],
            ['Fournitures et petits achats', 'لوازم ومشتريات صغيرة', 'sortie'], ['Impôts et taxes', 'الضرائب والرسوم', 'sortie'],
            ['Frais bancaires', 'مصاريف بنكية', 'sortie'], ['Dépenses diverses', 'مصاريف أخرى', 'sortie'],
            ['Recettes diverses', 'مداخيل أخرى', 'entree'],
        ];
        foreach ($categories as [$nom, $ar, $sens]) {
            DB::table('categories_tresorerie')->insert(['nom' => $nom, 'nom_ar' => $ar, 'sens' => $sens, 'actif' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        // Règlements clients déjà saisis : reportés dans la trésorerie
        $parMode = DB::table('comptes_tresorerie')->pluck('id', 'usage');
        $n = [];
        foreach (DB::table('reglements')->orderBy('date')->orderBy('id')->get() as $r) {
            $annee = substr((string) $r->date, 0, 4);
            $n[$annee] = ($n[$annee] ?? 0) + 1;
            DB::table('mouvements_tresorerie')->insert([
                'uuid' => (string) Str::uuid(), 'numero' => sprintf('TR-%s-%05d', $annee, $n[$annee]),
                'compte_id' => $parMode[$r->mode] ?? $parMode['especes'], 'date' => $r->date, 'montant' => $r->montant,
                'type' => $r->montant >= 0 ? 'encaissement' : 'remboursement', 'client_id' => $r->client_id, 'reglement_id' => $r->id,
                'mode' => $r->mode, 'reference' => $r->cheque_numero ?: $r->numero, 'libelle' => $r->numero,
                'user_id' => $r->user_id, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        foreach ($n as $annee => $dernier) {
            DB::table('sequences')->updateOrInsert(['cle' => "TR-{$annee}"], ['dernier' => $dernier, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mouvements_tresorerie');
        Schema::dropIfExists('categories_tresorerie');
        Schema::dropIfExists('comptes_tresorerie');
        Schema::table('receptions', fn (Blueprint $t) => $t->dropColumn('montant_ttc'));
    }
};
