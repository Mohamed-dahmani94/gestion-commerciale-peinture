<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegleMetier;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Tarif;
use App\Models\User;
use App\Services\CompteClientService;
use App\Services\Journal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ClientController extends Controller
{
    public function __construct(private CompteClientService $compte) {}

    /** Clients visibles par l'utilisateur (portefeuille du commercial). */
    public static function visibles(User $user): Builder
    {
        $q = Client::query();
        if ($user->role === User::COMMERCIAL && ! $user->droitCommercial('voit_tous_clients')) {
            $q->where('commercial_id', $user->id);
        }

        return $q;
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $clients = self::visibles($user)->with('commercial:id,name', 'categorie:id,nom,nom_ar,couleur')
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('nom', 'like', "%{$t}%")->orWhere('code', 'like', "%{$t}%")->orWhere('telephone', 'like', "%{$t}%")))
            ->where('actif', true)->orderBy('nom')->get();

        if ($user->droitCommercial('voit_credit')) {
            $clients->each(fn ($c) => $c->solde = $this->compte->solde($c));
        }

        return $clients;
    }

    public function show(Request $request, Client $client)
    {
        $this->autoriser($request->user(), $client);
        $client->load('commercial:id,name', 'tarifs', 'categorie:id,nom,nom_ar,couleur');
        if ($request->user()->droitCommercial('voit_credit')) {
            $client->compte = $this->compte->detail($client);
        }

        return $client;
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (! $user->droitCommercial('peut_creer_client')) {
            throw new RegleMetier('Vous n\'avez pas le droit de créer un client.');
        }
        $data = $request->validate($this->regles());
        $data['uuid'] ??= (string) Str::uuid();
        if ($existant = Client::where('uuid', $data['uuid'])->first()) {
            return $existant; // synchronisation hors-ligne répétée
        }
        $data['code'] ??= 'C'.str_pad((string) (Client::max('id') + 1), 5, '0', STR_PAD_LEFT);
        if ($user->role === User::COMMERCIAL) {
            $data['commercial_id'] = $user->id;
            unset($data['plafond_credit']);
        }
        $client = Client::create($data);
        Journal::log('client.cree', $client);

        return response()->json($client, 201);
    }

    public function update(Request $request, Client $client)
    {
        $user = $request->user();
        $this->autoriser($user, $client);
        $data = $request->validate(collect($this->regles($client->id))->map(fn ($r) => is_string($r) ? 'sometimes|'.$r : $r)->all());
        // Le plafond de crédit et le commercial attitré restent réservés à l'administrateur
        if ($user->role !== User::ADMIN) {
            abort_if(array_key_exists('plafond_credit', $data) && (float) $data['plafond_credit'] !== (float) $client->plafond_credit, 403, 'Seul l\'administrateur modifie le plafond de crédit.');
            abort_if(array_key_exists('commercial_id', $data) && (int) $data['commercial_id'] !== (int) $client->commercial_id, 403, 'Seul l\'administrateur change le commercial du client.');
            unset($data['plafond_credit'], $data['commercial_id']);
        }
        $avant = $client->only(array_keys($data));
        $client->update($data);
        $changes = collect($client->getChanges())->except('updated_at')->map(fn ($v, $k) => ['avant' => $avant[$k] ?? null, 'apres' => $v])->all();
        Journal::log('client.modifie', $client, $changes);

        return $client;
    }

    /** Remplace les prix spéciaux du client : [{article_id, format_id, prix_ttc}] */
    public function tarifs(Request $request, Client $client)
    {
        $data = $request->validate([
            'tarifs' => 'present|array',
            'tarifs.*.article_id' => 'required|exists:articles,id',
            'tarifs.*.format_id' => 'required|exists:formats,id',
            'tarifs.*.prix_ttc' => 'nullable|numeric|min:0',
        ]);
        foreach ($data['tarifs'] as $t) {
            $cle = ['client_id' => $client->id, 'article_id' => $t['article_id'], 'format_id' => $t['format_id']];
            $t['prix_ttc'] === null ? Tarif::where($cle)->delete() : Tarif::updateOrCreate($cle, ['prix_ttc' => $t['prix_ttc']]);
        }
        Journal::log('client.tarifs', $client, ['nb' => count($data['tarifs'])]);

        return $client->tarifs()->get();
    }

    /** Prix de base (client_id null) ; GET ?client_id= renvoie aussi les prix spéciaux du client. */
    public function grilleTarifs(Request $request)
    {
        return Tarif::whereNull('client_id')
            ->when($request->client_id, fn ($q, $id) => $q->orWhere('client_id', $id))
            ->get(['id', 'client_id', 'article_id', 'format_id', 'prix_ttc']);
    }

    /** Enregistre des prix de base ; prix_ttc null supprime la ligne. */
    public function tarifsBase(Request $request)
    {
        $data = $request->validate([
            'tarifs' => 'present|array',
            'tarifs.*.article_id' => 'required|exists:articles,id',
            'tarifs.*.format_id' => 'required|exists:formats,id',
            'tarifs.*.prix_ttc' => 'nullable|numeric|min:0',
        ]);
        foreach ($data['tarifs'] as $t) {
            $cle = ['client_id' => null, 'article_id' => $t['article_id'], 'format_id' => $t['format_id']];
            $existant = Tarif::whereNull('client_id')->where('article_id', $t['article_id'])->where('format_id', $t['format_id'])->first();
            if ($t['prix_ttc'] === null) {
                $existant?->delete();
            } elseif ($existant) {
                $existant->update(['prix_ttc' => $t['prix_ttc']]);
            } else {
                Tarif::create($cle + ['prix_ttc' => $t['prix_ttc']]);
            }
        }
        Journal::log('tarifs.base', null, ['nb' => count($data['tarifs'])]);

        return $this->grilleTarifs($request);
    }

    /** Note 17 : relevé de compte sur une période ; nature = tout | marchandise | argent. */
    public function releve(Request $request, Client $client, \App\Services\ReleveService $releve)
    {
        $this->autoriser($request->user(), $client);
        abort_unless($request->user()->droitCommercial('voit_credit'), 403);
        $f = $request->validate(['du' => 'nullable|date', 'au' => 'nullable|date', 'nature' => 'nullable|in:'.implode(',', \App\Services\ReleveService::NATURES)]);

        return ['tiers' => $client->only('id', 'code', 'nom', 'telephone', 'adresse', 'wilaya', 'nif', 'rc'), 'societe' => \App\Services\Societe::get()]
            + $releve->client($client, $f['du'] ?? null, $f['au'] ?? null, $f['nature'] ?? 'tout');
    }

    public function compte(Request $request, Client $client)
    {
        $this->autoriser($request->user(), $client);
        if (! $request->user()->droitCommercial('voit_credit')) {
            abort(403);
        }

        return [
            'resume' => $this->compte->detail($client),
            'bons_livraison' => $client->hasMany(\App\Models\BonLivraison::class)->getQuery()->where('statut', '!=', 'annule')->latest('date')->limit(100)->get(['id', 'numero', 'date', 'statut', 'a_facturer', 'total_ttc']),
            'reglements' => \App\Models\Reglement::with('user:id,name', 'mouvement:id,reglement_id,compte_id', 'mouvement.compte:id,nom')
                ->where('client_id', $client->id)->latest('date')->latest('id')->limit(100)->get(),
            'retours' => \App\Models\Retour::where('client_id', $client->id)->latest('date')->limit(50)->get(['id', 'numero', 'date', 'statut', 'montant_ttc', 'mode_remboursement']),
        ];
    }

    private function autoriser(User $user, Client $client): void
    {
        if (! self::visibles($user)->whereKey($client->id)->exists()) {
            abort(403, 'Ce client n\'est pas dans votre portefeuille.');
        }
    }

    private function regles(?int $id = null): array
    {
        return [
            'uuid' => 'nullable|uuid',
            'code' => ['nullable', 'string', 'max:30', Rule::unique('clients', 'code')->ignore($id)],
            'nom' => 'required|string|max:150',
            'telephone' => 'nullable|string|max:30',
            'adresse' => 'nullable|string',
            'wilaya' => 'nullable|string|max:60',
            'nif' => 'nullable|string|max:30',
            'nis' => 'nullable|string|max:30',
            'rc' => 'nullable|string|max:30',
            'ai' => 'nullable|string|max:30',
            'plafond_credit' => 'nullable|numeric|min:0',
            'commercial_id' => 'nullable|exists:users,id',
            'actif' => 'boolean',
        ];
    }
}
