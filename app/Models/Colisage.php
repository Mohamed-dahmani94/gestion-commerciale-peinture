<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Colis d'un format : « Carton » de 12 bidons de 1 kg. */
class Colisage extends Model
{
    protected $table = 'colisages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'unites' => 'integer'];
    }

    public function format() { return $this->belongsTo(Format::class); }
}
