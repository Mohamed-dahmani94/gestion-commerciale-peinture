<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référentiel : utilisateurs (rôles), dépôts, emplacements, produits, couleurs,
 * articles, formats, emballages (composants), fournisseurs, clients, tarifs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('username')->nullable()->unique()->after('name');
            $table->string('telephone')->nullable()->after('email');
            // admin | commercial | ouvrier | livreur
            $table->string('role')->default('ouvrier')->after('telephone');
            $table->string('locale', 2)->default('fr')->after('role');
            $table->boolean('actif')->default(true)->after('locale');
        });

        // Paramètres propres à chaque commercial (fixés par l'administrateur).
        Schema::create('commercial_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('peut_creer_client')->default(false);
            $table->decimal('remise_max_pct', 5, 2)->default(0);
            $table->boolean('voit_stock')->default(true);
            $table->boolean('voit_credit')->default(true);
            $table->boolean('peut_depasser_plafond')->default(false);
            $table->boolean('voit_tous_clients')->default(false);
            $table->timestamps();
        });

        Schema::create('depots', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('nom');
            $table->string('adresse')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('emplacements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('depot_id')->constrained();
            $table->string('code');
            $table->string('libelle')->nullable();
            // stockage | quarantaine | rebut
            $table->string('type')->default('stockage');
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['depot_id', 'code']);
        });

        Schema::create('produits', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('nom_fr');
            $table->string('nom_ar')->nullable();
            // kg par litre, pour convertir les réceptions en litres
            $table->decimal('densite', 8, 4)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('couleurs', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('nom_fr');
            $table->string('nom_ar')->nullable();
            $table->string('hex', 7)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        // Article = produit + couleur
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produit_id')->constrained();
            $table->foreignId('couleur_id')->constrained();
            $table->string('reference')->unique();
            $table->decimal('seuil_alerte_kg', 12, 3)->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['produit_id', 'couleur_id']);
        });

        // Formats de conditionnement : 500g, 1kg, 15kg, 20kg, 25kg, libre (poids_kg null)
        Schema::create('formats', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('libelle');
            $table->decimal('poids_kg', 10, 3)->nullable();
            $table->unsignedInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        // Emballages et consommables : bidons vides, couvercles, étiquettes...
        Schema::create('composants', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('nom');
            $table->string('unite')->default('pièce');
            $table->decimal('seuil_alerte', 12, 3)->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        // Nomenclature : ce qu'un bidon d'un format consomme
        Schema::create('format_composants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('format_id')->constrained()->cascadeOnDelete();
            $table->foreignId('composant_id')->constrained();
            $table->decimal('quantite', 10, 3)->default(1);
            $table->unique(['format_id', 'composant_id']);
        });

        Schema::create('fournisseurs', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('raison_sociale');
            $table->string('telephone')->nullable();
            $table->string('adresse')->nullable();
            $table->string('nif')->nullable();
            $table->string('rc')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // créé hors-ligne : identifiant du téléphone
            $table->string('code')->unique();
            $table->string('nom');
            $table->string('telephone')->nullable();
            $table->string('adresse')->nullable();
            $table->string('wilaya')->nullable();
            $table->string('nif')->nullable();
            $table->string('nis')->nullable();
            $table->string('rc')->nullable();
            $table->string('ai')->nullable();
            $table->decimal('plafond_credit', 14, 2)->default(0); // 0 = pas de plafond
            $table->foreignId('commercial_id')->nullable()->constrained('users');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        // Prix de base (client_id null) et prix spécial par client, TTC, par article + format.
        // Pour le format libre, le prix est au kg.
        Schema::create('tarifs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->constrained();
            $table->foreignId('format_id')->constrained();
            $table->decimal('prix_ttc', 14, 2);
            $table->timestamps();
            $table->unique(['client_id', 'article_id', 'format_id']);
        });

        // Numérotation continue des documents (BR, BL, RT, FA...)
        Schema::create('sequences', function (Blueprint $table) {
            $table->id();
            $table->string('cle')->unique();
            $table->unsignedBigInteger('dernier')->default(0);
            $table->timestamps();
        });

        // Journal : qui a fait quoi et quand
        Schema::create('journal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('action');
            $table->string('objet_type')->nullable();
            $table->unsignedBigInteger('objet_id')->nullable();
            $table->json('donnees')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['objet_type', 'objet_id']);
        });
    }

    public function down(): void
    {
        foreach (['journal', 'sequences', 'tarifs', 'clients', 'fournisseurs', 'format_composants',
            'composants', 'formats', 'articles', 'couleurs', 'produits', 'emplacements', 'depots',
            'commercial_settings'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'telephone', 'role', 'locale', 'actif']);
        });
    }
};
