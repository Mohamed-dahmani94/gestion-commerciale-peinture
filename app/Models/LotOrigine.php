<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LotOrigine extends Model
{
    protected $table = 'lot_origines';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantite_kg' => 'decimal:3',
        ];
    }

    public function lot() { return $this->belongsTo(Lot::class); }
    public function source() { return $this->belongsTo(Lot::class, 'source_lot_id'); }
}
