<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Réunion du 15/12/2026, étape 4 :
 *  - users.tableau_bord : cartes choisies, ordre et taille, par utilisateur (note 22)
 *  - categories_tiers : catégories de clients et de fournisseurs avec leurs règles (note 23)
 *  - clients / fournisseurs.categorie_id : catégorie attribuée (par les règles ou à la main)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('tableau_bord')->nullable();
        });

        Schema::create('categories_tiers', function (Blueprint $table) {
            $table->id();
            $table->string('type', 12); // client | fournisseur
            $table->string('nom', 60);
            $table->string('nom_ar', 60)->nullable();
            $table->string('couleur', 7)->default('#64748b');
            $table->unsignedInteger('ordre')->default(0); // la première catégorie dont toutes les règles sont vraies l'emporte
            $table->json('regles')->nullable(); // [{critere, operateur, valeur}]
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        foreach (['clients', 'fournisseurs'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->foreignId('categorie_id')->nullable()->constrained('categories_tiers')->nullOnDelete();
                $table->boolean('categorie_manuelle')->default(false);
                $table->timestamp('categorie_calculee_le')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['clients', 'fournisseurs'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropConstrainedForeignId('categorie_id');
                $table->dropColumn(['categorie_manuelle', 'categorie_calculee_le']);
            });
        }
        Schema::dropIfExists('categories_tiers');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('tableau_bord'));
    }
};
