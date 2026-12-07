<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CategorieTresorerie extends Model
{
    protected $table = 'categories_tresorerie';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }
}
