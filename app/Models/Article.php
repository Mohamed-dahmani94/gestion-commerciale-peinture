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

    public const FINI = 'fini';

    public const MATIERE = 'matiere';

    public const NEGOCE = 'negoce';

    public const NATURES = [self::FINI, self::MATIERE, self::NEGOCE];

    public function produit() { return $this->belongsTo(Produit::class); }
    public function couleur() { return $this->belongsTo(Couleur::class); }

    /** Vendable (commandes, tarifs) : tout sauf les matières premières. */
    public function scopeVendables($q)
    {
        return $q->where('nature', '!=', self::MATIERE);
    }

    public function libelle(): string
    {
        return $this->produit->nom_fr.($this->couleur ? ' - '.$this->couleur->nom_fr : '');
    }
}
