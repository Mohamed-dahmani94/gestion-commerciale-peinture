<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompteTresorerie extends Model
{
    protected $table = 'comptes_tresorerie';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['solde_initial' => 'decimal:2', 'actif' => 'boolean'];
    }

    public function user() { return $this->belongsTo(User::class); }
    public function mouvements() { return $this->hasMany(MouvementTresorerie::class, 'compte_id'); }

    /** Solde à une date (incluse), ou aujourd'hui. Les mouvements annulés ne comptent pas. */
    public function solde(?string $auDate = null): float
    {
        $q = $this->mouvements()->where('annule', false);
        if ($auDate) {
            $q->where('date', '<=', $auDate.' 23:59:59');
        }

        return round((float) $this->solde_initial + (float) $q->sum('montant'), 2);
    }
}
