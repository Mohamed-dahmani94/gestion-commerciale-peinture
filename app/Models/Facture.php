<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Facture client : regroupe des BL livrés « à facturer » d'un même client. Prix TTC, TVA extraite. */
class Facture extends Model
{
    protected $table = 'factures';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'taux_tva' => 'decimal:4',
            'total_ht' => 'decimal:2',
            'total_tva' => 'decimal:2',
            'total_ttc' => 'decimal:2',
        ];
    }

    public function client() { return $this->belongsTo(Client::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function bonsLivraison() { return $this->hasMany(BonLivraison::class); }
}
