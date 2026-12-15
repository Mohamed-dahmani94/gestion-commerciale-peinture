<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Réunion du 15/12/2026, étape 3 :
 *  - colisages : regroupement d'un format en colis (carton de 12 bidons de 1 kg…), note 8
 *  - produit_formats : formats prévus pour chaque produit, avec leur colisage, note 9
 *  - emplacements_defaut : emplacement fixe d'un article (et format) dans chaque dépôt, note 2
 *  - plans_fabrication : programme de fabrication de la semaine ou du mois, note 7
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('colisages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('format_id')->constrained();
            $table->string('libelle', 40);
            $table->string('libelle_ar', 40)->nullable();
            $table->unsignedInteger('unites');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('produit_formats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('format_id')->constrained();
            $table->foreignId('colisage_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['produit_id', 'format_id']);
        });

        Schema::create('emplacements_defaut', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('format_id')->nullable()->constrained();
            $table->foreignId('depot_id')->constrained();
            $table->foreignId('emplacement_id')->constrained();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->index(['article_id', 'depot_id']);
        });

        Schema::create('plans_fabrication', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->unique();
            $table->foreignId('article_id')->constrained();
            $table->foreignId('recette_id')->nullable()->constrained();
            $table->date('date_prevue');
            $table->decimal('quantite_kg', 14, 3);
            // prevue | en_cours | terminee | annulee
            $table->string('statut')->default('prevue');
            $table->foreignId('fabrication_id')->nullable()->constrained();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
            $table->index('date_prevue');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans_fabrication');
        Schema::dropIfExists('emplacements_defaut');
        Schema::dropIfExists('produit_formats');
        Schema::dropIfExists('colisages');
    }
};
