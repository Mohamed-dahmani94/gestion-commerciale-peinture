<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tarif extends Model
{
    protected $table = 'tarifs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'prix_ttc' => 'decimal:2',
        ];
    }

}
