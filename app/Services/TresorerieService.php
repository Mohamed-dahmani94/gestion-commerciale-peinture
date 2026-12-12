<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\CategorieTresorerie;
use App\Models\CompteTresorerie;
use App\Models\Fournisseur;
use App\Models\MouvementTresorerie;
use App\Models\Reception;
use App\Models\Reglement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Trésorerie : chaque entrée ou sortie d'argent est un mouvement sur un compte
 * (caisse, chèques à encaisser, banque). Les règlements clients y arrivent tout seuls ;
 * le reste (dépenses, paiements fournisseurs, virements entre comptes...) est saisi ici.
 */
class TresorerieService
{
    /** Types saisis à la main, et leur sens (+1 entrée, -1 sortie, 0 au choix). */
    public const SENS = [
        'depense' => -1, 'paiement_fournisseur' => -1, 'retrait' => -1,
        'recette' => 1, 'apport' => 1, 'ajustement' => 0,
    ];

    public function __construct(private Numerotation $num) {}

    /**
     * Compte qui reçoit l'argent d'un mode de paiement : la caisse personnelle de l'utilisateur
     * pour les espèces (commercial, livreur), sinon le compte réglé par défaut pour ce mode.
     */
    public function compteParDefaut(string $mode, ?User $user = null): CompteTresorerie
    {
        if ($mode === 'especes' && $user) {
            $perso = CompteTresorerie::where('user_id', $user->id)->where('type', 'caisse')->where('actif', true)->first();
            if ($perso) {
                return $perso;
            }
        }

        return CompteTresorerie::where('usage', $mode)->where('actif', true)->orderBy('id')->first()
            ?? CompteTresorerie::where('actif', true)->orderBy('id')->first()
            ?? CompteTresorerie::create(['code' => 'CAISSE', 'nom' => 'Caisse principale', 'type' => 'caisse', 'usage' => 'especes']);
    }

    /** Appelé à la création de tout règlement client (montant négatif = remboursement). */
    public function depuisReglement(Reglement $r): MouvementTresorerie
    {
        if ($m = MouvementTresorerie::where('reglement_id', $r->id)->first()) {
            return $m;
        }

        return MouvementTresorerie::create([
            'uuid' => (string) Str::uuid(),
            'numero' => $this->num->document('TR', 5, Carbon::parse($r->date)),
            'compte_id' => $this->compteParDefaut($r->mode, $r->user)->id,
            'date' => $r->date,
            'montant' => $r->montant,
            'type' => (float) $r->montant >= 0 ? 'encaissement' : 'remboursement',
            'client_id' => $r->client_id,
            'reglement_id' => $r->id,
            'mode' => $r->mode,
            'reference' => $r->cheque_numero ?: null,
            'libelle' => $r->numero,
            'user_id' => $r->user_id,
        ]);
    }

