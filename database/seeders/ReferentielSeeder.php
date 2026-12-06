<?php

namespace Database\Seeders;

use App\Models\Composant;
use App\Models\Depot;
use App\Models\Format;
use Illuminate\Database\Seeder;

/** Données de base : formats de bidons, emballages, dépôt principal. */
class ReferentielSeeder extends Seeder
{
    public function run(): void
    {
        $formats = [
            ['500G', '500 g', 0.5],
            ['1KG', '1 kg', 1],
            ['15KG', '15 kg', 15],
            ['20KG', '20 kg', 20],
            ['25KG', '25 kg', 25],
            ['LIBRE', 'Libre', null],
        ];
        foreach ($formats as $i => [$code, $libelle, $poids]) {
            $format = Format::firstOrCreate(['code' => $code], ['libelle' => $libelle, 'poids_kg' => $poids, 'ordre' => $i]);
            if ($poids !== null) {
                $bidon = Composant::firstOrCreate(['code' => 'BID-'.$code], ['nom' => "Bidon vide {$libelle}"]);
                $couvercle = Composant::firstOrCreate(['code' => 'COU-'.$code], ['nom' => "Couvercle {$libelle}"]);
                $format->composants()->syncWithoutDetaching([$bidon->id => ['quantite' => 1], $couvercle->id => ['quantite' => 1]]);
            }
        }
        $etiquette = Composant::firstOrCreate(['code' => 'ETIQ'], ['nom' => 'Étiquette lot']);
        foreach (Format::all() as $f) {
            $f->composants()->syncWithoutDetaching([$etiquette->id => ['quantite' => 1]]);
        }

        $depot = Depot::firstOrCreate(['code' => 'D1'], ['nom' => 'Dépôt principal']);
        foreach ([['A1', 'Allée A - 1', 'stockage'], ['VRAC', 'Zone vrac', 'stockage'],
            ['EMB', 'Emballages', 'stockage'], ['QUAR', 'Quarantaine', 'quarantaine']] as [$c, $l, $t]) {
            $depot->emplacements()->firstOrCreate(['code' => $c], ['libelle' => $l, 'type' => $t]);
        }
    }
}
