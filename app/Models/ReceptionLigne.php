<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReceptionLigne extends Model
{
    protected $table = 'reception_lignes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantite' => 'decimal:3',
            'quantite_saisie' => 'decimal:3',
            'prix_unitaire' => 'decimal:2',
        ];
    }

    public function reception() { return $this->belongsTo(Reception::class); }
    public function lot() { return $this->belongsTo(Lot::class); }
    public function article() { return $this->belongsTo(Article::class); }
    public function composant() { return $this->belongsTo(Composant::class); }
    public function format() { return $this->belongsTo(Format::class); }
    public function emplacement() { return $this->belongsTo(Emplacement::class); }
}
