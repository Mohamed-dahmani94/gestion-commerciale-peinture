<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecetteLigne extends Model
{
    protected $table = 'recette_lignes';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantite_kg' => 'decimal:3'];
    }

    public function recette() { return $this->belongsTo(Recette::class); }
    public function article() { return $this->belongsTo(Article::class); }
}
