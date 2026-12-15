<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Format prévu pour un produit, et le colisage à afficher. Un produit sans ligne accepte tous les formats. */
class ProduitFormat extends Model
{
    protected $table = 'produit_formats';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function produit() { return $this->belongsTo(Produit::class); }
    public function format() { return $this->belongsTo(Format::class); }
    public function colisage() { return $this->belongsTo(Colisage::class); }
}
