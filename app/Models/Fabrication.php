<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ordre de fabrication : matières premières consommées -> un lot vrac de produit fini. */
class Fabrication extends Model
{
    protected $table = 'fabrications';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'quantite_prevue_kg' => 'decimal:3',
            'quantite_consommee_kg' => 'decimal:3',
            'quantite_produite_kg' => 'decimal:3',
        ];
    }

    public function article() { return $this->belongsTo(Article::class); }
    public function recette() { return $this->belongsTo(Recette::class); }
    public function emplacement() { return $this->belongsTo(Emplacement::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function consommations() { return $this->hasMany(FabricationConsommation::class); }
    public function lot() { return $this->hasOne(Lot::class); }
}
