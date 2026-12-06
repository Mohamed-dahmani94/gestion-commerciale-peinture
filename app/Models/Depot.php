<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Depot extends Model
{
    protected $table = 'depots';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
        ];
    }

    public function emplacements() { return $this->hasMany(Emplacement::class); }
}
