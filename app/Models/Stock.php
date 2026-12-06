<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Stock extends Model
{
    protected $table = 'stocks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantite' => 'decimal:3',
        ];
    }

    public function lot() { return $this->belongsTo(Lot::class); }
    public function composant() { return $this->belongsTo(Composant::class); }
    public function emplacement() { return $this->belongsTo(Emplacement::class); }
}
