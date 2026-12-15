<?php

return [
    // Valeurs initiales des informations société : ensuite, l'administrateur les modifie
    // dans l'application (page Entreprise), qui fait foi.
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

    // Alertes DLU (jours avant expiration) : « attention » sous le premier seuil, « urgent » sous le second.
    // Un lot périmé n'est plus proposé ni accepté en préparation de commande.
    'alerte_dlu_jours' => (int) env('ALERTE_DLU_JOURS', 90),
    'alerte_dlu_urgent_jours' => (int) env('ALERTE_DLU_URGENT_JOURS', 30),

    // Retours clients : réserver la remise en stock à l'administrateur
    // (sinon l'ouvrier peut décider remise en stock ou rebut).
    'retour_remise_stock_admin' => env('RETOUR_REMISE_STOCK_ADMIN', false),
];
