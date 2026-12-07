<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reglement extends Model
{
    protected $table = 'reglements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'montant' => 'decimal:2',
            'cheque_echeance' => 'date',
            'saisie_hors_ligne' => 'boolean',
        ];
    }

    /** Tout règlement client (ou remboursement) passe aussi dans la trésorerie. */
    protected static function booted(): void
    {
        static::created(fn (Reglement $r) => app(\App\Services\TresorerieService::class)->depuisReglement($r));
    }

    public function mouvement() { return $this->hasOne(MouvementTresorerie::class); }
    public function client() { return $this->belongsTo(Client::class); }
    public function user() { return $this->belongsTo(User::class); }
}
