<template>
    <div class="space-y-3">
        <div class="flex items-center gap-2">
            <h1 class="h1 flex-1">{{ t('Réceptions') }}</h1>
            <router-link to="/receptions/nouvelle" class="btn-primary">+ {{ t('Nouvelle réception') }}</router-link>
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>N°</th><th>{{ t('Date') }}</th><th>{{ t('Fournisseur') }}</th><th>{{ t('Référence') }}</th><th>{{ t('Dépôt') }}</th><th class="text-end">{{ t('Montant') }}</th><th></th></tr></thead>
                <tbody>
                    <template v-for="r in page.data" :key="r.id">
                        <tr>
                            <td class="font-semibold"><router-link :to="`/receptions/${r.id}`" class="lien">{{ r.numero }}</router-link></td><td>{{ fmt.date(r.date) }}</td><td>{{ r.fournisseur?.raison_sociale }}</td>
                            <td>{{ r.reference_fournisseur }}</td><td>{{ r.depot?.code }}</td>
                            <td class="text-end whitespace-nowrap tabular">{{ fmt.da(r.montant_ttc) }}</td>
                            <td class="whitespace-nowrap"><router-link :to="`/receptions/${r.id}`" class="btn-secondary btn-sm" :title="t('Imprimer le bon de réception')"><Icone nom="imprimer" :size="14" /></router-link> <button class="btn-secondary btn-sm" @click="ouvrir(r)">{{ ouvert?.id === r.id ? '▲' : '▼' }}</button></td>
                        </tr>
                        <tr v-if="ouvert?.id === r.id">
                            <td colspan="7" class="bg-slate-50">
                                <div v-for="l in ouvert.lignes" :key="l.id" class="py-1 text-sm">
                                    <template v-if="l.type === 'vrac'">
                                        <router-link :to="`/lots/${l.lot_id}`" class="lien font-semibold">{{ l.lot?.numero }}</router-link>
                                        {{ articleLibelle(l.article) }} — {{ l.lot?.numero_lot_fournisseur }} — {{ fmt.n(l.quantite) }} kg
                                        <span v-if="l.unite === 'L'" class="text-slate-500">({{ fmt.n(l.quantite_saisie) }} L)</span>
                                        <span class="text-slate-500">{{ l.conditionnement_fournisseur }} {{ l.nb_colis ? '× ' + l.nb_colis : '' }}</span>
                                    </template>
                                    <template v-else-if="l.type === 'negoce'">
                                        <router-link :to="`/lots/${l.lot_id}`" class="lien font-semibold">{{ l.lot?.numero }}</router-link>
                                        {{ articleLibelle(l.article) }} — {{ l.format?.libelle }} × {{ fmt.n(l.quantite, 0) }} <span class="badge">{{ t('Négoce') }}</span>
                                    </template>
                                    <template v-else><Icone nom="colis" :size="16" /> {{ l.composant?.nom }} × {{ fmt.n(l.quantite, 0) }}</template>
                                    <span v-if="l.prix_unitaire != null" class="float-end tabular text-slate-600">{{ fmt.da(l.quantite_saisie * l.prix_unitaire) }}</span>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
                <tfoot v-if="page.data.length"><tr><td colspan="5" class="text-end font-semibold">{{ t('Total de la page') }}</td><td class="text-end font-semibold whitespace-nowrap tabular">{{ fmt.da(totalPage) }}</td><td></td></tr></tfoot>
            </table>
            <Pagination :page="page" @page="charger" />
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { get } from '../api';
import Pagination from '../components/Pagination.vue';

const page = ref({ data: [] });
const ouvert = ref(null);
const totalPage = computed(() => page.value.data.reduce((s, r) => s + Number(r.montant_ttc || 0), 0));
async function charger(p = 1) { page.value = await get('receptions', { page: p }); }
async function ouvrir(r) { ouvert.value = ouvert.value?.id === r.id ? null : await get(`receptions/${r.id}`); }
onMounted(charger);
</script>
