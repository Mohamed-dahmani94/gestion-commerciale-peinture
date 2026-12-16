<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Facture client : regroupe des BL livrés « à facturer » d'un même client.
        // Les BL portent déjà la colonne facture_id.
        Schema::create('factures', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->unique();
            $table->foreignId('client_id')->constrained();
            $table->date('date');
            $table->decimal('taux_tva', 5, 4);
            $table->decimal('total_ht', 14, 2);
            $table->decimal('total_tva', 14, 2);
            $table->decimal('total_ttc', 14, 2);
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
            $table->index(['client_id', 'date']);
        });

        // Paiement fournisseur rattaché (facultativement) à une réception
        Schema::table('mouvements_tresorerie', function (Blueprint $table) {
            $table->foreignId('reception_id')->nullable()->after('fournisseur_id')->constrained('receptions');
        });
    }

    public function down(): void
    {
        Schema::table('mouvements_tresorerie', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reception_id');
        });
        Schema::dropIfExists('factures');
    }
};