    /**
     * Opération simple : dépense, recette, paiement fournisseur, apport, retrait, ajustement.
     * $data = { type, compte_id, date, montant (> 0, ou signé pour un ajustement), categorie_id?,
     *           fournisseur_id?, mode?, reference?, libelle?, uuid? }
     */
    public function operation(array $data, User $user): MouvementTresorerie
    {
        if (! empty($data['uuid']) && ($m = MouvementTresorerie::where('uuid', $data['uuid'])->first())) {
            return $m;
        }
        $type = $data['type'];
        if (! array_key_exists($type, self::SENS)) {
            throw new RegleMetier("Type d'opération inconnu : {$type}.");
        }
        $montant = round((float) $data['montant'], 2);
        if ($montant == 0 || (self::SENS[$type] !== 0 && $montant < 0)) {
            throw new RegleMetier('Le montant doit être positif.');
        }
        $signe = self::SENS[$type] === 0 ? $montant : self::SENS[$type] * $montant;

        if ($type === 'paiement_fournisseur' && empty($data['fournisseur_id'])) {
            throw new RegleMetier('Choisissez le fournisseur payé.');
        }
        $receptionId = $type === 'paiement_fournisseur' ? ($data['reception_id'] ?? null) : null;
        if ($receptionId) {
            $reception = Reception::find($receptionId);
            if (! $reception || (int) $reception->fournisseur_id !== (int) $data['fournisseur_id']) {
                throw new RegleMetier('Cette réception n\'est pas de ce fournisseur.');
            }
            $reste = $this->resteReception($reception);
            if ($montant > $reste + 0.004) {
                throw new RegleMetier(sprintf('Il reste %s DA à payer sur la réception %s.', number_format($reste, 2, ',', ' '), $reception->numero));
            }
        }
        if (in_array($type, ['depense', 'recette'], true)) {
            $cat = CategorieTresorerie::find($data['categorie_id'] ?? null);
            if (! $cat) {
                throw new RegleMetier('Choisissez une catégorie.');
            }
            if ($cat->sens !== ($type === 'depense' ? 'sortie' : 'entree')) {
                throw new RegleMetier("La catégorie « {$cat->nom} » ne correspond pas à une ".($type === 'depense' ? 'dépense' : 'recette').'.');
            }
        }

        return DB::transaction(function () use ($data, $user, $type, $signe, $receptionId) {
            $compte = CompteTresorerie::lockForUpdate()->findOrFail($data['compte_id']);
            $date = Carbon::parse($data['date'] ?? now());
            $this->verifierProvision($compte, $signe);

            $m = MouvementTresorerie::create([
                'uuid' => $data['uuid'] ?? (string) Str::uuid(),
                'numero' => $this->num->document('TR', 5, $date),
                'compte_id' => $compte->id,
                'date' => $date->toDateString(),
                'montant' => $signe,
                'type' => $type,
                'categorie_id' => in_array($type, ['depense', 'recette'], true) ? $data['categorie_id'] : null,
                'fournisseur_id' => $type === 'paiement_fournisseur' ? $data['fournisseur_id'] : null,
                'reception_id' => $receptionId,
                'mode' => $data['mode'] ?? $this->modeDuCompte($compte),
                'reference' => $data['reference'] ?? null,
                'libelle' => $data['libelle'] ?? null,
                'user_id' => $user->id,
            ]);
            Journal::log("tresorerie.{$type}", $m, ['montant' => $signe], $user->id);

            return $m->load('compte', 'categorie', 'fournisseur');
        });
    }

    /** Virement interne (versement de la caisse à la banque, remise de chèques...). */
    public function virement(array $data, User $user): array
    {
        if ((int) $data['de'] === (int) $data['vers']) {
            throw new RegleMetier('Choisissez deux comptes différents.');
        }
        $montant = round((float) $data['montant'], 2);
        if ($montant <= 0) {
            throw new RegleMetier('Le montant doit être positif.');
        }

        return DB::transaction(function () use ($data, $user, $montant) {
            $de = CompteTresorerie::lockForUpdate()->findOrFail($data['de']);
            $vers = CompteTresorerie::lockForUpdate()->findOrFail($data['vers']);
            $this->verifierProvision($de, -$montant);
            $date = Carbon::parse($data['date'] ?? now());
            $lien = (string) Str::uuid();
            $libelle = $data['libelle'] ?? null;
            $commun = ['date' => $date->toDateString(), 'type' => 'virement', 'transfert' => $lien, 'reference' => $data['reference'] ?? null, 'user_id' => $user->id];

            $sortie = MouvementTresorerie::create($commun + [
                'uuid' => (string) Str::uuid(), 'numero' => $this->num->document('TR', 5, $date), 'compte_id' => $de->id,
                'montant' => -$montant, 'mode' => $this->modeDuCompte($de), 'libelle' => $libelle ?: "Vers {$vers->nom}",
            ]);
            $entree = MouvementTresorerie::create($commun + [
                'uuid' => (string) Str::uuid(), 'numero' => $this->num->document('TR', 5, $date), 'compte_id' => $vers->id,
                'montant' => $montant, 'mode' => $this->modeDuCompte($vers), 'libelle' => $libelle ?: "Depuis {$de->nom}",
            ]);
            Journal::log('tresorerie.virement', $sortie, ['montant' => $montant, 'vers' => $vers->code], $user->id);

            return [$sortie, $entree];
        });
    }

