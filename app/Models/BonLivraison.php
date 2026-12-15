<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BonLivraison extends Model
{
    protected $table = 'bons_livraison';

    protected $guarded = ['id'];

    // Lourde : chargée seulement sur la fiche du BL
    protected $hidden = ['signature_data'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'a_facturer' => 'boolean',
            'livre_le' => 'datetime',
            'total_ttc' => 'decimal:2',
        ];
    }

    public function lignes() { return $this->hasMany(BlLigne::class); }
    public function client() { return $this->belongsTo(Client::class); }
    public function commande() { return $this->belongsTo(Commande::class); }
    public function facture() { return $this->belongsTo(Facture::class); }
    public function livreur() { return $this->belongsTo(User::class, 'livreur_id'); }
}
