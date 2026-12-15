<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Note 13 : la signature (petite image) est gardée en base, pas sur le disque du serveur
        Schema::table('bons_livraison', function (Blueprint $table) {
            $table->longText('signature_data')->nullable();
        });
        // Note 10 : prix du tarif gardé à côté du prix saisi, pour voir les écarts
        Schema::table('commande_lignes', function (Blueprint $table) {
            $table->decimal('prix_tarif_ttc', 14, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bons_livraison', fn (Blueprint $t) => $t->dropColumn('signature_data'));
        Schema::table('commande_lignes', fn (Blueprint $t) => $t->dropColumn('prix_tarif_ttc'));
    }
};