    /** Annule une opération saisie à la main (les règlements clients s'annulent côté client). */
    public function annuler(MouvementTresorerie $m, User $user): MouvementTresorerie
    {
        if ($m->annule) {
            return $m;
        }
        if (! in_array($m->type, MouvementTresorerie::MANUELS, true)) {
            throw new RegleMetier('Ce mouvement vient d\'un règlement client : il ne s\'annule pas depuis la trésorerie.');
        }

        return DB::transaction(function () use ($m, $user) {
            $lot = $m->transfert ? MouvementTresorerie::where('transfert', $m->transfert)->get() : collect([$m]);
            foreach ($lot as $x) {
                // Annuler une entrée retire de l'argent : la caisse doit pouvoir le rendre
                if ((float) $x->montant > 0) {
                    $this->verifierProvision(CompteTresorerie::lockForUpdate()->find($x->compte_id), -(float) $x->montant);
                }
                $x->update(['annule' => true, 'annule_par' => $user->id, 'annule_le' => now()]);
            }
            Journal::log('tresorerie.annule', $m, [], $user->id);

            return $m->fresh();
        });
    }

    /** Une caisse ou le portefeuille de chèques ne peut pas descendre sous zéro (une banque, si). */
    public function verifierProvision(CompteTresorerie $compte, float $variation): void
    {
        if ($variation >= 0 || $compte->type === 'banque') {
            return;
        }
        $solde = $compte->solde();
        if ($solde + $variation < -0.004) {
            throw new RegleMetier(sprintf('Solde insuffisant sur « %s » : %s DA disponibles.', $compte->nom, number_format($solde, 2, ',', ' ')));
        }
    }

    private function modeDuCompte(CompteTresorerie $c): string
    {
        return ['caisse' => 'especes', 'cheques' => 'cheque', 'banque' => 'virement'][$c->type] ?? 'especes';
    }

    /** Paiements non annulés rattachés à chaque réception : [reception_id => montant payé]. */
    public function payeParReception(array $receptionIds): array
    {
        if (! $receptionIds) {
            return [];
        }

        return MouvementTresorerie::whereIn('reception_id', $receptionIds)->where('type', 'paiement_fournisseur')->where('annule', false)
            ->groupBy('reception_id')->selectRaw('reception_id, -SUM(montant) as s')->pluck('s', 'reception_id')
            ->map(fn ($v) => round((float) $v, 2))->all();
    }

    /** Ce qui reste à payer sur une réception (montant moins les paiements qui lui sont rattachés). */
    public function resteReception(Reception $r): float
    {
        $paye = $this->payeParReception([$r->id])[$r->id] ?? 0;

        return round(max(0, (float) $r->montant_ttc - $paye), 2);
    }

    /** Achats, paiements et solde d'un fournisseur (solde > 0 = on lui doit de l'argent). */
    public function compteFournisseur(Fournisseur|int $f): array
    {
        $id = $f instanceof Fournisseur ? $f->id : $f;
        $achats = (float) DB::table('receptions')->where('fournisseur_id', $id)->sum('montant_ttc');
        $payes = -(float) MouvementTresorerie::where('fournisseur_id', $id)->where('type', 'paiement_fournisseur')->where('annule', false)->sum('montant');

        return ['achats' => round($achats, 2), 'paiements' => round($payes, 2), 'solde' => round($achats - $payes, 2)];
    }

    /** Relevé chronologique : réceptions au débit, paiements au crédit, solde cumulé. */
    public function releveFournisseur(Fournisseur $f): array
    {
        $lignes = [];
        foreach ($f->receptions()->orderBy('date')->orderBy('id')->get() as $r) {
            $lignes[] = ['date' => $r->date->toDateString(), 'tri' => 'a'.$r->id, 'type' => 'reception', 'id' => $r->id, 'numero' => $r->numero,
                'libelle' => $r->reference_fournisseur ? "Réf. {$r->reference_fournisseur}" : null, 'debit' => (float) $r->montant_ttc, 'credit' => 0.0];
        }
        foreach ($f->paiements()->with('compte:id,nom', 'reception:id,numero')->where('annule', false)->get() as $p) {
            $lignes[] = ['date' => $p->date->toDateString(), 'tri' => 'b'.$p->id, 'type' => 'paiement', 'id' => $p->id, 'numero' => $p->numero,
                'libelle' => trim(($p->compte->nom ?? '').($p->reference ? " · {$p->reference}" : '').($p->reception ? " · {$p->reception->numero}" : '')),
                'debit' => 0.0, 'credit' => -(float) $p->montant];
        }
        usort($lignes, fn ($a, $b) => [$a['date'], $a['tri']] <=> [$b['date'], $b['tri']]);
        $solde = 0;
        foreach ($lignes as &$l) {
            $solde += $l['debit'] - $l['credit'];
            $l['solde'] = round($solde, 2);
            unset($l['tri']);
        }

        return $lignes;
    }
}
