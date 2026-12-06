<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reception extends Model
{
    protected $table = 'receptions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    public function lignes() { return $this->hasMany(ReceptionLigne::class); }
    public function fournisseur() { return $this->belongsTo(Fournisseur::class); }
    public function depot() { return $this->belongsTo(Depot::class); }
    public function user() { return $this->belongsTo(User::class); }
}
