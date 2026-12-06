<?php

return [
    // Informations imprimées sur les BL, étiquettes et factures (à remplir dans .env)
    'societe' => [
        'nom' => env('SOCIETE_NOM', env('APP_NAME', 'Gestion Peinture')),
        'activite' => env('SOCIETE_ACTIVITE', 'Conditionnement et vente de peintures'),
        'adresse' => env('SOCIETE_ADRESSE', ''),
        'telephone' => env('SOCIETE_TELEPHONE', ''),
        'nif' => env('SOCIETE_NIF', ''),
        'nis' => env('SOCIETE_NIS', ''),
        'rc' => env('SOCIETE_RC', ''),
        'ai' => env('SOCIETE_AI', ''),
    ],

    // TVA appliquée sur les factures (prix saisis TTC)
    'taux_tva' => 0.19,

    // Autoriser le stock d'emballages (bidons vides, couvercles...) à passer en négatif
    // lors du conditionnement, pour ne pas bloquer la production si l'inventaire
    // des emballages n'est pas encore à jour.
    'stock_emballage_negatif' => env('STOCK_EMBALLAGE_NEGATIF', true),

    // Alerte DLU : nombre de jours avant expiration
    'alerte_dlu_jours' => 30,
];
