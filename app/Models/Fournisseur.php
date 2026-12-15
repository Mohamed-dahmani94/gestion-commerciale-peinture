<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Fournisseur extends Model
{
    protected $table = 'fournisseurs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
            'categorie_manuelle' => 'boolean',
        ];
    }

    public function receptions() { return $this->hasMany(Reception::class); }
    public function paiements() { return $this->hasMany(MouvementTresorerie::class)->where('type', 'paiement_fournisseur'); }

    public function categorie() { return $this->belongsTo(CategorieTiers::class, 'categorie_id'); }
}
