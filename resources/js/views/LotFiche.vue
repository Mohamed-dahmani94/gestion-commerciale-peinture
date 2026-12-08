<template>
    <div v-if="lot" class="space-y-4">
        <div class="card">
            <div class="flex flex-wrap items-start gap-3">
                <span class="h-12 w-12 shrink-0 rounded-lg ring-1 ring-slate-300" :style="{ background: lot.couleur_hex || '#ccc' }"></span>
                <div class="flex-1">
                    <h1 class="h1">{{ lot.numero }} <StatutBadge :statut="lot.statut" /></h1>
                    <p class="text-sm">{{ ar ? lot.produit_ar || lot.produit : lot.produit }}<template v-if="lot.couleur"> — {{ ar ? lot.couleur_ar || lot.couleur : lot.couleur }}</template>
                        <span v-if="lot.type === 'fabrication'" class="badge ms-1">{{ t('Fabriqué') }}</span><span v-else-if="lot.nature === 'negoce'" class="badge ms-1">{{ t('Négoce') }}</span><span v-else-if="lot.nature === 'matiere'" class="badge ms-1">{{ t('Matière première') }}</span>
                        <b v-if="lot.format">· {{ lot.format }} ({{ fmt.n(lot.poids_unitaire_kg) }} kg)</b></p>
                    <p class="text-xs text-slate-500">
                        <template v-if="lot.numero_lot_fournisseur">{{ t('N° lot fournisseur') }} : {{ lot.numero_lot_fournisseur }} · </template>
                        {{ t('Fabriqué le') }} {{ fmt.date(lot.date_fabrication) }} · {{ t('DLU') }} {{ fmt.date(lot.dlu) || '—' }}
                    </p>
                    <p v-if="lot.motif_blocage" class="mt-1 text-sm font-semibold text-red-700"><Icone nom="bloque" :size="16" /> {{ lot.motif_blocage }}</p>
                </div>
                <div class="text-end">
                    <div class="text-2xl font-bold">{{ fmt.n(lot.stock) }}</div>
                    <div class="text-xs text-slate-500">{{ lot.unite === 'kg' ? 'kg' : (lot.nature === 'negoce' ? t('unités') : t('bidons')) }} / {{ fmt.n(lot.quantite_initiale) }}</div>
                </div>
            </div>

            <div class="no-print mt-3 flex flex-wrap gap-2">
                <router-link v-if="aRole('ouvrier')" :to="`/lots/${lot.id}/rappel`" class="btn-secondary btn-sm"><Icone nom="recherche" :size="16" /> {{ t('Clients concernés') }}</router-link>
                <router-link v-if="aRole('ouvrier') && lot.type === 'interne'" :to="`/lots/${lot.id}/etiquettes`" class="btn-secondary btn-sm"><Icone nom="lots" :size="16" /> {{ t('Étiquettes') }}</router-link>
                <button v-if="aRole('ouvrier') && lot.statut === 'disponible'" class="btn-danger btn-sm" @click="bloquer"><Icone nom="bloque" :size="16" /> {{ t('Bloquer') }}</button>
                <button v-if="aRole() && lot.statut === 'bloque'" class="btn-success btn-sm" @click="debloquer">{{ t('Débloquer') }}</button>
            </div>
            <Message :texte="msg.texte" :type="msg.type" />
        </div>

        <div v-if="lot.emplacements.length && aRole('ouvrier', 'commercial')" class="card">
            <h2 class="h2 mb-2">{{ t('Emplacements') }}</h2>
            <table class="table">
                <tbody><tr v-for="e in lot.emplacements" :key="e.emplacement_id"><td>{{ e.emplacement }}</td><td>{{ e.type === 'quarantaine' ? t('Quarantaine') : '' }}</td><td class="text-end font-semibold">{{ fmt.n(e.quantite) }}</td></tr></tbody>
            </table>
        </div>

        <div class="card">
            <h2 class="h2 mb-2">{{ t('Origine') }}</h2>
            <p v-if="lot.amont.conditionnement" class="mb-2 text-sm">
                {{ t('Conditionnement') }} {{ lot.amont.conditionnement.numero }} — {{ fmt.date(lot.amont.conditionnement.date) }} — {{ lot.amont.conditionnement.par }}
            </p>
            <p v-for="f in lot.amont.fabrications" :key="f.id" class="mb-2 flex flex-wrap items-center gap-1.5 text-sm">
                <Icone nom="fabrication" :size="15" class="text-brand-600" /> {{ t('Fabrication') }} <b>{{ f.numero }}</b> ({{ f.lot }}) — {{ fmt.date(f.date) }} — {{ fmt.n(f.quantite_kg) }} kg<template v-if="f.par"> — {{ f.par }}</template>
            </p>
            <div v-if="lot.amont.composition.length" class="mb-3 text-sm">
                <b>{{ t('Composition') }} :</b>
                <div class="mt-1 flex flex-wrap gap-1.5">
                    <router-link v-for="c in lot.amont.composition" :key="c.lot" :to="`/lots/${c.lot_id}`" class="chip text-xs">
                        <span class="font-mono">{{ c.lot }}</span><span v-if="c.article && lot.type === 'fabrication'">{{ c.article }}</span> · {{ fmt.n(c.quantite_kg) }} kg
                    </router-link>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ t('Lot') }}</th><th>{{ t('N° lot fournisseur') }}</th><th>{{ t('Fournisseur') }}</th><th>{{ t('Réception') }}</th><th>{{ t('DLU') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="o in lot.amont.origines_fournisseur" :key="o.lot">
                            <td>{{ o.lot }} <StatutBadge v-if="o.statut === 'bloque'" statut="bloque" /></td>
                            <td class="font-semibold">{{ o.numero_lot_fournisseur }}</td>
                            <td>{{ o.fournisseur }}<div class="text-xs text-slate-500">{{ o.fournisseur_telephone }}</div></td>
                            <td>{{ o.reception }}<div class="text-xs text-slate-500">{{ fmt.date(o.date_reception) }} {{ o.reference_fournisseur }}</div></td>
                            <td>{{ fmt.date(o.dlu) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <p v-else class="text-slate-500">{{ erreur || t('Chargement...') }}</p>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { aRole, get, post } from '../api';
import { i18n, t } from '../i18n';
import Message from '../components/Message.vue';
import StatutBadge from '../components/StatutBadge.vue';

const props = defineProps({ id: [String, Number] });
const lot = ref(null);
const erreur = ref('');
const msg = reactive({ texte: '', type: 'ok' });
const ar = computed(() => i18n.locale === 'ar');

async function charger() {
    try { lot.value = await get(`lots/${props.id}`); } catch (e) { erreur.value = e.message; }
}
watch(() => props.id, charger, { immediate: true });

async function bloquer() {
    const motif = prompt(t('Motif'));
    if (!motif) return;
    const cascade = confirm(t('Bloquer ce lot et tous les lots issus de lui') + ' ?');
    try {
        const r = await post(`lots/${lot.value.id}/bloquer`, { motif, cascade });
        Object.assign(msg, { texte: `${t('Bloqué')} : ${r.lots_bloques.join(', ')}`, type: 'ok' });
        charger();
    } catch (e) { Object.assign(msg, { texte: e.message, type: 'erreur' }); }
}

async function debloquer() {
    if (!confirm(t('Débloquer') + ' ?')) return;
    try { await post(`lots/${lot.value.id}/debloquer`); charger(); } catch (e) { Object.assign(msg, { texte: e.message, type: 'erreur' }); }
}
</script>
