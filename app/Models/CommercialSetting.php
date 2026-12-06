<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommercialSetting extends Model
{
    protected $table = 'commercial_settings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'peut_creer_client' => 'boolean',
            'voit_stock' => 'boolean',
            'voit_credit' => 'boolean',
            'peut_depasser_plafond' => 'boolean',
            'voit_tous_clients' => 'boolean',
            'remise_max_pct' => 'decimal:2',
        ];
    }

    public function user() { return $this->belongsTo(User::class); }
}
