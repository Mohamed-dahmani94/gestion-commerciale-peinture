<template>
    <div class="space-y-3">
        <h1 class="h1">{{ t('Bons de livraison') }}</h1>
        <div class="no-print scroll-fin -mx-3 flex gap-2 overflow-x-auto px-3 pb-1 md:mx-0 md:flex-wrap md:px-0">
            <button v-for="s in filtres" :key="s.k" class="chip flex-none" :class="statut === s.k && 'chip-actif'" @click="statut = s.k; charger()">{{ t(s.l) }}<span v-if="statut === s.k && page.total !== undefined" class="ms-1.5 tabular opacity-70">{{ page.total }}</span></button>
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>N°</th><th>{{ t('Date') }}</th><th>{{ t('Client') }}</th><th>{{ t('Total') }}</th><th>{{ t('Livreur') }}</th><th>{{ t('Statut') }}</th></tr></thead>
                <tbody>
                    <tr v-for="b in page.data" :key="b.id">
                        <td><router-link :to="`/bl/${b.id}`" class="lien font-semibold">{{ b.numero }}</router-link>
                            <div class="text-xs text-slate-500">{{ b.a_facturer ? t('À facturer') : t('Sans facture') }}</div></td>
                        <td>{{ fmt.date(b.date) }}</td><td>{{ b.client?.nom }}</td><td>{{ fmt.da(b.total_ttc) }}</td>
                        <td>{{ b.mode_livraison === 'enlevement' ? t('Enlèvement à l\'usine') : b.livreur?.name }}</td>
                        <td><StatutBadge :statut="b.statut" /></td>
                    </tr>
                    <tr v-if="charge && !page.data.length">
                        <td colspan="6" class="py-10 text-center text-slate-500">
                            {{ statut === 'prepare' ? t('Aucun BL en attente de livraison.') : t('Aucun bon de livraison.') }}
                            <button v-if="statut" class="lien ms-1" @click="statut = ''; charger()">{{ t('Voir tous les BL') }}</button>
                        </td>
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
const charge = ref(false);
async function charger(p = 1) { page.value = await get('bons-livraison', { statut: statut.value, page: p }); charge.value = true; }
// On ouvre sur les BL à livrer ; s'il n'y en a aucun, on montre tous les BL plutôt qu'une page vide.
onMounted(async () => {
    await charger();
    if (!page.value.data.length) { statut.value = ''; await charger(); }
});
</script>
