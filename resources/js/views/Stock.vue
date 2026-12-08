<template>
    <div class="space-y-3">
        <h1 class="h1">{{ t('Stock') }}</h1>
        <div class="no-print scroll-fin -mx-3 flex gap-2 overflow-x-auto px-3 pb-1 md:mx-0 md:flex-wrap md:px-0">
            <button v-for="o in onglets" :key="o.k" class="chip flex-none" :class="onglet === o.k && 'chip-actif'" @click="onglet = o.k; charger()">{{ t(o.l) }}</button>
        </div>
        <div v-if="onglet === 'mouvements'" class="card flex flex-wrap gap-2">
            <div class="onglets w-full sm:w-auto">
                <button v-for="o in sens" :key="o.k" type="button" :class="filtre.sens === o.k && 'actif'" @click="filtre.sens = o.k; charger()">{{ t(o.l) }}</button>
            </div>
            <select v-model="filtre.categorie" class="input w-auto" @change="charger">
                <option value="">{{ t('Tout le stock') }}</option>
                <option value="vrac">{{ t('Vrac') }}</option>
                <option value="fini">{{ t('Produits finis') }}</option>
                <option value="emballage">{{ t('Emballages') }}</option>
            </select>
            <input v-model="q" class="input min-w-40 flex-1" :placeholder="t('Lot, n° fournisseur, emballage...')" @keyup.enter="charger" />
        </div>
        <div v-else-if="onglet !== 'synthese'" class="card flex flex-wrap gap-2">
            <input v-model="q" class="input flex-1" :placeholder="t('Rechercher...')" @keyup.enter="charger" />
            <select v-model="depot" class="input w-auto" @change="charger">
                <option :value="null">{{ t('Dépôt') }} : {{ t('Tous') }}</option>
                <option v-for="d in ref.depots" :key="d.id" :value="d.id">{{ d.code }}</option>
            </select>
        </div>

        <div class="card overflow-x-auto">
            <p v-if="charge" class="text-sm text-slate-500">{{ t('Chargement...') }}</p>
            <template v-else-if="onglet === 'synthese'">
            <template v-for="g in groupesVrac" :key="g.cle">
                <h2 class="h2 mb-2">{{ t(g.titre) }}</h2>
                <table class="table mb-5">
                    <thead><tr><th>{{ t('Produit') }}</th><th>{{ t('Couleur') }}</th><th class="text-end">{{ t('Lots') }}</th><th class="text-end">kg</th></tr></thead>
                    <tbody><tr v-for="r in g.lignes" :key="r.article_id" class="cursor-pointer hover:bg-slate-50" @click="onglet = 'fournisseur'; q = ''; charger()">
                        <td>{{ loc(r.produit, r.produit_ar) }}</td>
                        <td><template v-if="r.couleur"><span class="me-1 inline-block h-3 w-3 rounded-sm ring-1 ring-slate-300" :style="{ background: r.hex || '#fff' }"></span>{{ loc(r.couleur, r.couleur_ar) }}</template><span v-else class="text-slate-400">—</span></td>
                        <td class="text-end tabular">{{ r.lots }}</td>
                        <td class="text-end font-semibold tabular">{{ fmt.n(r.kg, 1) }}</td>
                    </tr></tbody>
                </table>
            </template>
            <h2 v-if="groupesVrac.length" class="h2 mb-2">{{ t('Prêt à vendre (bidons et négoce)') }}</h2>
            <table class="table">
                <thead><tr><th>{{ t('Produit') }}</th><th>{{ t('Couleur') }}</th><th>{{ t('Format') }}</th><th class="text-end">{{ t('Quantité') }}</th></tr></thead>
                <tbody><tr v-for="r in lignes" :key="r.article_id + '-' + r.format_id">
                    <td>{{ loc(r.produit, r.produit_ar) }}</td>
                    <td><template v-if="r.couleur"><span class="me-1 inline-block h-3 w-3 rounded-sm ring-1 ring-slate-300" :style="{ background: r.hex || '#fff' }"></span>{{ loc(r.couleur, r.couleur_ar) }}</template><span v-else class="text-slate-400">—</span></td>
                    <td>{{ r.format }}</td><td class="text-end font-semibold">{{ fmt.n(r.quantite, 0) }}</td>
                </tr></tbody>
            </table>
            </template>
            <ul v-else-if="onglet === 'mouvements'" class="-my-1 divide-y divide-slate-100">
                <li v-for="m in lignes" :key="m.id" class="flex items-center gap-3 py-2.5">
                    <span class="flex size-9 flex-none items-center justify-center rounded-xl" :class="Number(m.quantite) > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700'">
                        <Icone :nom="Number(m.quantite) > 0 ? 'hausse' : 'baisse'" :size="16" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-medium">
                            {{ t(TYPES[m.type] || m.type) }}
                            <span v-if="m.document_numero" class="font-mono text-xs text-slate-500">· {{ m.document_numero }}</span>
                        </div>
                        <div class="truncate text-xs text-slate-500">
                            <router-link v-if="m.lot" :to="`/lots/${m.lot.id}`" class="lien font-mono">{{ m.lot.numero }}</router-link>
                            <span v-if="m.lot?.article"> · {{ articleLibelle(m.lot.article) }} · {{ m.lot.format?.libelle ?? t('Vrac') }}</span>
                            <span v-if="m.composant">{{ m.composant.nom }}</span>
                            · {{ m.emplacement?.depot?.code }}/{{ m.emplacement?.code }} · {{ fmt.date(m.created_at) }}<span v-if="m.user"> · {{ m.user.name }}</span>
                        </div>
                    </div>
                    <div class="flex-none text-end font-semibold tabular" :class="Number(m.quantite) > 0 ? 'text-emerald-700' : 'text-red-700'">
                        {{ Number(m.quantite) > 0 ? '+' : '' }}{{ fmt.n(m.quantite, m.lot?.type === 'interne' || m.composant ? 0 : 1) }}
                        <span class="text-xs font-normal text-slate-500">{{ m.composant ? t('pcs') : (m.lot?.type === 'interne' ? t('unités') : 'kg') }}</span>
                    </div>
                </li>
                <li v-if="page.suivante" class="pt-3 text-center"><button class="btn-secondary btn-sm" @click="charger(true)">{{ t('Afficher plus') }}</button></li>
            </ul>
            <table v-else-if="onglet === 'composant'" class="table">
                <thead><tr><th>{{ t('Emballages') }}</th><th>{{ t('Emplacement') }}</th><th class="text-end">{{ t('Quantité') }}</th></tr></thead>
                <tbody><tr v-for="r in lignes" :key="r.composant_id + '-' + r.emplacement_id">
                    <td>{{ r.nom }}</td><td>{{ r.depot }}/{{ r.emplacement }}</td>
                    <td class="text-end font-semibold" :class="Number(r.quantite) < 0 ? 'text-red-700' : ''">{{ fmt.n(r.quantite, 0) }}</td>
                </tr></tbody>
            </table>
            <table v-else class="table">
                <thead><tr><th>{{ t('Lot') }}</th><th>{{ t('Article') }}</th><th>{{ t('Format') }}</th><th>{{ t('Emplacement') }}</th><th>{{ t('DLU') }}</th><th class="text-end">{{ onglet === 'fournisseur' ? 'kg' : t('Bidons') }}</th><th class="no-print"></th></tr></thead>
                <tbody><tr v-for="r in lignes" :key="r.lot_id + '-' + r.emplacement_id" :class="r.statut === 'bloque' ? 'bg-red-50' : (r.type_emplacement === 'quarantaine' ? 'bg-amber-50' : '')">
                    <td><router-link :to="`/lots/${r.lot_id}`" class="lien font-semibold">{{ r.lot }}</router-link><div v-if="r.numero_lot_fournisseur" class="text-xs text-slate-500">{{ r.numero_lot_fournisseur }}</div></td>
                    <td>{{ loc(r.produit, r.produit_ar) }}<template v-if="r.couleur"> — {{ loc(r.couleur, r.couleur_ar) }}</template> <span v-if="r.type_lot === 'fabrication'" class="badge">{{ t('Fabriqué') }}</span></td>
                    <td>{{ r.format ?? t('Vrac') }}</td>
                    <td>{{ r.depot }}/{{ r.emplacement }}<span v-if="r.type_emplacement === 'quarantaine'" class="text-xs text-amber-800"> ({{ t('Quarantaine') }})</span></td>
                    <td>{{ fmt.date(r.dlu) }}</td>
                    <td class="text-end font-semibold">{{ fmt.n(r.quantite) }}</td>
                    <td class="no-print"><button class="btn-secondary btn-sm" @click="transfert = { ...r, vers: null, qte: Number(r.quantite) }">⇄</button></td>
                </tr></tbody>
            </table>
            <p v-if="!charge && !lignes.length" class="text-sm text-slate-500">{{ t('Aucun résultat') }}</p>
        </div>

        <div v-if="transfert" class="fixed inset-0 z-30 flex items-end justify-center bg-black/40 p-3 md:items-center" @click.self="transfert = null">
            <form class="card w-full max-w-md space-y-3" @submit.prevent="transferer">
                <h2 class="h2">⇄ {{ t('Transfert') }} {{ transfert.lot }}</h2>
                <p class="text-sm">{{ t('De') }} : {{ transfert.depot }}/{{ transfert.emplacement }}</p>
                <div>
                    <label class="label">{{ t('Vers') }}</label>
                    <select v-model="transfert.vers" class="input" required>
                        <option v-for="e in ref.emplacements.filter((e) => e.id !== transfert.emplacement_id)" :key="e.id" :value="e.id">{{ emplacementLibelle(e) }} ({{ e.type }})</option>
                    </select>
                </div>
                <div><label class="label">{{ t('Quantité') }}</label><input v-model.number="transfert.qte" type="number" step="0.001" min="0.001" :max="transfert.quantite" class="input" required /></div>
                <Message :texte="erreur" />
                <div class="flex gap-2"><button class="btn-primary flex-1">{{ t('Valider') }}</button><button type="button" class="btn-secondary" @click="transfert = null">{{ t('Annuler') }}</button></div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref as vref } from 'vue';
