<template>
    <div class="space-y-3">
        <h1 class="h1">📄 {{ t('Bons de livraison') }}</h1>
        <div class="no-print flex flex-wrap gap-1">
            <button v-for="s in filtres" :key="s.k" class="btn-sm" :class="statut === s.k ? 'btn-primary' : 'btn-secondary'" @click="statut = s.k; charger()">{{ t(s.l) }}</button>
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>N°</th><th>{{ t('Date') }}</th><th>{{ t('Client') }}</th><th>{{ t('Total') }}</th><th>{{ t('Livreur') }}</th><th>{{ t('Statut') }}</th></tr></thead>
                <tbody>
                    <tr v-for="b in page.data" :key="b.id">
                        <td><router-link :to="`/bl/${b.id}`" class="font-semibold underline">{{ b.numero }}</router-link>
                            <div class="text-xs text-slate-500">{{ b.a_facturer ? t('À facturer') : t('Sans facture') }}</div></td>
                        <td>{{ fmt.date(b.date) }}</td><td>{{ b.client?.nom }}</td><td>{{ fmt.da(b.total_ttc) }}</td>
                        <td>{{ b.mode_livraison === 'enlevement' ? t('Enlèvement à l\'usine') : b.livreur?.name }}</td>
                        <td><StatutBadge :statut="b.statut" /></td>
                    </tr>
                </tbody>
            </table>
            <Pagination :page="page" @page="charger" />
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { get } from '../api';
import StatutBadge from '../components/StatutBadge.vue';
import Pagination from '../components/Pagination.vue';

const filtres = [{ k: 'prepare', l: 'Préparé' }, { k: 'livre', l: 'Livré' }, { k: '', l: 'Tous' }];
const statut = ref('prepare');
const page = ref({ data: [] });
async function charger(p = 1) { page.value = await get('bons-livraison', { statut: statut.value, page: p }); }
onMounted(charger);
</script>
