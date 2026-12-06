<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BlLigne extends Model
{
    protected $table = 'bl_lignes';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'poids_unitaire_kg' => 'decimal:3',
            'prix_unitaire_ttc' => 'decimal:2',
            'remise_pct' => 'decimal:2',
            'montant_ttc' => 'decimal:2',
        ];
    }

    public function bonLivraison() { return $this->belongsTo(BonLivraison::class); }
    public function lot() { return $this->belongsTo(Lot::class); }
    public function article() { return $this->belongsTo(Article::class); }
    public function format() { return $this->belongsTo(Format::class); }
}
