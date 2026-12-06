<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    protected $table = 'articles';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
            'seuil_alerte_kg' => 'decimal:3',
        ];
    }

    public function produit() { return $this->belongsTo(Produit::class); }
    public function couleur() { return $this->belongsTo(Couleur::class); }

    public function libelle(): string
    {
        return $this->produit->nom_fr.' - '.$this->couleur->nom_fr;
    }
}
