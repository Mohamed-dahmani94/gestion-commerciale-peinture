<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fabrication et négoce :
 *  - articles.nature : fini (peinture vendue) | matiere (matière première, non vendue) | negoce (acheté et revendu tel quel)
 *  - articles.couleur_id facultatif (une résine ou un pinceau n'a pas de couleur)
 *  - recettes (formules) : quantités de matières pour une quantité de base de produit fini
 *  - fabrications (ordres de fabrication) : consomment des lots de matières, créent un lot vrac « fabrication »
 *  - reception_lignes.format_id : ligne de négoce reçue directement en unités vendables
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->string('nature', 10)->default('fini')->after('reference');
            $table->foreignId('couleur_id')->nullable()->change();
        });

        Schema::create('recettes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained(); // produit fini obtenu
            $table->string('nom');
            $table->decimal('quantite_base_kg', 12, 3)->default(100);
            $table->text('notes')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('recette_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recette_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->constrained(); // matière première
            $table->decimal('quantite_kg', 12, 3);
            $table->unsignedInteger('ordre')->default(0);
        });

        Schema::create('fabrications', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->unique();
            $table->foreignId('recette_id')->nullable()->constrained();
            $table->foreignId('article_id')->constrained();
            $table->date('date');
            $table->decimal('quantite_prevue_kg', 14, 3)->nullable();
            $table->decimal('quantite_consommee_kg', 14, 3);
            $table->decimal('quantite_produite_kg', 14, 3);
            $table->foreignId('emplacement_id')->constrained();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->timestamps();
        });

        Schema::create('fabrication_consommations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fabrication_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained();
            $table->foreignId('emplacement_id')->constrained();
            $table->decimal('quantite_kg', 14, 3);
        });

        Schema::table('lots', function (Blueprint $table) {
            $table->unsignedBigInteger('fabrication_id')->nullable()->after('conditionnement_id');
        });

        Schema::table('reception_lignes', function (Blueprint $table) {
            $table->foreignId('format_id')->nullable()->constrained();
            $table->decimal('poids_unitaire_kg', 10, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reception_lignes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('format_id');
            $table->dropColumn('poids_unitaire_kg');
        });
        Schema::table('lots', fn (Blueprint $table) => $table->dropColumn('fabrication_id'));
        Schema::dropIfExists('fabrication_consommations');
        Schema::dropIfExists('fabrications');
        Schema::dropIfExists('recette_lignes');
        Schema::dropIfExists('recettes');
        Schema::table('articles', fn (Blueprint $table) => $table->dropColumn('nature'));
    }
};
