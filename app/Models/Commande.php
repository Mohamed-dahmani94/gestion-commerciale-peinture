<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Commande extends Model
{
    protected $table = 'commandes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'a_facturer' => 'boolean',
            'saisie_hors_ligne' => 'boolean',
            'total_ttc' => 'decimal:2',
        ];
    }

    public function lignes() { return $this->hasMany(CommandeLigne::class); }
    public function client() { return $this->belongsTo(Client::class); }
    public function commercial() { return $this->belongsTo(User::class, 'commercial_id'); }
    public function bonsLivraison() { return $this->hasMany(BonLivraison::class); }
}
