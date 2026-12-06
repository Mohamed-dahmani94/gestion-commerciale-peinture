<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Conditionnement extends Model
{
    protected $table = 'conditionnements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'quantite_consommee_kg' => 'decimal:3',
            'quantite_conditionnee_kg' => 'decimal:3',
            'perte_kg' => 'decimal:3',
        ];
    }

    public function sources() { return $this->hasMany(ConditionnementSource::class); }
    public function lots() { return $this->hasMany(Lot::class); }
    public function article() { return $this->belongsTo(Article::class); }
    public function user() { return $this->belongsTo(User::class); }
}
