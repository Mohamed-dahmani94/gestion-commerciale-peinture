<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mouvement extends Model
{
    protected $table = 'mouvements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantite' => 'decimal:3',
            'created_at' => 'datetime',
        ];
    }

    public const UPDATED_AT = null;

    public function lot() { return $this->belongsTo(Lot::class); }
    public function emplacement() { return $this->belongsTo(Emplacement::class); }
    public function composant() { return $this->belongsTo(Composant::class); }
    public function user() { return $this->belongsTo(User::class); }
}
