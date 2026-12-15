<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Emplacement fixe d'un article (format facultatif) dans un dépôt : proposé à la réception, à la fabrication et au conditionnement. */
class EmplacementDefaut extends Model
{
    protected $table = 'emplacements_defaut';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function article() { return $this->belongsTo(Article::class); }
    public function format() { return $this->belongsTo(Format::class); }
    public function depot() { return $this->belongsTo(Depot::class); }
    public function emplacement() { return $this->belongsTo(Emplacement::class); }
}
