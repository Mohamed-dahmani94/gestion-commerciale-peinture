<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Fabrication programmée (planning de la semaine ou du mois). */
class PlanFabrication extends Model
{
    public const PREVUE = 'prevue';

    public const EN_COURS = 'en_cours';

    public const TERMINEE = 'terminee';

    public const ANNULEE = 'annulee';

    protected $table = 'plans_fabrication';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date_prevue' => 'date', 'quantite_kg' => 'decimal:3'];
    }

    public function article() { return $this->belongsTo(Article::class); }
    public function recette() { return $this->belongsTo(Recette::class); }
    public function fabrication() { return $this->belongsTo(Fabrication::class); }
    public function user() { return $this->belongsTo(User::class); }
}
