<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Catégorie de clients ou de fournisseurs, avec ses règles d'attribution (note 23). */
class CategorieTiers extends Model
{
    protected $table = 'categories_tiers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'regles' => 'array', 'ordre' => 'integer'];
    }
}
