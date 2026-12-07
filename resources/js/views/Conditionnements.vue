<template>
    <div class="space-y-3">
        <div class="flex items-center gap-2">
            <h1 class="h1 flex-1">{{ t('Conditionnements') }}</h1>
            <router-link to="/conditionnements/nouveau" class="btn-primary">+ {{ t('Nouveau conditionnement') }}</router-link>
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>N°</th><th>{{ t('Date') }}</th><th>{{ t('Article') }}</th><th>{{ t('Lots') }}</th><th>kg</th><th>{{ t('Perte') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="c in page.data" :key="c.id">
                        <td class="font-semibold">{{ c.numero }}</td><td>{{ fmt.date(c.date) }}</td><td>{{ articleLibelle(c.article) }}</td>
                        <td class="text-xs">
                            <div v-for="l in c.lots" :key="l.id">
                                <router-link :to="`/lots/${l.id}`" class="lien">{{ l.numero }}</router-link> {{ l.format?.libelle }} × {{ fmt.n(l.quantite_initiale, 0) }}
                                <router-link :to="`/lots/${l.id}/etiquettes`" class="ms-1"><Icone nom="lots" :size="16" /> </router-link>
                            </div>
                        </td>
                        <td>{{ fmt.n(c.quantite_conditionnee_kg) }}</td>
                        <td :class="Number(c.perte_kg) > 0 ? 'text-amber-700' : ''">{{ fmt.n(c.perte_kg) }}</td>
                        <td class="text-xs text-slate-500">{{ c.user?.name }}</td>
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
import Pagination from '../components/Pagination.vue';

const page = ref({ data: [] });
async function charger(p = 1) { page.value = await get('conditionnements', { page: p }); }
onMounted(charger);
</script>