import { aRole, get, post } from '../api';
import { i18n } from '../i18n';
import { chargerRef, emplacementLibelle, ref } from '../ref';
import Message from '../components/Message.vue';
import { useRoute } from 'vue-router';

const route = useRoute();

const onglet = vref('synthese');
const onglets = computed(() => aRole('ouvrier')
    ? [{ k: 'synthese', l: 'Synthèse' }, { k: 'fournisseur', l: 'Vrac' }, { k: 'interne', l: 'Stock détaillé' }, { k: 'composant', l: 'Emballages' }, { k: 'mouvements', l: 'Mouvements' }]
    : [{ k: 'synthese', l: 'Synthèse' }]);
const lignes = vref([]);
const charge = vref(false);
const q = vref('');
const depot = vref(null);
const transfert = vref(null);
const erreur = vref('');
const loc = (fr, ar) => (i18n.locale === 'ar' && ar) ? ar : fr;
const vrac = vref([]);
const groupesVrac = computed(() => [
    { cle: 'matiere', titre: 'Matières premières', lignes: vrac.value.filter((r) => r.nature === 'matiere') },
    { cle: 'vrac', titre: 'Produits en vrac (à conditionner)', lignes: vrac.value.filter((r) => r.nature !== 'matiere') },
].filter((g) => g.lignes.length));
const filtre = reactive({ sens: '', categorie: '' });
const page = reactive({ n: 1, suivante: false });
const sens = [{ k: '', l: 'Tous' }, { k: 'entrees', l: 'Entrées' }, { k: 'sorties', l: 'Sorties' }];
const TYPES = {
    reception: 'Réception', conditionnement_consommation: 'Conditionnement (vrac utilisé)', conditionnement_production: 'Conditionnement (bidons produits)',
    conditionnement_emballage: 'Conditionnement (emballages)', livraison: 'Livraison', annulation_bl: 'Annulation de BL', retour_client: 'Retour client',
    fabrication_consommation: 'Fabrication (matières utilisées)', fabrication_production: 'Fabrication (produit obtenu)',
    transfert_entree: 'Transfert (arrivée)', transfert_sortie: 'Transfert (départ)', inventaire: 'Inventaire', rebut: 'Rebut',
};

