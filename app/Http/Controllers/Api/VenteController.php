<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BonLivraison;
use App\Models\Commande;
use App\Models\User;
use App\Services\CommandeService;
use App\Services\LivraisonService;
use App\Services\Journal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Commandes et bons de livraison. */
class VenteController extends Controller
{
    public function commandes(Request $request)
    {
        $user = $request->user();

        return Commande::with('client:id,code,nom', 'commercial:id,name')
            ->whereIn('client_id', ClientController::visibles($user)->select('id'))
            ->when($user->role === User::COMMERCIAL, fn ($q) => $q->where(fn ($w) => $w->where('commercial_id', $user->id)->orWhere('user_id', $user->id)))
            ->when($request->statut, fn ($q, $v) => $q->whereIn('statut', explode(',', $v)))
            ->when($request->client_id, fn ($q, $v) => $q->where('client_id', $v))
            ->latest('date')->latest('id')->paginate(50);
    }

    public function commande(Request $request, Commande $commande)
    {
        abort_unless(ClientController::visibles($request->user())->whereKey($commande->client_id)->exists(), 403);

        $commande->load('client', 'commercial:id,name', 'lignes.article.produit', 'lignes.article.couleur', 'lignes.format', 'bonsLivraison:id,commande_id,numero,statut,date');
        app(\App\Services\ColisageService::class)->decorer($commande->lignes);

        return $commande;
    }

    public function creerCommande(Request $request, CommandeService $svc)
    {
        return response()->json($svc->creer($this->validerCommande($request), $request->user()), 201);
    }

    public static function reglesCommande(): array
    {
        return [
            'uuid' => 'nullable|uuid',
            'client_id' => 'required|exists:clients,id',
            'date' => 'nullable|date',
            'mode_livraison' => 'nullable|in:livraison,enlevement',
            'a_facturer' => 'boolean',
            'notes' => 'nullable|string',
            'saisie_hors_ligne' => 'boolean',
            'lignes' => 'required|array|min:1',
            'lignes.*.article_id' => 'required|exists:articles,id',
            'lignes.*.format_id' => 'required|exists:formats,id',
            'lignes.*.quantite' => 'required|integer|min:1',
            'lignes.*.poids_unitaire_kg' => 'nullable|numeric|gt:0',
            'lignes.*.remise_pct' => 'nullable|numeric|min:0|max:100',
            'lignes.*.prix_unitaire_ttc' => 'nullable|numeric|gt:0',
        ];
    }

    private function validerCommande(Request $request): array
    {
        return $request->validate(self::reglesCommande());
    }

    public function validerCommandeAdmin(Request $request, Commande $commande, CommandeService $svc)
    {
        return $svc->valider($commande, $request->user());
    }

    public function annulerCommande(Request $request, Commande $commande)
    {
        $user = $request->user();
        abort_unless(ClientController::visibles($user)->whereKey($commande->client_id)->exists(), 403, 'Ce client n\'est pas dans votre portefeuille.');
        abort_if($user->role === User::COMMERCIAL && $commande->commercial_id !== $user->id && $commande->user_id !== $user->id, 403, 'Cette commande n\'est pas la vôtre.');
        abort_if($commande->bonsLivraison()->where('statut', '!=', 'annule')->exists(), 422, 'La commande a déjà un BL : annulez d\'abord le BL.');
        $commande->update(['statut' => 'annulee']);
        Journal::log('commande.annulee', $commande);

        return $commande;
    }

    /** Solder une commande servie en partie : le reste ne sera pas livré. */
    public function solderCommande(Request $request, Commande $commande, CommandeService $svc)
    {
        $user = $request->user();
        abort_unless(ClientController::visibles($user)->whereKey($commande->client_id)->exists(), 403, 'Ce client n\'est pas dans votre portefeuille.');
        abort_if($user->role === User::COMMERCIAL && $commande->commercial_id !== $user->id && $commande->user_id !== $user->id, 403, 'Cette commande n\'est pas la vôtre.');
        $d = $request->validate(['motif' => 'nullable|string|max:255']);

        return $svc->solder($commande, $user, $d['motif'] ?? null);
    }

    public function preparer(Request $request, Commande $commande, LivraisonService $svc)
    {
        $d = $request->validate([
            'livreur_id' => 'nullable|exists:users,id',
            'lignes' => 'required|array|min:1',
            'lignes.*.commande_ligne_id' => 'required|integer',
            'lignes.*.lot_id' => 'required|exists:lots,id',
            'lignes.*.emplacement_id' => 'required|exists:emplacements,id',
            'lignes.*.quantite' => 'required|integer|min:1',
        ]);

        return response()->json($svc->preparer($commande, $d['lignes'], $request->user(), $d['livreur_id'] ?? null), 201);
    }

    public function bonsLivraison(Request $request)
    {
        $user = $request->user();

        return BonLivraison::with('client:id,code,nom,telephone,adresse,wilaya', 'livreur:id,name')
            ->when($user->role === User::LIVREUR, fn ($q) => $q->where('livreur_id', $user->id))
            ->when($user->role === User::COMMERCIAL, fn ($q) => $q->whereIn('client_id', ClientController::visibles($user)->select('id')))
            ->when($request->statut, fn ($q, $v) => $q->whereIn('statut', explode(',', $v)))
            ->when($request->client_id, fn ($q, $v) => $q->where('client_id', $v))
            ->latest('date')->latest('id')->paginate(50);
    }

    public function bonLivraison(Request $request, BonLivraison $bl)
    {
        $this->autoriserBl($request->user(), $bl);

        $bl->load('client', 'livreur:id,name', 'commande:id,numero', 'facture:id,numero,date', 'lignes.lot:id,numero,dlu', 'lignes.article.produit', 'lignes.article.couleur', 'lignes.format');
        app(\App\Services\ColisageService::class)->decorer($bl->lignes);

        return $bl->makeVisible('signature_data')
            ->setAttribute('societe', \App\Services\Societe::get());
    }

    public function livrer(Request $request, BonLivraison $bl, LivraisonService $svc)
    {
        $this->autoriserBl($request->user(), $bl);
        $d = $request->validate([
            'livre_le' => 'nullable|date',
            'signature' => 'nullable|string', // image en data URL
            'photo' => 'nullable|image|max:8192',
        ]);
        // La signature est une petite image : gardée en base, elle survit aux redémarrages du serveur
        if (! empty($d['signature'])) {
            abort_unless(preg_match('#^data:image/(png|jpeg);base64,[A-Za-z0-9+/=]+$#', $d['signature']) && strlen($d['signature']) <= 400_000, 422, 'Signature illisible ou trop lourde.');
            $d['signature_data'] = $d['signature'];
        }
        if ($request->hasFile('photo')) {
            $d['photo_path'] = $request->file('photo')->store('livraisons', 'local');
        }

        return $svc->confirmerLivraison($bl, $request->user(), $d);
    }

    public function annulerBl(Request $request, BonLivraison $bl, LivraisonService $svc)
    {
        return $svc->annuler($bl, $request->user());
    }

    private function autoriserBl(User $user, BonLivraison $bl): void
    {
        if ($user->role === User::LIVREUR && $bl->livreur_id !== $user->id) {
            abort(403);
        }
        if ($user->role === User::COMMERCIAL && ! ClientController::visibles($user)->whereKey($bl->client_id)->exists()) {
            abort(403);
        }
    }
}
