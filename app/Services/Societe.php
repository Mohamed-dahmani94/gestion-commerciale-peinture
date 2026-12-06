<?php

namespace App\Services;

use App\Models\Parametre;
use Illuminate\Support\Facades\Cache;

/**
 * Informations de l'entreprise imprimées sur tous les documents (BL, factures, étiquettes).
 * Saisies par l'administrateur ; les valeurs du .env servent seulement de valeurs initiales.
 */
class Societe
{
    public const CHAMPS = [
        'nom', 'nom_ar', 'activite', 'activite_ar', 'adresse', 'adresse_ar', 'telephone', 'email',
        'nif', 'nis', 'rc', 'ai', 'banque', 'rib', 'pied_de_page', 'logo',
    ];

    private const CLE = 'societe';

    public static function get(): array
    {
        return Cache::rememberForever(self::CLE, function () {
            $enregistre = json_decode((string) Parametre::where('cle', self::CLE)->value('valeur'), true) ?: [];
            $defauts = array_fill_keys(self::CHAMPS, null);
            foreach (config('gestion.societe') as $k => $v) {
                $defauts[$k] = $v ?: null;
            }

            return array_merge($defauts, array_intersect_key($enregistre, $defauts));
        });
    }

    public static function enregistrer(array $data): array
    {
        $valeurs = array_merge(self::get(), array_intersect_key($data, array_flip(self::CHAMPS)));
        Parametre::updateOrCreate(['cle' => self::CLE], ['valeur' => json_encode($valeurs, JSON_UNESCAPED_UNICODE)]);
        Cache::forget(self::CLE);

        return self::get();
    }
}
