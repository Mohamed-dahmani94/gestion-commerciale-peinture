<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MouvementTresorerie extends Model
{
    protected $table = 'mouvements_tresorerie';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'montant' => 'decimal:2', 'annule' => 'boolean', 'annule_le' => 'datetime'];
    }

    public const MANUELS = ['paiement_fournisseur', 'depense', 'recette', 'apport', 'retrait', 'virement', 'ajustement'];

    public function compte() { return $this->belongsTo(CompteTresorerie::class, 'compte_id'); }
    public function categorie() { return $this->belongsTo(CategorieTresorerie::class, 'categorie_id'); }
    public function client() { return $this->belongsTo(Client::class); }
    public function fournisseur() { return $this->belongsTo(Fournisseur::class); }
    public function reception() { return $this->belongsTo(Reception::class); }
    public function reglement() { return $this->belongsTo(Reglement::class); }
    public function user() { return $this->belongsTo(User::class); }
}
