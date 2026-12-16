<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reglement;
use App\Models\Retour;
use App\Models\RetourLigne;
use App\Models\User;
use App\Services\ReglementService;
use App\Services\RetourService;
use Illuminate\Http\Request;

/** Retours clients et règlements. */
class RetourController extends Controller
{
    public static function reglesRetour(): array
    {
        return [
            'uuid' => 'nullable|uuid',
            'client_id' => 'required|exists:clients,id',
            'bon_livraison_id' => 'nullable|exists:bons_livraison,id',
            'date' => 'nullable|date',
            'motif' => 'nullable|string',
            'saisie_hors_ligne' => 'boolean',
            'lignes' => 'required|array|min:1',
            'lignes.*.lot_id' => 'required|exists:lots,id',
            'lignes.*.quantite' => 'required|integer|min:1',
            'lignes.*.bl_ligne_id' => 'nullable|exists:bl_lignes,id',
        ];
    }

    public static function reglesReglement(): array
    {
        return [
            'uuid' => 'nullable|uuid',
            'client_id' => 'required|exists:clients,id',
            'date' => 'nullable|date',
            'mode' => 'required|in:especes,cheque,virement',
            'montant' => 'required|numeric|gt:0',
            'cheque_numero' => 'nullable|string|max:40',
            'cheque_banque' => 'nullable|string|max:60',
            'cheque_echeance' => 'nullable|date',
            'notes' => 'nullable|string',
            'saisie_hors_ligne' => 'boolean',
        ];
    }

    public function index(Request $request)
    {
        $user = $request->user();

        return Retour::with('client:id,code,nom', 'lignes.lot:id,numero')
            ->when($user->role !== User::ADMIN && $user->role !== User::OUVRIER, fn ($q) => $q->where('user_id', $user->id))
            ->when($request->statut, fn ($q, $v) => $q->whereIn('statut', explode(',', $v)))
            ->latest('date')->latest('id')->paginate(50);
    }

    public function show(Request $request, Retour $retour)
    {
        $user = $request->user();
        abort_if($user->role !== User::ADMIN && $user->role !== User::OUVRIER && $retour->user_id !== $user->id, 403);

        $retour->load('client', 'lignes.lot.article.produit', 'lignes.lot.article.couleur', 'lignes.lot.format');
        $svc = app(RetourService::class);

        return array_merge($retour->toArray(), [
            'rembourse' => $svc->dejaRembourse($retour),
            'remboursable' => $this->peutRembourser($user, $retour) ? $svc->remboursable($retour) : 0.0,
        ]);
    }

    /** Admin, ou celui qui a saisi le retour, ou le commercial du client. */
    private function peutRembourser(User $user, Retour $retour): bool
    {
        if ($user->role === User::ADMIN) {
            return true;
        }
        if (! in_array($user->role, [User::COMMERCIAL, User::LIVREUR], true)) {
            return false;
        }
        if (! ClientController::visibles($user)->whereKey($retour->client_id)->exists()) {
            return false;
        }

        return $retour->user_id === $user->id || $retour->client?->commercial_id === $user->id;
    }

    public function rembourser(Request $request, Retour $retour, RetourService $svc)
    {
        abort_unless($this->peutRembourser($request->user(), $retour), 403, 'Vous ne pouvez pas rembourser ce retour.');
        $d = $request->validate(['montant' => 'required|numeric|gt:0', 'uuid' => 'nullable|uuid']);

        return response()->json($svc->rembourser($retour, (float) $d['montant'], $request->user(), $d['uuid'] ?? null), 201);
    }

    public function declarer(Request $request, RetourService $svc)
    {
        $data = $request->validate(self::reglesRetour());
        ClientController::visibles($request->user())->findOrFail($data['client_id']);

        return response()->json($svc->declarer($data, $request->user()), 201);
    }

    public function receptionner(Request $request, Retour $retour, RetourService $svc)
    {
        $d = $request->validate([
            'emplacement_id' => 'required|exists:emplacements,id',
        ]);

        return $svc->receptionner($retour, $d['emplacement_id'], $request->user());
    }

    public function decider(Request $request, RetourLigne $ligne, RetourService $svc)
    {
        $d = $request->validate([
            'decision' => 'required|in:remis_en_stock,rebut',
            'emplacement_id' => 'nullable|required_if:decision,remis_en_stock|exists:emplacements,id',
        ]);

        return $svc->decider($ligne, $d['decision'], $request->user(), $d['emplacement_id'] ?? null);
    }

    public function reglements(Request $request)
    {
        $user = $request->user();

        return Reglement::with('client:id,code,nom', 'user:id,name')
            ->whereIn('client_id', ClientController::visibles($user)->select('id'))
            ->when($user->role === User::LIVREUR, fn ($q) => $q->where('user_id', $user->id))
            ->when($request->client_id, fn ($q, $v) => $q->where('client_id', $v))
            ->latest('date')->latest('id')->paginate(50);
    }

    /** Note 16 : détail d'un règlement, pour la fiche et le reçu imprimable. */
    public function reglement(Request $request, Reglement $reglement)
    {
        $user = $request->user();
        ClientController::visibles($user)->findOrFail($reglement->client_id);
        abort_if($user->role === User::LIVREUR && $reglement->user_id !== $user->id, 403);

        // Le solde restant n'apparaît que pour qui voit le crédit des clients
        $solde = $user->droitCommercial('voit_credit') ? app(\App\Services\CompteClientService::class)->soldeAu($reglement->client_id, $reglement) : null;

        return $reglement->load('client:id,code,nom,adresse,wilaya,telephone,nif,rc', 'user:id,name', 'mouvement.compte:id,nom,nom_ar')
            ->setAttribute('solde_apres', $solde)
            ->setAttribute('societe', \App\Services\Societe::get());
    }

    public function encaisser(Request $request, ReglementService $svc)
    {
        $data = $request->validate(self::reglesReglement());
        ClientController::visibles($request->user())->findOrFail($data['client_id']);

        return response()->json($svc->encaisser($data, $request->user()), 201);
    }
}
