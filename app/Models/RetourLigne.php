<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetourLigne extends Model
{
    protected $table = 'retour_lignes';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'prix_unitaire_ttc' => 'decimal:2',
            'montant_ttc' => 'decimal:2',
            'decide_le' => 'datetime',
        ];
    }

    public function retour() { return $this->belongsTo(Retour::class); }
    public function lot() { return $this->belongsTo(Lot::class); }
}
