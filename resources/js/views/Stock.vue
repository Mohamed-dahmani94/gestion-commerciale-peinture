<template>
    <div class="space-y-3">
        <h1 class="h1">{{ t('Stock') }}</h1>
        <div class="no-print scroll-fin -mx-3 flex gap-2 overflow-x-auto px-3 pb-1 md:mx-0 md:flex-wrap md:px-0">
            <button v-for="o in onglets" :key="o.k" class="chip flex-none" :class="onglet === o.k && 'chip-actif'" @click="onglet = o.k; charger()">{{ t(o.l) }}</button>
        </div>
        <div v-if="onglet !== 'synthese'" class="card flex flex-wrap gap-2">
            <input v-model="q" class="input flex-1" :placeholder="t('Rechercher...')" @keyup.enter="charger" />
            <select v-model="depot" class="input w-auto" @change="charger">
                <option :value="null">{{ t('Dépôt') }} : {{ t('Tous') }}</option>
                <option v-for="d in ref.depots" :key="d.id" :value="d.id">{{ d.code }}</option>
            </select>
        </div>

        <div class="card overflow-x-auto">
            <p v-if="charge" class="text-sm text-slate-500">{{ t('Chargement...') }}</p>
            <table v-else-if="onglet === 'synthese'" class="table">
                <thead><tr><th>{{ t('Produit') }}</th><th>{{ t('Couleur') }}</th><th>{{ t('Format') }}</th><th class="text-end">{{ t('Bidons') }}</th></tr></thead>
                <tbody><tr v-for="r in lignes" :key="r.article_id + '-' + r.format_id">
                    <td>{{ loc(r.produit, r.produit_ar) }}</td>
                    <td><span class="me-1 inline-block h-3 w-3 rounded-sm ring-1 ring-slate-300" :style="{ background: r.hex || '#fff' }"></span>{{ loc(r.couleur, r.couleur_ar) }}</td>
                    <td>{{ r.format }}</td><td class="text-end font-semibold">{{ fmt.n(r.quantite, 0) }}</td>
                </tr></tbody>
            </table>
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
                    <td>{{ loc(r.produit, r.produit_ar) }} — {{ loc(r.couleur, r.couleur_ar) }}</td>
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
import { computed, onMounted, ref as vref } from 'vue';
import { aRole, get, post } from '../api';
import { i18n } from '../i18n';
import { chargerRef, emplacementLibelle, ref } from '../ref';
import Message from '../components/Message.vue';

const onglet = vref('synthese');
const onglets = computed(() => aRole('ouvrier')
    ? [{ k: 'synthese', l: 'Synthèse' }, { k: 'interne', l: 'Stock détaillé' }, { k: 'fournisseur', l: 'Vrac' }, { k: 'composant', l: 'Emballages' }]
    : [{ k: 'synthese', l: 'Synthèse' }]);
const lignes = vref([]);
const charge = vref(false);
const q = vref('');
const depot = vref(null);
const transfert = vref(null);
const erreur = vref('');
const loc = (fr, ar) => (i18n.locale === 'ar' && ar) ? ar : fr;

async function charger() {
    charge.value = true;
    try {
        lignes.value = onglet.value === 'synthese' ? await get('stock/synthese') : await get('stock', { type: onglet.value, q: q.value, depot_id: depot.value });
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

onMounted(() => { chargerRef(); charger(); });
</script>
