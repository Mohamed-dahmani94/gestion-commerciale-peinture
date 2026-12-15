<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    protected $table = 'clients';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
            'categorie_manuelle' => 'boolean',
            'plafond_credit' => 'decimal:2',
        ];
    }

    public function commercial() { return $this->belongsTo(User::class, 'commercial_id'); }
    public function tarifs() { return $this->hasMany(Tarif::class); }

    public function categorie() { return $this->belongsTo(CategorieTiers::class, 'categorie_id'); }
}
