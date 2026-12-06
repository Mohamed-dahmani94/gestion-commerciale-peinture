<?php

return [
    // TVA appliquée sur les factures (prix saisis TTC)
    'taux_tva' => 0.19,

    // Autoriser le stock d'emballages (bidons vides, couvercles...) à passer en négatif
    // lors du conditionnement, pour ne pas bloquer la production si l'inventaire
    // des emballages n'est pas encore à jour.
    'stock_emballage_negatif' => env('STOCK_EMBALLAGE_NEGATIF', true),

    // Alerte DLU : nombre de jours avant expiration
    'alerte_dlu_jours' => 30,
];
