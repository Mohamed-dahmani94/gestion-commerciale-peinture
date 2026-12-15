<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\BonLivraison;
use App\Models\Format;
use App\Models\Tarif;
use App\Models\User;
use App\Services\CommandeService;
use App\Services\CompteClientService;
use App\Services\LivraisonService;
use App\Services\ReglementService;
use App\Services\RetourService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Synchronisation du téléphone (mode hors-ligne).
 *  - pull : tout ce qu'il faut pour travailler sans réseau
 *  - push : les opérations saisies hors-ligne, rejouées une par une (idempotentes via uuid)
 */
class SyncController extends Controller
{
    public function pull(Request $request, CompteClientService $compte)
    {
        $user = $request->user();
        $clients = ClientController::visibles($user)->with('categorie:id,nom,nom_ar,couleur')->where('actif', true)->orderBy('nom')
            ->get(['id', 'uuid', 'code', 'nom', 'telephone', 'adresse', 'wilaya', 'plafond_credit', 'commercial_id', 'categorie_id', 'categorie_manuelle']);
        $voitCredit = (bool) $user->droitCommercial('voit_credit');
        if ($voitCredit) {
            $clients->each(fn ($c) => $c->solde = $compte->solde($c));
        }
        $ids = $clients->pluck('id');

        $data = [
            'genere_le' => now()->toIso8601String(),
            'profil' => AuthController::profil($user),
            'societe' => \App\Services\Societe::get(),
            'articles' => Article::with('produit:id,code,nom_fr,nom_ar', 'couleur:id,code,nom_fr,nom_ar,hex')->where('actif', true)->vendables()->get(),
            'formats' => Format::where('actif', true)->orderBy('ordre')->get(['id', 'code', 'libelle', 'poids_kg']),
            // Notes 8 et 9 : formats prévus par produit et colisage, pour la saisie hors ligne
            'colisages' => \App\Models\Colisage::where('actif', true)->get(['id', 'format_id', 'libelle', 'libelle_ar', 'unites']),
            'produit_formats' => \App\Models\ProduitFormat::where('actif', true)->get(['produit_id', 'format_id', 'colisage_id']),
            'clients' => $clients,
        ];

        if ($user->aRole(User::COMMERCIAL)) {
            $data['tarifs'] = Tarif::whereNull('client_id')->orWhereIn('client_id', $ids)->get(['client_id', 'article_id', 'format_id', 'prix_ttc']);
        }

        if ($user->aRole(User::COMMERCIAL) && $user->droitCommercial('voit_stock')) {
            $data['stock'] = app(StockController::class)->synthese($request);
        }

        // BL à livrer (livreur) : avec leurs lignes et lots
        $data['bons_livraison'] = BonLivraison::with('lignes:id,bon_livraison_id,article_id,format_id,lot_id,quantite,poids_unitaire_kg', 'lignes.lot:id,numero')
            ->where('statut', 'prepare')
            ->when($user->role === User::LIVREUR, fn ($q) => $q->where('livreur_id', $user->id))
            ->when($user->role === User::COMMERCIAL, fn ($q) => $q->whereIn('client_id', $ids))
            ->get(['id', 'numero', 'client_id', 'date', 'mode_livraison', 'total_ttc']);

        // Lots livrés aux clients ces 6 derniers mois : pour saisir un retour sans réseau
        $data['lots_livres'] = DB::table('bl_lignes')
            ->join('bons_livraison as bl', 'bl.id', '=', 'bl_lignes.bon_livraison_id')
            ->join('lots as l', 'l.id', '=', 'bl_lignes.lot_id')
            ->whereIn('bl.client_id', $ids)->where('bl.statut', '!=', 'annule')
            ->where('bl.date', '>=', now()->subMonths(6)->toDateString())
            ->get(['bl.client_id', 'bl.numero as bl_numero', 'bl.date', 'bl_lignes.id as bl_ligne_id', 'bl_lignes.article_id', 'bl_lignes.format_id', 'bl_lignes.lot_id', 'l.numero as lot', 'bl_lignes.quantite']);

        return $data;
    }

    /**
     * operations: [ { type: commande|retour|reglement|livraison|client, uuid, data } ]
     * Renvoie un résultat par opération ; une opération refusée n'empêche pas les suivantes.
     */
    public function push(Request $request)
    {
        $ops = $request->validate([
            'operations' => 'required|array|max:200',
            'operations.*.type' => 'required|in:commande,retour,reglement,livraison,client',
            'operations.*.uuid' => 'required|uuid',
            'operations.*.data' => 'required|array',
        ])['operations'];

        $user = $request->user();
        $resultats = [];
        foreach ($ops as $op) {
            try {
                $res = $this->rejouer($op['type'], $op['data'] + ['uuid' => $op['uuid'], 'saisie_hors_ligne' => true], $user, $request);
                $resultats[] = ['uuid' => $op['uuid'], 'ok' => true, 'id' => $res->id ?? null, 'numero' => $res->numero ?? null, 'statut' => $res->statut ?? null];
            } catch (ValidationException $e) {
                $resultats[] = ['uuid' => $op['uuid'], 'ok' => false, 'erreur' => collect($e->errors())->flatten()->first()];
            } catch (\App\Exceptions\RegleMetier $e) {
                $resultats[] = ['uuid' => $op['uuid'], 'ok' => false, 'erreur' => $e->getMessage()];
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                $resultats[] = ['uuid' => $op['uuid'], 'ok' => false, 'erreur' => $e->getMessage() ?: 'Accès refusé ou élément introuvable.'];
            }
        }

        return ['resultats' => $resultats];
    }

    private function rejouer(string $type, array $data, User $user, Request $request)
    {
        $valider = fn (array $regles) => Validator::make($data, $regles)->validate();

        // Mêmes rôles que les routes directes (routes/api.php) ; l'admin passe toujours
        $roles = [
            'commande' => [User::COMMERCIAL],
            'retour' => [User::COMMERCIAL, User::LIVREUR],
            'reglement' => [User::COMMERCIAL, User::LIVREUR],
            'livraison' => [User::OUVRIER, User::LIVREUR],
            'client' => [User::COMMERCIAL],
        ];
        abort_unless($user->aRole(...$roles[$type]), 403, 'Accès refusé pour votre rôle.');

        switch ($type) {
            case 'commande':
                $d = $valider(VenteController::reglesCommande());
                ClientController::visibles($user)->findOrFail($d['client_id']);

                return app(CommandeService::class)->creer($d, $user);
            case 'retour':
                $d = $valider(RetourController::reglesRetour());
                ClientController::visibles($user)->findOrFail($d['client_id']);

                return app(RetourService::class)->declarer($d, $user);
            case 'reglement':
                $d = $valider(RetourController::reglesReglement());
                ClientController::visibles($user)->findOrFail($d['client_id']);

                return app(ReglementService::class)->encaisser($d, $user);
            case 'livraison':
                $d = $valider(['bon_livraison_id' => 'required|exists:bons_livraison,id', 'livre_le' => 'nullable|date', 'signature' => 'nullable|string']);
                $bl = BonLivraison::findOrFail($d['bon_livraison_id']);
                $sub = Request::create('', 'POST', $d);
                $sub->setUserResolver(fn () => $user);

                return app(VenteController::class)->livrer($sub, $bl, app(LivraisonService::class));
            case 'client':
                $sub = Request::create('', 'POST', $data);
                $sub->setUserResolver(fn () => $user);
                $res = app(ClientController::class)->store($sub);

                return $res instanceof \Illuminate\Http\JsonResponse ? $res->getData() : $res;
        }
    }
}
