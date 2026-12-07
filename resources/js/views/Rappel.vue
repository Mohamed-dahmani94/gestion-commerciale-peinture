<template>
    <div v-if="d" class="space-y-4">
        <div class="card">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="h1 flex-1">{{ t('Rappel de lot') }} {{ d.lot.numero }}
                    <span v-if="d.lot.numero_lot_fournisseur" class="text-base font-normal text-slate-500">({{ d.lot.numero_lot_fournisseur }})</span>
                </h1>
                <button class="btn-secondary btn-sm no-print" @click="exporter"><Icone nom="telecharger" :size="16" /> {{ t('Exporter (CSV)') }}</button>
                <button class="btn-secondary btn-sm no-print" @click="print()"><Icone nom="imprimer" :size="16" /> {{ t('Imprimer') }}</button>
            </div>
            <p class="text-sm">{{ d.lot.produit }} — {{ d.lot.couleur }} · <StatutBadge :statut="d.lot.statut" /></p>
            <p class="mt-2 text-lg font-bold">{{ d.nb_clients }} {{ t('Clients concernés') }}</p>
            <p class="text-xs text-slate-500">{{ t('Lots') }} : {{ d.lots_concernes.map((l) => l.numero).join(', ') }}</p>
        </div>

        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ t('Client') }}</th><th>{{ t('Téléphone') }}</th><th>{{ t('Bidons') }}</th><th>kg</th><th>{{ t('BL') }}</th></tr></thead>
                <tbody>
                    <tr v-for="c in d.clients" :key="c.client_id">
                        <td><b>{{ c.nom }}</b><div class="text-xs text-slate-500">{{ c.code }} · {{ c.adresse }}</div></td>
                        <td><a v-if="c.telephone" :href="`tel:${c.telephone}`" class="lien">{{ c.telephone }}</a></td>
                        <td class="font-semibold">{{ c.quantite_bidons }}</td>
                        <td>{{ fmt.n(c.quantite_kg) }}</td>
                        <td class="text-xs">
                            <div v-for="l in c.livraisons" :key="l.bl_id + l.lot">
                                <router-link :to="`/bl/${l.bl_id}`" class="lien">{{ l.bl_numero }}</router-link> {{ fmt.date(l.date) }} · {{ l.lot }} × {{ l.quantite }}
                            </div>
                            <div v-for="r in c.retours" :key="r.numero" class="text-amber-800">↩ {{ r.numero }} · {{ r.lot_numero }} × {{ r.quantite }}</div>
                        </td>
                    </tr>
                    <tr v-if="!d.clients.length"><td colspan="5" class="text-slate-500">{{ t('Aucun résultat') }}</td></tr>
                </tbody>
            </table>
        </div>

        <div class="card">
            <h2 class="h2 mb-2">{{ t('Stock restant') }}</h2>
            <table class="table">
                <tbody>
                    <tr v-for="s in d.stock_restant" :key="s.lot + s.emplacement"><td>{{ s.lot }}</td><td>{{ s.depot }}/{{ s.emplacement }}</td><td>{{ s.type === 'quarantaine' ? t('Quarantaine') : '' }}</td><td class="text-end font-semibold">{{ fmt.n(s.quantite) }}</td></tr>
                    <tr v-if="!d.stock_restant.length"><td class="text-slate-500">—</td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <p v-else>{{ erreur || t('Chargement...') }}</p>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { get } from '../api';
import StatutBadge from '../components/StatutBadge.vue';

const props = defineProps({ id: [String, Number] });
const d = ref(null);
const erreur = ref('');
const print = () => window.print();

onMounted(async () => {
    try { d.value = await get(`lots/${props.id}/aval`); } catch (e) { erreur.value = e.message; }
});

function exporter() {
    const lignes = [['Client', 'Code', 'Téléphone', 'Adresse', 'BL', 'Date', 'Lot', 'Quantité']];
    for (const c of d.value.clients) for (const l of c.livraisons) lignes.push([c.nom, c.code, c.telephone, c.adresse, l.bl_numero, l.date, l.lot, l.quantite]);
    const csv = '﻿' + lignes.map((r) => r.map((v) => `"${String(v ?? '').replace(/"/g, '""')}"`).join(';')).join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    a.download = `rappel-${d.value.lot.numero}.csv`;
    a.click();
}
</script>
