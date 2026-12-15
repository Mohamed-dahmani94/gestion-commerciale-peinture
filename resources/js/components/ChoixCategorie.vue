<template>
    <!-- Note 23 : catégorie d'un client / fournisseur ; l'administrateur peut la choisir à la main -->
    <div class="flex flex-wrap items-center gap-2 text-sm">
        <span class="text-slate-500">{{ t('Catégorie') }} :</span>
        <span v-if="tiers.categorie && !estAdmin" class="badge" :style="pastille(tiers.categorie)">{{ nomCat(tiers.categorie) }}</span>
        <span v-else-if="!estAdmin" class="text-slate-400">—</span>
        <span v-if="tiers.categorie_manuelle" class="text-xs text-slate-400">({{ t('choisie à la main') }})</span>
        <template v-if="estAdmin">
            <select v-model="choix" class="input h-8 w-auto py-0 pe-9 text-sm" :disabled="envoi" @change="affecter(true)">
                <option :value="null">{{ t('Sans catégorie') }}</option>
                <option v-for="c in categories" :key="c.id" :value="c.id">{{ nomCat(c) }}</option>
            </select>
            <button v-if="tiers.categorie_manuelle" class="lien text-xs" :disabled="envoi" @click="affecter(false)">{{ t('Revenir au calcul automatique') }}</button>
        </template>
        <Message :texte="erreur" />
    </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { auth, get, put } from '../api';
import { t } from '../i18n';
import { nomCat, pastille } from '../categories';
import Message from './Message.vue';

const props = defineProps({ type: String /* client | fournisseur */, tiers: Object });
const emit = defineEmits(['change']);
const estAdmin = computed(() => auth.user?.role === 'admin');
const categories = ref([]);
const choix = ref(props.tiers.categorie_id ?? null);
const envoi = ref(false);
const erreur = ref('');
watch(() => props.tiers.categorie_id, (v) => { choix.value = v ?? null; });

onMounted(async () => {
    if (!estAdmin.value) return;
    try {
        const d = await get('ref/categories-tiers', { tous: 1 });
        categories.value = (Array.isArray(d) ? d : d.data).filter((c) => c.type === props.type && c.actif).sort((a, b) => a.ordre - b.ordre);
    } catch { /* hors-ligne */ }
});

async function affecter(manuelle) {
    erreur.value = '';
    envoi.value = true;
    try {
        const r = await put(`classification/${props.type}s/${props.tiers.id}`, { categorie_id: choix.value, manuelle });
        emit('change', { categorie_id: r.categorie_id, categorie: r.categorie, categorie_manuelle: r.categorie_manuelle });
    } catch (e) { erreur.value = e.message; } finally { envoi.value = false; }
}
</script>
