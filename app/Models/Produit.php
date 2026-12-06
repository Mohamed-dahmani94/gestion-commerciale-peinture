<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Produit extends Model
{
    protected $table = 'produits';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
            'densite' => 'decimal:4',
        ];
    }

}
