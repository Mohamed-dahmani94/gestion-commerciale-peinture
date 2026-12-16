<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\LotController;
use App\Http\Controllers\Api\ProductionController;
use App\Http\Controllers\Api\ReferentielController;
use App\Http\Controllers\Api\RetourController;
use App\Http\Controllers\Api\SocieteController;
use App\Http\Controllers\Api\StockController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VenteController;
use Illuminate\Support\Facades\Route;

/*
 * Rôles : admin (tout), commercial, ouvrier, livreur.
 * 'role:x,y' laisse passer x, y et toujours l'admin.
 */

// Identifiants numériques : une adresse comme /retours/abc donne « introuvable » (404) et non une erreur serveur
Route::patterns(array_fill_keys(['bl', 'client', 'commande', 'conditionnement', 'fabrication', 'facture', 'format', 'fournisseur', 'id', 'ligne',
    'lot', 'mouvement', 'plan', 'reception', 'recette', 'reglement', 'retour', 'user'], '[0-9]+'));

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', 'role:commercial,ouvrier,livreur'])->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::put('me/tableau-bord', [AuthController::class, 'tableauBord']);
    Route::post('logout', [AuthController::class, 'logout']);

    // Référentiel : lecture pour tous, écriture admin
    Route::get('ref/{ressource}', [ReferentielController::class, 'index']);
    Route::get('societe', [SocieteController::class, 'show']);
    Route::middleware('role')->group(function () {
        Route::put('societe', [SocieteController::class, 'update']);

        // Trésorerie, fournisseurs, soldes
        Route::get('tresorerie', [\App\Http\Controllers\Api\TresorerieController::class, 'index']);
        Route::get('tresorerie/mouvements', [\App\Http\Controllers\Api\TresorerieController::class, 'mouvements']);
        Route::get('tresorerie/rapport', [\App\Http\Controllers\Api\TresorerieController::class, 'rapport']);
        Route::get('fournisseurs/{fournisseur}/releve', [\App\Http\Controllers\Api\FournisseurController::class, 'releve']);
        Route::post('tresorerie/operations', [\App\Http\Controllers\Api\TresorerieController::class, 'operation']);
        Route::post('tresorerie/virements', [\App\Http\Controllers\Api\TresorerieController::class, 'virement']);
        Route::post('tresorerie/mouvements/{mouvement}/annuler', [\App\Http\Controllers\Api\TresorerieController::class, 'annuler']);
        Route::get('fournisseurs', [\App\Http\Controllers\Api\FournisseurController::class, 'index']);
        Route::post('fournisseurs', [\App\Http\Controllers\Api\FournisseurController::class, 'store']);
        Route::get('fournisseurs/{fournisseur}', [\App\Http\Controllers\Api\FournisseurController::class, 'show']);
        Route::put('fournisseurs/{fournisseur}', [\App\Http\Controllers\Api\FournisseurController::class, 'update']);
        Route::put('receptions/{reception}/montant', [\App\Http\Controllers\Api\FournisseurController::class, 'montantReception']);
        Route::post('recettes', [\App\Http\Controllers\Api\FabricationController::class, 'enregistrerRecette']);
        Route::put('recettes/{recette}', [\App\Http\Controllers\Api\FabricationController::class, 'enregistrerRecette']);
        Route::get('soldes', [\App\Http\Controllers\Api\SoldeController::class, 'index']);
        Route::get('classification/criteres', [\App\Http\Controllers\Api\ClassificationController::class, 'criteres']);
        Route::post('classification/recalculer', [\App\Http\Controllers\Api\ClassificationController::class, 'recalculer']);
        Route::put('classification/{type}/{id}', [\App\Http\Controllers\Api\ClassificationController::class, 'affecter'])->whereNumber('id');
        Route::get('factures', [\App\Http\Controllers\Api\FactureController::class, 'index']);
        Route::get('factures/a-facturer', [\App\Http\Controllers\Api\FactureController::class, 'aFacturer']);
        Route::get('factures/{facture}', [\App\Http\Controllers\Api\FactureController::class, 'show']);
        Route::post('factures', [\App\Http\Controllers\Api\FactureController::class, 'store']);
        Route::post('ref/{ressource}', [ReferentielController::class, 'store']);
        Route::put('ref/{ressource}/{id}', [ReferentielController::class, 'update']);
        Route::put('formats/{format}/nomenclature', [ReferentielController::class, 'nomenclature']);

        Route::get('utilisateurs', [UserController::class, 'index']);
        Route::post('utilisateurs', [UserController::class, 'store']);
        Route::put('utilisateurs/{user}', [UserController::class, 'update']);
        Route::put('clients/{client}/tarifs', [ClientController::class, 'tarifs']);
        Route::get('tarifs', [ClientController::class, 'grilleTarifs']);
        Route::put('tarifs', [ClientController::class, 'tarifsBase']);

        Route::post('commandes/{commande}/valider', [VenteController::class, 'validerCommandeAdmin']);
        Route::post('lots/{lot}/debloquer', [LotController::class, 'debloquer']);
        Route::post('stock/inventaire', [StockController::class, 'inventaire']);
    });
    Route::get('utilisateurs/role/{role}', [UserController::class, 'parRole']);

    // Clients
    Route::get('clients', [ClientController::class, 'index']);
    Route::post('clients', [ClientController::class, 'store'])->middleware('role:commercial');
    Route::put('clients/{client}', [ClientController::class, 'update'])->middleware('role:commercial');
    Route::get('clients/{client}', [ClientController::class, 'show']);
    Route::get('clients/{client}/compte', [ClientController::class, 'compte']);
    Route::get('clients/{client}/releve', [ClientController::class, 'releve']);

    // Usine : réception, conditionnement, stock, lots
    Route::middleware('role:ouvrier')->group(function () {
        Route::get('receptions', [ProductionController::class, 'receptions']);
        Route::get('receptions/{reception}', [ProductionController::class, 'reception']);
        Route::post('receptions', [ProductionController::class, 'creerReception']);
        Route::get('conditionnements', [ProductionController::class, 'conditionnements']);
        Route::get('conditionnements/{conditionnement}', [ProductionController::class, 'conditionnement']);
        Route::post('conditionnements', [ProductionController::class, 'conditionner']);

        Route::get('stock', [StockController::class, 'index']);
        Route::get('stock/alertes', [StockController::class, 'alertes']);
        Route::get('stock/mouvements', [StockController::class, 'mouvements']);
        Route::post('stock/transferts', [StockController::class, 'transfert']);
        Route::get('stock/suggestions', [StockController::class, 'suggestions']);

        Route::post('commandes/{commande}/preparer', [VenteController::class, 'preparer']);
        Route::post('bons-livraison/{bl}/annuler', [VenteController::class, 'annulerBl']);

        Route::get('recettes', [\App\Http\Controllers\Api\FabricationController::class, 'recettes']);
        Route::get('fabrications', [\App\Http\Controllers\Api\FabricationController::class, 'index']);
        Route::get('fabrications/besoins', [\App\Http\Controllers\Api\FabricationController::class, 'besoins']);
        Route::get('fabrications/lots-matiere', [\App\Http\Controllers\Api\FabricationController::class, 'lotsMatiere']);
        Route::get('fabrications/{fabrication}', [\App\Http\Controllers\Api\FabricationController::class, 'show']);
        Route::post('fabrications', [\App\Http\Controllers\Api\FabricationController::class, 'store']);
        Route::get('plans-fabrication', [\App\Http\Controllers\Api\PlanFabricationController::class, 'index']);
        Route::post('plans-fabrication', [\App\Http\Controllers\Api\PlanFabricationController::class, 'store']);
        Route::put('plans-fabrication/{plan}', [\App\Http\Controllers\Api\PlanFabricationController::class, 'update']);

        Route::post('retours/{retour}/receptionner', [RetourController::class, 'receptionner']);
        Route::post('retour-lignes/{ligne}/decision', [RetourController::class, 'decider']);

        Route::get('lots/{lot}/etiquette', [LotController::class, 'etiquette']);
    });
    Route::get('ma-caisse', [\App\Http\Controllers\Api\TresorerieController::class, 'maCaisse']);
    Route::get('statistiques', [\App\Http\Controllers\Api\StatistiqueController::class, 'index'])->middleware('role:commercial');
    Route::get('stock/synthese', [StockController::class, 'synthese'])->middleware('role:commercial,ouvrier');

    // Lots et traçabilité (consultation pour tous, blocage : admin et ouvrier)
    Route::get('lots', [LotController::class, 'index']);
    Route::get('lots/scan/{code}', [LotController::class, 'scan'])->where('code', '.*');
    Route::get('lots/{lot}', [LotController::class, 'show']);
    Route::get('lots/{lot}/aval', [LotController::class, 'aval'])->middleware('role:ouvrier');
    Route::get('lots/{lot}/amont', [LotController::class, 'amont']);
    Route::post('lots/{lot}/bloquer', [LotController::class, 'bloquer'])->middleware('role:ouvrier');

    // Ventes
    Route::get('commandes', [VenteController::class, 'commandes'])->middleware('role:commercial,ouvrier');
    Route::get('commandes/{commande}', [VenteController::class, 'commande'])->middleware('role:commercial,ouvrier');
    Route::post('commandes', [VenteController::class, 'creerCommande'])->middleware('role:commercial');
    Route::post('commandes/{commande}/annuler', [VenteController::class, 'annulerCommande'])->middleware('role:commercial');
    Route::post('commandes/{commande}/solder', [VenteController::class, 'solderCommande'])->middleware('role:commercial');

    Route::get('bons-livraison', [VenteController::class, 'bonsLivraison']);
    Route::get('bons-livraison/{bl}', [VenteController::class, 'bonLivraison']);
    Route::post('bons-livraison/{bl}/livrer', [VenteController::class, 'livrer'])->middleware('role:ouvrier,livreur');

    // Retours et règlements (admin, commercial, livreur)
    Route::get('retours', [RetourController::class, 'index']);
    Route::get('retours/{retour}', [RetourController::class, 'show']);
    Route::post('retours', [RetourController::class, 'declarer'])->middleware('role:commercial,livreur');
    Route::post('retours/{retour}/rembourser', [RetourController::class, 'rembourser'])->middleware('role:commercial,livreur');
    Route::get('reglements', [RetourController::class, 'reglements'])->middleware('role:commercial,livreur');
    Route::get('reglements/{reglement}', [RetourController::class, 'reglement'])->middleware('role:commercial,livreur');
    Route::post('reglements', [RetourController::class, 'encaisser'])->middleware('role:commercial,livreur');

    // Hors-ligne
    Route::get('sync/pull', [SyncController::class, 'pull']);
    Route::post('sync/push', [SyncController::class, 'push']);
});
