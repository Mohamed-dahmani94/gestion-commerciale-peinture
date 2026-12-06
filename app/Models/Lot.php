<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lot extends Model
{
    public const FOURNISSEUR = 'fournisseur';

    public const INTERNE = 'interne';

    public const DISPONIBLE = 'disponible';

    public const BLOQUE = 'bloque';

    protected $table = 'lots';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date_fabrication' => 'date',
            'dlu' => 'date',
            'quantite_initiale' => 'decimal:3',
            'poids_unitaire_kg' => 'decimal:3',
            'bloque_le' => 'datetime',
        ];
    }

    public function article() { return $this->belongsTo(Article::class); }
    public function format() { return $this->belongsTo(Format::class); }
    public function fournisseur() { return $this->belongsTo(Fournisseur::class); }
    public function receptionLigne() { return $this->belongsTo(ReceptionLigne::class); }
    public function conditionnement() { return $this->belongsTo(Conditionnement::class); }
    public function stocks() { return $this->hasMany(Stock::class); }

    /** Lots sources (amont) avec les kg utilisés. */
    public function origines() { return $this->hasMany(LotOrigine::class, 'lot_id'); }

    /** Lots produits à partir de ce lot (aval). */
    public function derives() { return $this->hasMany(LotOrigine::class, 'source_lot_id'); }

    public function estBloque(): bool
    {
        return $this->statut === self::BLOQUE;
    }

    public function stockTotal(): float
    {
        return (float) $this->stocks()->sum('quantite');
    }

    /** Contenu du QR code / code-barres imprimé sur l'étiquette. */
    public function codeEtiquette(): string
    {
        return $this->numero;
    }
}
