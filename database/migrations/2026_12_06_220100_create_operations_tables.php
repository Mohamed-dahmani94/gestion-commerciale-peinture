<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opérations : réceptions, lots, conditionnement, stock, commandes, BL, retours, règlements.
 *
 * Traçabilité : un lot "fournisseur" naît d'une ligne de réception (vrac, en kg).
 * Un lot "interne" naît d'un conditionnement (un lot par format, en unités).
 * lot_origines relie chaque lot interne à ses lots sources, avec les kg utilisés.
 * Chaque ligne de BL porte obligatoirement un lot interne.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receptions', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->unique();
            $table->foreignId('fournisseur_id')->constrained();
            $table->foreignId('depot_id')->constrained();
            $table->date('date');
            $table->string('reference_fournisseur')->nullable(); // n° BL / facture fournisseur
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('lots', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->unique();
            // fournisseur (vrac, quantités en kg) | interne (bidons, quantités en unités)
            $table->string('type');
            $table->foreignId('article_id')->constrained();
            $table->foreignId('format_id')->nullable()->constrained();
            $table->decimal('poids_unitaire_kg', 10, 3)->nullable();
            $table->foreignId('fournisseur_id')->nullable()->constrained();
            $table->string('numero_lot_fournisseur')->nullable();
            $table->unsignedBigInteger('reception_ligne_id')->nullable();
            $table->unsignedBigInteger('conditionnement_id')->nullable();
            $table->date('date_fabrication')->nullable();
            $table->date('dlu')->nullable();
            $table->decimal('quantite_initiale', 14, 3);
            // disponible | bloque
            $table->string('statut')->default('disponible');
            $table->text('motif_blocage')->nullable();
            $table->foreignId('bloque_par')->nullable()->constrained('users');
            $table->timestamp('bloque_le')->nullable();
            $table->timestamps();
            $table->index(['article_id', 'type', 'statut']);
        });

        Schema::create('reception_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reception_id')->constrained()->cascadeOnDelete();
            // vrac | composant
            $table->string('type');
            $table->foreignId('article_id')->nullable()->constrained();
            $table->foreignId('composant_id')->nullable()->constrained();
            $table->string('conditionnement_fournisseur')->nullable(); // fût, sac, cuve, carton...
            $table->unsignedInteger('nb_colis')->nullable();
            $table->decimal('quantite_saisie', 14, 3);
            $table->string('unite'); // kg | L | pièce
            $table->decimal('quantite', 14, 3); // en kg pour le vrac, en unités pour les composants
            $table->decimal('prix_unitaire', 14, 2)->nullable();
            $table->foreignId('lot_id')->nullable()->constrained();
            $table->foreignId('emplacement_id')->constrained();
            $table->string('certificat_path')->nullable();
            $table->timestamps();
        });

        Schema::create('conditionnements', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->unique();
            $table->foreignId('article_id')->constrained();
            $table->date('date');
            $table->decimal('quantite_consommee_kg', 14, 3);
            $table->decimal('quantite_conditionnee_kg', 14, 3);
            $table->decimal('perte_kg', 14, 3)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('conditionnement_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conditionnement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained();
            $table->foreignId('emplacement_id')->constrained();
            $table->decimal('quantite_kg', 14, 3);
        });

        Schema::create('lot_origines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_lot_id')->constrained('lots');
            $table->decimal('quantite_kg', 14, 3);
            $table->unique(['lot_id', 'source_lot_id']);
            $table->index('source_lot_id');
        });

        // Stock courant par (lot | composant) x emplacement
        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lot_id')->nullable()->constrained();
            $table->foreignId('composant_id')->nullable()->constrained();
            $table->foreignId('emplacement_id')->constrained();
            $table->decimal('quantite', 14, 3)->default(0);
            $table->timestamps();
            $table->unique(['lot_id', 'composant_id', 'emplacement_id']);
        });

        // Historique de tous les mouvements de stock
        Schema::create('mouvements', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->foreignId('lot_id')->nullable()->constrained();
            $table->foreignId('composant_id')->nullable()->constrained();
            $table->foreignId('emplacement_id')->constrained();
            $table->decimal('quantite', 14, 3); // + entrée, - sortie
            $table->string('document_type')->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('motif')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['document_type', 'document_id']);
            $table->index('lot_id');
        });

        Schema::create('commandes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // idempotence de la synchronisation hors-ligne
            $table->string('numero')->unique();
            $table->foreignId('client_id')->constrained();
            $table->foreignId('commercial_id')->nullable()->constrained('users');
            $table->date('date');
            // en_attente_validation | validee | preparee | livree | soldee | annulee
            $table->string('statut')->default('validee');
            $table->string('motif_attente')->nullable();
            $table->string('mode_livraison')->default('livraison'); // livraison | enlevement
            $table->boolean('a_facturer')->default(false);
            $table->decimal('total_ttc', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->boolean('saisie_hors_ligne')->default(false);
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('commande_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commande_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->constrained();
            $table->foreignId('format_id')->constrained();
            $table->decimal('poids_unitaire_kg', 10, 3);
            $table->unsignedInteger('quantite');
            $table->decimal('prix_unitaire_ttc', 14, 2);
            $table->decimal('remise_pct', 5, 2)->default(0);
            $table->decimal('montant_ttc', 14, 2);
        });

        Schema::create('bons_livraison', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->unique();
            $table->foreignId('commande_id')->nullable()->constrained();
            $table->foreignId('client_id')->constrained();
            $table->date('date');
            // prepare | livre | annule
            $table->string('statut')->default('prepare');
            $table->string('mode_livraison')->default('livraison');
            $table->boolean('a_facturer')->default(false);
            $table->unsignedBigInteger('facture_id')->nullable();
            $table->foreignId('livreur_id')->nullable()->constrained('users');
            $table->timestamp('livre_le')->nullable();
            $table->foreignId('livraison_confirmee_par')->nullable()->constrained('users');
            $table->string('signature_path')->nullable();
            $table->string('photo_path')->nullable();
            $table->decimal('total_ttc', 14, 2)->default(0);
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('bl_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bon_livraison_id')->constrained('bons_livraison')->cascadeOnDelete();
            $table->foreignId('commande_ligne_id')->nullable()->constrained('commande_lignes');
            $table->foreignId('article_id')->constrained();
            $table->foreignId('format_id')->constrained();
            $table->foreignId('lot_id')->constrained();
            $table->foreignId('emplacement_id')->constrained();
            $table->decimal('poids_unitaire_kg', 10, 3);
            $table->unsignedInteger('quantite');
            $table->decimal('prix_unitaire_ttc', 14, 2);
            $table->decimal('remise_pct', 5, 2)->default(0);
            $table->decimal('montant_ttc', 14, 2);
            $table->index('lot_id');
        });

        Schema::create('retours', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('numero')->unique();
            $table->foreignId('client_id')->constrained();
            $table->foreignId('bon_livraison_id')->nullable()->constrained('bons_livraison');
            $table->date('date');
            // declare (saisi chez le client) | recu (arrivé en quarantaine) | traite (décision prise)
            $table->string('statut')->default('declare');
            $table->text('motif')->nullable();
            $table->decimal('montant_ttc', 14, 2)->default(0);
            // avoir (déduit du crédit) | especes (remboursé)
            $table->string('mode_remboursement')->nullable();
            $table->boolean('saisie_hors_ligne')->default(false);
            $table->foreignId('user_id')->constrained();
            $table->foreignId('recu_par')->nullable()->constrained('users');
            $table->timestamp('recu_le')->nullable();
            $table->timestamps();
        });

        Schema::create('retour_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retour_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bl_ligne_id')->nullable()->constrained('bl_lignes');
            $table->foreignId('lot_id')->constrained();
            $table->unsignedInteger('quantite');
            $table->decimal('prix_unitaire_ttc', 14, 2);
            $table->decimal('montant_ttc', 14, 2);
            // en_attente | remis_en_stock | rebut
            $table->string('decision')->default('en_attente');
            $table->foreignId('emplacement_id')->nullable()->constrained(); // quarantaine puis destination
            $table->foreignId('decide_par')->nullable()->constrained('users');
            $table->timestamp('decide_le')->nullable();
            $table->index('lot_id');
        });

        // Règlements clients (espèces, chèque, virement) et remboursements de retours
        Schema::create('reglements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('numero')->unique();
            $table->foreignId('client_id')->constrained();
            $table->date('date');
            $table->string('mode'); // especes | cheque | virement
            // + encaissement du client ; - remboursement au client
            $table->decimal('montant', 14, 2);
            $table->string('cheque_numero')->nullable();
            $table->string('cheque_banque')->nullable();
            $table->date('cheque_echeance')->nullable();
            $table->foreignId('retour_id')->nullable()->constrained();
            $table->boolean('saisie_hors_ligne')->default(false);
            $table->foreignId('user_id')->constrained();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['reglements', 'retour_lignes', 'retours', 'bl_lignes', 'bons_livraison',
            'commande_lignes', 'commandes', 'mouvements', 'stocks', 'lot_origines',
            'conditionnement_sources', 'conditionnements', 'reception_lignes', 'lots', 'receptions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
