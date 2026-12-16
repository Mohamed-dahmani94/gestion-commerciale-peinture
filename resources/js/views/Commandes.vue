<template>
    <div class="space-y-3">
        <div class="flex items-center gap-2">
            <h1 class="h1 flex-1">{{ t('Commandes') }}</h1>
            <router-link v-if="aRole('commercial')" to="/commandes/nouvelle" class="btn-primary">+ {{ t('Nouvelle commande') }}</router-link>
        </div>
        <div class="no-print scroll-fin -mx-3 flex gap-2 overflow-x-auto px-3 pb-1 md:mx-0 md:flex-wrap md:px-0">
            <button v-for="s in filtres" :key="s.k" class="chip flex-none" :class="statut === s.k && 'chip-actif'" @click="statut = s.k; charger()">{{ t(s.l) }}</button>
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>N°</th><th>{{ t('Date') }}</th><th>{{ t('Client') }}</th><th>{{ t('Total') }}</th><th>{{ t('Statut') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="c in page.data" :key="c.id">
                        <td><router-link :to="`/commandes/${c.id}`" class="lien font-semibold">{{ c.numero }}</router-link>
                            <div class="text-xs text-slate-500">{{ c.mode_livraison === 'enlevement' ? t('Enlèvement à l\'usine') : t('Livraison') }} · {{ c.a_facturer ? t('À facturer') : t('Sans facture') }}</div></td>
                        <td>{{ fmt.date(c.date) }}</td>
                        <td>{{ c.client?.nom }}<div class="text-xs text-slate-500">{{ c.commercial?.name }}</div></td>
                        <td>{{ fmt.da(c.total_ttc) }}</td>
                        <td><StatutBadge :statut="c.statut" /></td>
                        <td><router-link v-if="aRole('ouvrier') && c.statut === 'validee'" :to="`/commandes/${c.id}/preparer`" class="btn-primary btn-sm">{{ t('Préparer') }}</router-link></td>
                    </tr>
                </tbody>
            </table>
            <Pagination :page="page" @page="charger" />
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { aRole, get } from '../api';
import StatutBadge from '../components/StatutBadge.vue';
import Pagination from '../components/Pagination.vue';

const filtres = [
    { k: 'validee', l: 'Validée' }, { k: 'en_attente_validation', l: 'En attente de validation' },
    { k: 'preparee', l: 'Préparée' }, { k: 'livree', l: 'Livrée' }, { k: 'soldee', l: 'Soldée' }, { k: '', l: 'Tous' },
];
const statut = ref('validee');
const page = ref({ data: [] });
async function charger(p = 1) { page.value = await get('commandes', { statut: statut.value, page: p }); }
onMounted(charger);
</script>
