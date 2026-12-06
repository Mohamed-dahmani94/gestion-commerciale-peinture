<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Retour extends Model
{
    protected $table = 'retours';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'saisie_hors_ligne' => 'boolean',
            'montant_ttc' => 'decimal:2',
            'recu_le' => 'datetime',
        ];
    }

    public function lignes() { return $this->hasMany(RetourLigne::class); }
    public function client() { return $this->belongsTo(Client::class); }
    public function bonLivraison() { return $this->belongsTo(BonLivraison::class); }
}
