<template>
    <div class="space-y-3">
        <h1 class="h1">{{ t('Rechercher un lot') }}</h1>
        <div class="card flex flex-wrap gap-2">
            <input v-model="q" class="input flex-1" :placeholder="t('Rechercher...') + ' (L-..., F-..., n° fournisseur)'" @keyup.enter="charger(1)" />
            <select v-model="type" class="input w-auto" @change="charger(1)">
                <option value="">{{ t('Tous') }}</option><option value="interne">{{ t('Bidons') }}</option><option value="fournisseur">{{ t('Vrac') }}</option>
            </select>
            <select v-model="statut" class="input w-auto" @change="charger(1)">
                <option value="">{{ t('Statut') }}</option><option value="disponible">{{ t('Disponible') }}</option><option value="bloque">{{ t('Bloqué') }}</option>
            </select>
            <button class="btn-primary" @click="charger(1)">{{ t('Rechercher') }}</button>
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ t('Lot') }}</th><th>{{ t('Article') }}</th><th>{{ t('Format') }}</th><th>{{ t('Fournisseur') }}</th><th>{{ t('DLU') }}</th><th>{{ t('Statut') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="l in lots.data" :key="l.id">
                        <td><router-link :to="`/lots/${l.id}`" class="lien font-semibold">{{ l.numero }}</router-link><div v-if="l.numero_lot_fournisseur" class="text-xs text-slate-500">{{ l.numero_lot_fournisseur }}</div></td>
                        <td>{{ articleLibelle(l.article) }}</td>
                        <td>{{ l.format?.libelle ?? t('Vrac') }}</td>
                        <td>{{ l.fournisseur?.raison_sociale }}</td>
                        <td>{{ fmt.date(l.dlu) }}</td>
                        <td><StatutBadge :statut="l.statut" /></td>
                        <td><router-link :to="`/lots/${l.id}/rappel`" class="btn-secondary btn-sm"><Icone nom="recherche" :size="16" /> </router-link></td>
                    </tr>
                </tbody>
            </table>
            <Pagination :page="lots" @page="charger" />
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { get } from '../api';
import StatutBadge from '../components/StatutBadge.vue';
import Pagination from '../components/Pagination.vue';

const q = ref('');
const type = ref('');
const statut = ref('');
const lots = ref({ data: [] });
async function charger(page = 1) { lots.value = await get('lots', { q: q.value, type: type.value, statut: statut.value, page }); }
onMounted(charger);
</script>
