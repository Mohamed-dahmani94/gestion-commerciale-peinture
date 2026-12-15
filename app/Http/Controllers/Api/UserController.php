<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Journal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        return User::with('commercialSetting')->orderBy('name')->get();
    }

    /** Liste légère (livreurs, commerciaux) pour les listes déroulantes. */
    public function parRole(string $role)
    {
        return User::where('role', $role)->where('actif', true)->orderBy('name')->get(['id', 'name']);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->regles(null, true));
        $user = User::create($data);
        $this->reglages($user, $request);
        Journal::log('utilisateur.cree', $user);

        return response()->json($user->load('commercialSetting'), 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate($this->regles($user->id, false));
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);
        // Compte désactivé (téléphone perdu) ou mot de passe changé : déconnexion de tous ses appareils
        if ((isset($data['actif']) && ! $data['actif']) || isset($data['password'])) {
            $user->tokens()->delete();
        }
        $this->reglages($user, $request);
        Journal::log('utilisateur.modifie', $user);

        return $user->load('commercialSetting');
    }

    private function reglages(User $user, Request $request): void
    {
        if ($user->role !== User::COMMERCIAL || ! $request->has('droits')) {
            return;
        }
        $d = $request->validate([
            'droits.peut_creer_client' => 'boolean',
            'droits.remise_max_pct' => 'numeric|min:0|max:100',
            'droits.voit_stock' => 'boolean',
            'droits.voit_credit' => 'boolean',
            'droits.peut_depasser_plafond' => 'boolean',
            'droits.voit_tous_clients' => 'boolean',
        ])['droits'] ?? [];
        $user->commercialSetting()->updateOrCreate(['user_id' => $user->id], $d);
    }

    private function regles(?int $id, bool $creation): array
    {
        return [
            'name' => ($creation ? 'required' : 'sometimes').'|string|max:100',
            'username' => [$creation ? 'required' : 'sometimes', 'string', 'max:50', Rule::unique('users', 'username')->ignore($id)],
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore($id)],
            'telephone' => 'nullable|string|max:30',
            'role' => [$creation ? 'required' : 'sometimes', Rule::in(User::ROLES)],
            'locale' => 'nullable|in:fr,ar',
            'actif' => 'boolean',
            'password' => ($creation ? 'required' : 'nullable').'|string|min:8|max:100',
        ];
    }
}
