<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FabricationConsommation extends Model
{
    protected $table = 'fabrication_consommations';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantite_kg' => 'decimal:3'];
    }

    public function fabrication() { return $this->belongsTo(Fabrication::class); }
    public function lot() { return $this->belongsTo(Lot::class); }
    public function emplacement() { return $this->belongsTo(Emplacement::class); }
}
