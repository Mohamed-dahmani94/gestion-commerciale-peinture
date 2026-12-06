<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\Format;
use App\Models\Tarif;

class TarifService
{
    /**
     * Prix TTC d'un bidon pour un client : prix spécial du client, sinon prix de base.
     * Format libre : le tarif est au kg, multiplié par le poids du bidon.
     */
    public function prix(int $clientId, int $articleId, Format $format, ?float $poidsLibre = null): float
    {
        $prix = Tarif::where('client_id', $clientId)->where('article_id', $articleId)->where('format_id', $format->id)->value('prix_ttc')
            ?? Tarif::whereNull('client_id')->where('article_id', $articleId)->where('format_id', $format->id)->value('prix_ttc');

        if ($prix === null) {
            throw new RegleMetier("Aucun prix défini pour cet article au format {$format->libelle}.");
        }

        return $format->estLibre() ? round((float) $prix * (float) $poidsLibre, 2) : (float) $prix;
    }
}
