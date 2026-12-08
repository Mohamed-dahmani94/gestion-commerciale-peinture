<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Formule de fabrication : matières pour « quantite_base_kg » de produit fini. */
class Recette extends Model
{
    protected $table = 'recettes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantite_base_kg' => 'decimal:3',
            'actif' => 'boolean',
        ];
    }

    public function article() { return $this->belongsTo(Article::class); }
    public function lignes() { return $this->hasMany(RecetteLigne::class)->orderBy('ordre')->orderBy('id'); }
}
