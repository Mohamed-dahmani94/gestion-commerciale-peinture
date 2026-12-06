<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Emplacement extends Model
{
    protected $table = 'emplacements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
        ];
    }

    public function depot() { return $this->belongsTo(Depot::class); }
}
