<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConditionnementSource extends Model
{
    protected $table = 'conditionnement_sources';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantite_kg' => 'decimal:3',
        ];
    }

    public function lot() { return $this->belongsTo(Lot::class); }
}
