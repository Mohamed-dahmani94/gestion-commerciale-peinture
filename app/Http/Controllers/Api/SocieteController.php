<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Journal;
use App\Services\Societe;
use Illuminate\Http\Request;

class SocieteController extends Controller
{
    public function show()
    {
        return Societe::get();
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'nom' => 'required|string|max:150',
            'nom_ar' => 'nullable|string|max:150',
            'activite' => 'nullable|string|max:200',
            'activite_ar' => 'nullable|string|max:200',
            'adresse' => 'nullable|string|max:300',
            'adresse_ar' => 'nullable|string|max:300',
            'telephone' => 'nullable|string|max:100',
            'email' => 'nullable|email|max:150',
            'nif' => 'nullable|string|max:30',
            'nis' => 'nullable|string|max:30',
            'rc' => 'nullable|string|max:30',
            'ai' => 'nullable|string|max:30',
            'banque' => 'nullable|string|max:150',
            'rib' => 'nullable|string|max:40',
            'pied_de_page' => 'nullable|string|max:500',
            // Logo redimensionné par l'interface, envoyé en image data URL (PNG/JPEG/WebP, ≤ 700 Ko)
            'logo' => ['nullable', 'string', 'max:950000', 'regex:#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$#'],
        ], ['logo.regex' => 'Le logo doit être une image PNG, JPEG ou WebP.', 'logo.max' => 'Le logo est trop lourd (700 Ko maximum).']);

        $societe = Societe::enregistrer($data);
        Journal::log('societe.modifiee', null, ['champs' => array_keys(array_diff_key($data, ['logo' => 1])), 'logo' => array_key_exists('logo', $data)]);

        return $societe;
    }
}
