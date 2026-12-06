<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommandeLigne extends Model
{
    protected $table = 'commande_lignes';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'poids_unitaire_kg' => 'decimal:3',
            'prix_unitaire_ttc' => 'decimal:2',
            'remise_pct' => 'decimal:2',
            'montant_ttc' => 'decimal:2',
        ];
    }

    public function commande() { return $this->belongsTo(Commande::class); }
    public function article() { return $this->belongsTo(Article::class); }
    public function format() { return $this->belongsTo(Format::class); }
}
