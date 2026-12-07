<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BonLivraison;
use App\Models\Conditionnement;
use App\Models\Reglement;
use App\Models\Retour;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tableau de bord chiffré. Ventes = BL non annulés (même règle que le solde client).
 * Le commercial ne voit que ses clients, sauf s'il a le droit « voit_tous_clients ».
 */
class StatistiqueController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date', 'after_or_equal:du'],
        ]);
        $au = CarbonImmutable::parse($data['au'] ?? 'today')->startOfDay();
        $du = CarbonImmutable::parse($data['du'] ?? $au->subDays(29))->startOfDay();
        $jours = $du->diffInDays($au) + 1;
        $prevAu = $du->subDay();
        $prevDu = $prevAu->subDays($jours - 1);

        $clientIds = $this->clientsVisibles($request->user());
        $parMois = $jours > 62;

        $courant = $this->kpis($du, $au, $clientIds);
        $precedent = $this->kpis($prevDu, $prevAu, $clientIds);

        return [
            'periode' => ['du' => $du->toDateString(), 'au' => $au->toDateString(), 'jours' => $jours, 'pas' => $parMois ? 'mois' : 'jour'],
            'precedente' => ['du' => $prevDu->toDateString(), 'au' => $prevAu->toDateString()],
            'kpis' => $courant,
            'kpis_precedents' => $precedent,
            'serie_ventes' => $this->serieVentes($du, $au, $parMois, $clientIds),
            'serie_production' => $clientIds === null ? $this->serieProduction($du, $au, $parMois) : [],
            'top_clients' => $this->topClients($du, $au, $clientIds),
            'top_articles' => $this->topArticles($du, $au, $clientIds),
            'par_format' => $this->parFormat($du, $au, $clientIds),
            'par_commercial' => $clientIds === null ? $this->parCommercial($du, $au) : [],
            'creances' => $this->creances($clientIds),
        ];
    }

    /** null = tous les clients. */
    private function clientsVisibles(User $user): ?array
    {
        if ($user->role !== User::COMMERCIAL || $user->droitCommercial('voit_tous_clients')) {
            return null;
        }

        return ClientController::visibles($user)->pluck('id')->all();
    }

    private function bl(CarbonImmutable $du, CarbonImmutable $au, ?array $clients)
    {
        return BonLivraison::query()->where('bons_livraison.statut', '!=', 'annule')
            ->whereBetween('bons_livraison.date', [$du->toDateString(), $au->toDateString().' 23:59:59'])
            ->when($clients !== null, fn ($q) => $q->whereIn('bons_livraison.client_id', $clients));
    }

    private function kpis(CarbonImmutable $du, CarbonImmutable $au, ?array $clients): array
    {
        $bl = $this->bl($du, $au, $clients);
        $ca = (float) (clone $bl)->sum('total_ttc');
        $caFacture = (float) (clone $bl)->where('a_facturer', true)->sum('total_ttc');
        $kg = (float) DB::table('bl_lignes')->joinSub((clone $bl)->select('bons_livraison.id'), 'b', 'b.id', '=', 'bl_lignes.bon_livraison_id')
            ->sum(DB::raw('bl_lignes.quantite * bl_lignes.poids_unitaire_kg'));

        $periode = [$du->toDateString(), $au->toDateString().' 23:59:59'];
        $encaisse = (float) Reglement::whereBetween('date', $periode)->where('montant', '>', 0)
            ->when($clients !== null, fn ($q) => $q->whereIn('client_id', $clients))->sum('montant');
        $retours = (float) Retour::whereBetween('date', $periode)->whereIn('statut', ['recu', 'traite'])
            ->when($clients !== null, fn ($q) => $q->whereIn('client_id', $clients))->sum('montant_ttc');

        $cond = Conditionnement::whereBetween('date', $periode);
        $conditionne = (float) (clone $cond)->sum('quantite_conditionnee_kg');
        $consomme = (float) (clone $cond)->sum('quantite_consommee_kg');

        return [
            'ca_ttc' => round($ca, 2),
            'ca_facture' => round($caFacture, 2),
            'ca_non_facture' => round($ca - $caFacture, 2),
            'nb_bl' => (clone $bl)->count(),
            'nb_clients' => (clone $bl)->distinct()->count('client_id'),
            'kg_vendus' => round($kg, 1),
            'encaissements' => round($encaisse, 2),
            'retours' => round($retours, 2),
            'taux_retour_pct' => $ca > 0 ? round($retours / $ca * 100, 1) : 0,
            'kg_conditionnes' => $clients === null ? round($conditionne, 1) : null,
            'perte_pct' => $clients === null && $consomme > 0 ? round(($consomme - $conditionne) / $consomme * 100, 2) : null,
        ];
    }

    /** Une case par jour (ou par mois), même vide, pour un axe continu. */
    private function cases(CarbonImmutable $du, CarbonImmutable $au, bool $parMois): array
    {
        $cases = [];
        $d = $parMois ? $du->startOfMonth() : $du;
        while ($d <= $au) {
            $cases[$parMois ? $d->format('Y-m') : $d->toDateString()] = 0;
            $d = $parMois ? $d->addMonth() : $d->addDay();
        }

        return $cases;
    }

    private function cle($date, bool $parMois): string
    {
        $d = CarbonImmutable::parse($date);

        return $parMois ? $d->format('Y-m') : $d->toDateString();
    }

    private function serieVentes(CarbonImmutable $du, CarbonImmutable $au, bool $parMois, ?array $clients): array
    {
        $facture = $nonFacture = $this->cases($du, $au, $parMois);
        foreach ($this->bl($du, $au, $clients)->get(['date', 'a_facturer', 'total_ttc']) as $b) {
            $k = $this->cle($b->date, $parMois);
            if ($b->a_facturer) {
                $facture[$k] += (float) $b->total_ttc;
            } else {
                $nonFacture[$k] += (float) $b->total_ttc;
            }
        }

        return array_map(fn ($k) => ['cle' => $k, 'facture' => round($facture[$k], 2), 'non_facture' => round($nonFacture[$k], 2)], array_keys($facture));
    }

    private function serieProduction(CarbonImmutable $du, CarbonImmutable $au, bool $parMois): array
    {
        $kg = $this->cases($du, $au, $parMois);
        foreach (Conditionnement::whereBetween('date', [$du->toDateString(), $au->toDateString().' 23:59:59'])->get(['date', 'quantite_conditionnee_kg']) as $c) {
            $kg[$this->cle($c->date, $parMois)] += (float) $c->quantite_conditionnee_kg;
        }

        return array_map(fn ($k) => ['cle' => $k, 'kg' => round($kg[$k], 1)], array_keys($kg));
    }

    private function topClients(CarbonImmutable $du, CarbonImmutable $au, ?array $clients): array
    {
        return $this->bl($du, $au, $clients)->join('clients', 'clients.id', '=', 'bons_livraison.client_id')
            ->groupBy('clients.id', 'clients.nom', 'clients.code')
            ->selectRaw('clients.id, clients.nom, clients.code, SUM(bons_livraison.total_ttc) as ca, COUNT(*) as nb_bl')
            ->orderByDesc('ca')->limit(10)->get()
            ->map(fn ($r) => ['id' => $r->id, 'nom' => $r->nom, 'code' => $r->code, 'ca' => round((float) $r->ca, 2), 'nb_bl' => (int) $r->nb_bl])->all();
    }

    private function lignes(CarbonImmutable $du, CarbonImmutable $au, ?array $clients)
    {
        return DB::table('bl_lignes')->joinSub($this->bl($du, $au, $clients)->select('bons_livraison.id'), 'b', 'b.id', '=', 'bl_lignes.bon_livraison_id');
    }

    private function topArticles(CarbonImmutable $du, CarbonImmutable $au, ?array $clients): array
    {
        return $this->lignes($du, $au, $clients)
            ->join('articles', 'articles.id', '=', 'bl_lignes.article_id')
            ->join('produits', 'produits.id', '=', 'articles.produit_id')
            ->leftJoin('couleurs', 'couleurs.id', '=', 'articles.couleur_id')
            ->groupBy('articles.id', 'produits.nom_fr', 'produits.nom_ar', 'couleurs.nom_fr', 'couleurs.nom_ar', 'couleurs.hex')
            ->selectRaw('articles.id, produits.nom_fr as produit, produits.nom_ar as produit_ar, couleurs.nom_fr as couleur, couleurs.nom_ar as couleur_ar, couleurs.hex, SUM(bl_lignes.montant_ttc) as ca, SUM(bl_lignes.quantite * bl_lignes.poids_unitaire_kg) as kg')
            ->orderByDesc('ca')->limit(10)->get()
            ->map(fn ($r) => ['id' => $r->id, 'produit' => $r->produit, 'produit_ar' => $r->produit_ar, 'couleur' => $r->couleur, 'couleur_ar' => $r->couleur_ar, 'hex' => $r->hex, 'ca' => round((float) $r->ca, 2), 'kg' => round((float) $r->kg, 1)])->all();
    }

    private function parFormat(CarbonImmutable $du, CarbonImmutable $au, ?array $clients): array
    {
        return $this->lignes($du, $au, $clients)
            ->join('formats', 'formats.id', '=', 'bl_lignes.format_id')
            ->groupBy('formats.id', 'formats.libelle')
            ->selectRaw('formats.id, formats.libelle, SUM(bl_lignes.quantite) as bidons, SUM(bl_lignes.quantite * bl_lignes.poids_unitaire_kg) as kg, SUM(bl_lignes.montant_ttc) as ca')
            ->orderByDesc('kg')->get()
            ->map(fn ($r) => ['id' => $r->id, 'libelle' => $r->libelle, 'bidons' => (int) $r->bidons, 'kg' => round((float) $r->kg, 1), 'ca' => round((float) $r->ca, 2)])->all();
    }

    private function parCommercial(CarbonImmutable $du, CarbonImmutable $au): array
    {
        return $this->bl($du, $au, null)->join('clients', 'clients.id', '=', 'bons_livraison.client_id')
            ->leftJoin('users', 'users.id', '=', 'clients.commercial_id')
            ->groupBy('users.id', 'users.name')
            ->selectRaw('users.id, users.name, SUM(bons_livraison.total_ttc) as ca, COUNT(DISTINCT bons_livraison.client_id) as nb_clients')
            ->orderByDesc('ca')->get()
            ->map(fn ($r) => ['id' => $r->id, 'nom' => $r->name, 'ca' => round((float) $r->ca, 2), 'nb_clients' => (int) $r->nb_clients])->all();
    }

    /** Ce que les clients doivent aujourd'hui (toutes dates confondues). */
    private function creances(?array $clients): array
    {
        $filtre = fn ($q) => $clients !== null ? $q->whereIn('client_id', $clients) : $q;
        $livre = $filtre(BonLivraison::where('statut', '!=', 'annule'))->groupBy('client_id')->selectRaw('client_id, SUM(total_ttc) as s')->pluck('s', 'client_id');
        $regle = $filtre(Reglement::query())->groupBy('client_id')->selectRaw('client_id, SUM(montant) as s')->pluck('s', 'client_id');
        $avoirs = $filtre(Retour::whereIn('statut', ['recu', 'traite']))->groupBy('client_id')->selectRaw('client_id, SUM(montant_ttc) as s')->pluck('s', 'client_id');

        $soldes = [];
        foreach ($livre->keys()->merge($regle->keys())->unique() as $id) {
            $s = round((float) ($livre[$id] ?? 0) - (float) ($regle[$id] ?? 0) - (float) ($avoirs[$id] ?? 0), 2);
            if ($s > 0) {
                $soldes[$id] = $s;
            }
        }
        arsort($soldes);
        $noms = \App\Models\Client::whereIn('id', array_keys($soldes))->get(['id', 'nom', 'code', 'plafond_credit'])->keyBy('id');
        $top = [];
        foreach (array_slice($soldes, 0, 10, true) as $id => $s) {
            $c = $noms[$id];
            $top[] = ['id' => $id, 'nom' => $c->nom, 'code' => $c->code, 'solde' => $s, 'plafond' => (float) $c->plafond_credit, 'depasse' => (float) $c->plafond_credit > 0 && $s > (float) $c->plafond_credit];
        }

        return ['total' => round(array_sum($soldes), 2), 'nb_clients' => count($soldes), 'top' => $top];
    }
}
