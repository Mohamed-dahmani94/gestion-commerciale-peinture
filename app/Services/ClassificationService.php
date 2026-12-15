<?php

namespace App\Services;

use App\Models\CategorieTiers;
use App\Models\Client;
use App\Models\Fournisseur;
use Illuminate\Support\Facades\DB;

/**
 * Classification des clients et des fournisseurs (note 23).
 * L'administrateur crée des catégories ; chacune a des règles (toutes doivent être vraies).
 * Au recalcul (à la demande), chaque tiers reçoit la première catégorie, dans l'ordre, dont les règles sont vraies.
 * Une catégorie choisie à la main n'est jamais remplacée par le calcul.
 */
class ClassificationService
{
    /** Critères disponibles : clé => [libellé, type] */
    public const CRITERES = [
        'client' => [
            'ca_12m' => ['Chiffre d\'affaires TTC des 12 derniers mois', 'nombre'],
            'ca_total' => ['Chiffre d\'affaires TTC depuis le début', 'nombre'],
            'nb_bl_12m' => ['Nombre de livraisons sur 12 mois', 'nombre'],
            'solde' => ['Solde dû', 'nombre'],
            'depassement_plafond' => ['Dépassement du plafond (DA)', 'nombre'],
            'jours_sans_achat' => ['Jours depuis la dernière livraison', 'nombre'],
            'jours_sans_reglement' => ['Jours depuis le dernier règlement', 'nombre'],
            'anciennete_jours' => ['Ancienneté (jours)', 'nombre'],
            'wilaya' => ['Wilaya', 'texte'],
        ],
        'fournisseur' => [
            'achats_12m' => ['Achats TTC des 12 derniers mois', 'nombre'],
            'achats_total' => ['Achats TTC depuis le début', 'nombre'],
            'nb_receptions_12m' => ['Nombre de réceptions sur 12 mois', 'nombre'],
            'solde' => ['Reste à payer', 'nombre'],
            'jours_sans_achat' => ['Jours depuis la dernière réception', 'nombre'],
            'anciennete_jours' => ['Ancienneté (jours)', 'nombre'],
        ],
    ];

    public const OPERATEURS = ['>=', '<=', '>', '<', '=', '!='];

    /** Valeur « jamais » pour un nombre de jours : plus grand que tout seuil raisonnable. */
    private const JAMAIS = 99999;

    public function __construct(private CompteClientService $comptes, private TresorerieService $tresorerie) {}

    /** @return array{total: int, par_categorie: array<int, int>, sans_categorie: int, manuels: int} */
    public function recalculer(string $type): array
    {
        $categories = CategorieTiers::where('type', $type)->where('actif', true)->orderBy('ordre')->orderBy('id')->get();
        $metriques = $type === 'client' ? $this->metriquesClients() : $this->metriquesFournisseurs();
        $modele = $type === 'client' ? Client::class : Fournisseur::class;
        $resultat = ['total' => 0, 'par_categorie' => [], 'sans_categorie' => 0, 'manuels' => 0];

        DB::transaction(function () use ($modele, $metriques, $categories, &$resultat) {
            foreach ($modele::where('actif', true)->get() as $tiers) {
                $resultat['total']++;
                if ($tiers->categorie_manuelle) {
                    $resultat['manuels']++;

                    continue;
                }
                $m = $metriques[$tiers->id] ?? [];
                $cat = $categories->first(fn ($c) => $this->correspond($c->regles ?? [], $m));
                $tiers->forceFill(['categorie_id' => $cat?->id, 'categorie_calculee_le' => now()])->save();
                $cat ? $resultat['par_categorie'][$cat->id] = ($resultat['par_categorie'][$cat->id] ?? 0) + 1 : $resultat['sans_categorie']++;
            }
        });
        Journal::log("classification.{$type}", null, $resultat);

        return $resultat;
    }

