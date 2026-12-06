<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sequence extends Model
{
    protected $table = 'sequences';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [

        ];
    }

}
