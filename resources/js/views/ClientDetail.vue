<template>
    <div v-if="c" class="space-y-4">
        <div class="card">
            <h1 class="h1">{{ c.nom }} <span class="text-sm text-slate-500">{{ c.code }}</span></h1>
            <p class="text-sm"><a v-if="c.telephone" :href="`tel:${c.telephone}`" class="lien"><Icone nom="telephone" :size="16" /> {{ c.telephone }}</a> · {{ c.adresse }} {{ c.wilaya }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <router-link v-if="aRole('commercial')" :to="`/commandes/nouvelle?client=${c.id}`" class="btn-primary btn-sm"><Icone nom="commandes" :size="16" /> {{ t('Nouvelle commande') }}</router-link>
                <router-link :to="`/encaissement?client=${c.id}`" class="btn-secondary btn-sm"><Icone nom="encaissement" :size="16" /> {{ t('Encaisser') }}</router-link>
                <router-link :to="`/retours/nouveau?client=${c.id}`" class="btn-secondary btn-sm">↩️ {{ t('Retour') }}</router-link>
            </div>
        </div>

        <div v-if="compte" class="card">
            <h2 class="h2 mb-2">{{ t('Situation client') }}</h2>
            <div class="grid grid-cols-2 gap-2 text-sm md:grid-cols-3">
                <div>{{ t('À facturer') }} : <b>{{ fmt.da(compte.resume.total_bl_factures) }}</b></div>
                <div>{{ t('Sans facture') }} : <b>{{ fmt.da(compte.resume.total_bl_non_factures) }}</b></div>
                <div>{{ t('Règlements') }} : <b>{{ fmt.da(compte.resume.total_reglements) }}</b></div>
                <div>{{ t('Avoirs') }} : <b>{{ fmt.da(compte.resume.total_avoirs) }}</b></div>
                <div class="text-base">{{ t('Solde') }} : <b :class="compte.resume.solde > 0 ? 'text-red-700' : 'text-emerald-700'">{{ fmt.da(compte.resume.solde) }}</b></div>
                <div v-if="compte.resume.plafond_credit">{{ t('Plafond') }} : {{ fmt.da(compte.resume.plafond_credit) }}</div>
            </div>
        </div>
        <div v-if="compte" class="grid gap-4 md:grid-cols-2">
            <div class="card">
                <h2 class="h2 mb-2">{{ t('Bons de livraison') }}</h2>
                <div v-for="b in compte.bons_livraison" :key="b.id" class="flex justify-between border-b py-1 text-sm">
                    <router-link :to="`/bl/${b.id}`" class="lien">{{ b.numero }}</router-link><span>{{ fmt.date(b.date) }}</span>
                    <span>{{ b.a_facturer ? 'F' : '' }}</span><span>{{ fmt.da(b.total_ttc) }}</span>
                </div>
            </div>
            <div class="card">
                <h2 class="h2 mb-2">{{ t('Règlements') }}</h2>
                <div v-for="r in compte.reglements" :key="r.id" class="flex justify-between border-b py-1 text-sm">
                    <span>{{ r.numero }}</span><span>{{ fmt.date(r.date) }}</span><span>{{ r.mode }}</span>
                    <span :class="r.montant < 0 ? 'text-red-700' : ''">{{ fmt.da(r.montant) }}</span>
                </div>
            </div>
        </div>
        <p v-else-if="!etat.enLigne" class="text-sm text-slate-500">{{ t('Hors ligne') }} — {{ t('Solde') }} : {{ c.solde !== undefined ? fmt.da(c.solde) : '—' }}</p>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { aRole, auth, get } from '../api';
import { etat } from '../offline';
import { client } from '../terrain';

const props = defineProps({ id: [String, Number] });
const c = computed(() => client(props.id));
const compte = ref(null);
onMounted(async () => {
    if (etat.enLigne && auth.user.droits.voit_credit) {
        try { compte.value = await get(`clients/${props.id}/compte`); } catch (e) { /* hors-ligne */ }
    }
});
</script>