    /** Toutes les règles doivent être vraies ; une catégorie sans règle prend tout le monde. */
    public function correspond(array $regles, array $m): bool
    {
        foreach ($regles as $r) {
            $v = $m[$r['critere']] ?? null;
            $attendu = $r['valeur'] ?? null;
            if (is_string($v) || ! is_numeric($attendu)) {
                $a = mb_strtolower(trim((string) $v));
                $b = mb_strtolower(trim((string) $attendu));
                $ok = match ($r['operateur']) { '=' => $a === $b, '!=' => $a !== $b, default => false };
            } else {
                $v = (float) $v;
                $b = (float) $attendu;
                $ok = match ($r['operateur']) {
                    '>=' => $v >= $b, '<=' => $v <= $b, '>' => $v > $b, '<' => $v < $b,
                    '=' => abs($v - $b) < 0.005, '!=' => abs($v - $b) >= 0.005, default => false,
                };
            }
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** @return array<int, array<string, mixed>> */
    public function metriquesClients(): array
    {
        $an = now()->subYear()->toDateString();
        $bl = fn () => DB::table('bons_livraison')->where('statut', '!=', 'annule')->groupBy('client_id');
        $ca12 = $bl()->where('date', '>=', $an)->selectRaw('client_id, SUM(total_ttc) as s, COUNT(*) as n')->get()->keyBy('client_id');
        $caTotal = $bl()->selectRaw('client_id, SUM(total_ttc) as s, MAX(date) as d')->get()->keyBy('client_id');
        $reg = DB::table('reglements')->where('montant', '>', 0)->groupBy('client_id')->selectRaw('client_id, MAX(date) as d')->pluck('d', 'client_id');
        $jours = fn ($d) => $d ? (int) now()->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse($d)->startOfDay(), true) : self::JAMAIS;

        return Client::where('actif', true)->get()->mapWithKeys(function (Client $c) use ($ca12, $caTotal, $reg, $jours) {
            $solde = $this->comptes->solde($c);

            return [$c->id => [
                'ca_12m' => (float) ($ca12[$c->id]->s ?? 0),
                'ca_total' => (float) ($caTotal[$c->id]->s ?? 0),
                'nb_bl_12m' => (int) ($ca12[$c->id]->n ?? 0),
                'solde' => $solde,
                'depassement_plafond' => (float) $c->plafond_credit > 0 ? round(max(0, $solde - (float) $c->plafond_credit), 2) : 0.0,
                'jours_sans_achat' => $jours($caTotal[$c->id]->d ?? null),
                'jours_sans_reglement' => $jours($reg[$c->id] ?? null),
                'anciennete_jours' => $jours($c->created_at),
                'wilaya' => (string) $c->wilaya,
            ]];
        })->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function metriquesFournisseurs(): array
    {
        $an = now()->subYear()->toDateString();
        $r12 = DB::table('receptions')->where('date', '>=', $an)->groupBy('fournisseur_id')->selectRaw('fournisseur_id, SUM(montant_ttc) as s, COUNT(*) as n')->get()->keyBy('fournisseur_id');
        $rTot = DB::table('receptions')->groupBy('fournisseur_id')->selectRaw('fournisseur_id, SUM(montant_ttc) as s, MAX(date) as d')->get()->keyBy('fournisseur_id');
        $jours = fn ($d) => $d ? (int) now()->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse($d)->startOfDay(), true) : self::JAMAIS;

        return Fournisseur::where('actif', true)->get()->mapWithKeys(fn (Fournisseur $f) => [$f->id => [
            'achats_12m' => (float) ($r12[$f->id]->s ?? 0),
            'achats_total' => (float) ($rTot[$f->id]->s ?? 0),
            'nb_receptions_12m' => (int) ($r12[$f->id]->n ?? 0),
            'solde' => (float) $this->tresorerie->compteFournisseur($f)['solde'],
            'jours_sans_achat' => $jours($rTot[$f->id]->d ?? null),
            'anciennete_jours' => $jours($f->created_at),
        ]])->all();
    }
}