/** Vrac regroupé par article (kg disponibles, hors lots bloqués) */
function regrouperVrac(rows) {
    const m = new Map();
    for (const r of rows) {
        if (r.statut === 'bloque') continue;
        const x = m.get(r.article_id) ?? { ...r, kg: 0, lots: new Set() };
        x.kg += Number(r.quantite); x.lots.add(r.lot_id);
        m.set(r.article_id, x);
    }
    return [...m.values()].map((x) => ({ ...x, lots: x.lots.size }));
}

async function charger(plus = false) {
    charge.value = !plus;
    try {
        if (onglet.value === 'synthese') {
            const [s, v] = await Promise.all([get('stock/synthese'), aRole('ouvrier') ? get('stock', { type: 'fournisseur' }) : []]);
            lignes.value = s.filter((r) => Number(r.quantite) > 0); vrac.value = regrouperVrac(v);
        } else if (onglet.value === 'mouvements') {
            page.n = plus ? page.n + 1 : 1;
            const r = await get('stock/mouvements', { page: page.n, q: q.value, sens: filtre.sens, categorie: filtre.categorie });
            lignes.value = plus ? [...lignes.value, ...r.data] : r.data;
            page.suivante = r.current_page < r.last_page;
        } else {
            lignes.value = await get('stock', { type: onglet.value, q: q.value, depot_id: depot.value });
        }
    } finally { charge.value = false; }
}

async function transferer() {
    erreur.value = '';
    try {
        await post('stock/transferts', { lot_id: transfert.value.lot_id, de: transfert.value.emplacement_id, vers: transfert.value.vers, quantite: transfert.value.qte });
        transfert.value = null;
        charger();
    } catch (e) { erreur.value = e.message; }
}

onMounted(() => {
    chargerRef();
    if (route.query.onglet) onglet.value = route.query.onglet;
    charger();
});
</script>
