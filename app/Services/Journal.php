<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Journal
{
    public static function log(string $action, ?Model $objet = null, array $donnees = [], ?int $userId = null): void
    {
        DB::table('journal')->insert([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'objet_type' => $objet ? class_basename($objet) : null,
            'objet_id' => $objet?->getKey(),
            'donnees' => $donnees ? json_encode($donnees, JSON_UNESCAPED_UNICODE) : null,
            'created_at' => now(),
        ]);
    }
}
