<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Format extends Model
{
    protected $table = 'formats';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
            'poids_kg' => 'decimal:3',
        ];
    }

    public function composants() { return $this->belongsToMany(Composant::class, 'format_composants')->withPivot('quantite'); }

    public function estLibre(): bool
    {
        return $this->poids_kg === null;
    }
}
