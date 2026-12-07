<template>
    <div class="space-y-3">
        <div class="flex items-center gap-2">
            <h1 class="h1 flex-1">{{ t('Retours') }}</h1>
            <router-link v-if="aRole('commercial', 'livreur')" to="/retours/nouveau" class="btn-primary">+ {{ t('Nouveau retour') }}</router-link>
        </div>
        <div class="no-print scroll-fin -mx-3 flex gap-2 overflow-x-auto px-3 pb-1 md:mx-0 md:flex-wrap md:px-0">
            <button v-for="s in filtres" :key="s.k" class="chip flex-none" :class="statut === s.k && 'chip-actif'" @click="statut = s.k; charger()">{{ t(s.l) }}</button>
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>N°</th><th>{{ t('Date') }}</th><th>{{ t('Client') }}</th><th>{{ t('Lots') }}</th><th>{{ t('Montant') }}</th><th>{{ t('Statut') }}</th></tr></thead>
                <tbody>
                    <tr v-for="r in page.data" :key="r.id">
                        <td><router-link :to="`/retours/${r.id}`" class="lien font-semibold">{{ r.numero }}</router-link></td>
                        <td>{{ fmt.date(r.date) }}</td><td>{{ r.client?.nom }}</td>
                        <td class="text-xs">{{ r.lignes.map((l) => `${l.lot.numero} × ${l.quantite}`).join(', ') }}</td>
                        <td>{{ fmt.da(r.montant_ttc) }}</td><td><StatutBadge :statut="r.statut" /></td>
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

const filtres = [{ k: 'declare', l: 'Déclaré' }, { k: 'recu', l: 'Reçu' }, { k: 'traite', l: 'Traité' }, { k: '', l: 'Tous' }];
const statut = ref(aRole('ouvrier') ? 'declare' : '');
const page = ref({ data: [] });
async function charger(p = 1) { page.value = await get('retours', { statut: statut.value, page: p }); }
onMounted(charger);
</script>
