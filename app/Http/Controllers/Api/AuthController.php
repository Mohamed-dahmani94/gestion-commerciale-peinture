<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
            'appareil' => 'nullable|string|max:100',
        ]);

        $user = User::where('username', $data['username'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['username' => 'Identifiant ou mot de passe incorrect.']);
        }
        if (! $user->actif) {
            throw ValidationException::withMessages(['username' => 'Compte désactivé.']);
        }

        // Jeton longue durée : le téléphone doit pouvoir travailler hors-ligne plusieurs jours.
        $token = $user->createToken($data['appareil'] ?? 'appareil', [], now()->addDays(30))->plainTextToken;

        return ['token' => $token, 'user' => $this->profil($user)];
    }

    public function me(Request $request)
    {
        return $this->profil($request->user());
    }

    /** Note 22 : cartes du tableau de bord (ordre, taille, visibles) de l'utilisateur connecté. null : disposition par défaut. */
    public function tableauBord(Request $request)
    {
        $d = $request->validate([
            'cartes' => 'present|nullable|array|max:30',
            'cartes.*.id' => 'required|string|max:30|regex:/^[a-z0-9_-]+$/',
            'cartes.*.taille' => 'required|in:petit,moyen,large',
            'cartes.*.visible' => 'required|boolean',
        ]);
        $request->user()->forceFill(['tableau_bord' => $d['cartes']])->save();

        return ['tableau_bord' => $request->user()->tableau_bord];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public static function profil(User $user): array
    {
        $user->loadMissing('commercialSetting');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'role' => $user->role,
            'locale' => $user->locale,
            'tableau_bord' => $user->tableau_bord,
            'droits' => [
                'peut_creer_client' => (bool) $user->droitCommercial('peut_creer_client'),
                'remise_max_pct' => (float) $user->droitCommercial('remise_max_pct'),
                'voit_stock' => $user->role !== User::LIVREUR && (bool) ($user->role === User::OUVRIER || $user->droitCommercial('voit_stock')),
                'voit_credit' => (bool) $user->droitCommercial('voit_credit'),
                'voit_prix' => $user->aRole(User::COMMERCIAL),
                'peut_depasser_plafond' => (bool) $user->droitCommercial('peut_depasser_plafond'),
            ],
        ];
    }
}
