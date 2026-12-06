<template>
    <div class="space-y-2">
        <div class="flex gap-2">
            <input v-model="q" class="input flex-1" :placeholder="t('Rechercher...')" />
            <button class="btn-primary" @click="edition = { ...defauts }">+ {{ t('Nouveau') }}</button>
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th v-for="c in colonnes" :key="c.k">{{ t(c.l) }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="r in filtres" :key="r.id" :class="r.actif === false ? 'opacity-50' : ''">
                        <td v-for="c in colonnes" :key="c.k">{{ afficher(r, c) }}</td>
                        <td><button class="btn-secondary btn-sm" @click="edition = { ...r }">{{ t('Modifier') }}</button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="edition" class="fixed inset-0 z-30 flex items-end justify-center bg-black/40 p-3 md:items-center" @click.self="edition = null">
            <form class="card max-h-[90vh] w-full max-w-lg space-y-2 overflow-y-auto" @submit.prevent="enregistrer">
                <h2 class="h2">{{ edition.id ? t('Modifier') : t('Nouveau') }}</h2>
                <div v-for="c in champs" :key="c.k">
                    <label class="label">{{ t(c.l) }}</label>
                    <select v-if="c.options" v-model="edition[c.k]" class="input" :required="c.req">
                        <option v-if="!c.req" :value="null">—</option>
                        <option v-for="o in (typeof c.options === 'function' ? c.options() : c.options)" :key="o.v" :value="o.v">{{ o.l }}</option>
                    </select>
                    <label v-else-if="c.type === 'bool'" class="flex items-center gap-2 text-sm"><input v-model="edition[c.k]" type="checkbox" /> {{ t(c.l) }}</label>
                    <input v-else-if="c.type === 'color'" v-model="edition[c.k]" type="color" class="h-10 w-20" />
                    <input v-else v-model="edition[c.k]" :type="c.type || 'text'" :step="c.step" class="input" :required="c.req" />
                </div>
                <Message :texte="erreur" />
                <div class="flex gap-2"><button class="btn-primary flex-1">{{ t('Enregistrer') }}</button><button type="button" class="btn-secondary" @click="edition = null">{{ t('Annuler') }}</button></div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { get, post, put } from '../api';
import { t } from '../i18n';
import Message from './Message.vue';

const props = defineProps({
    url: String,            // ex. 'ref/couleurs' ou 'clients'
    urlListe: String,       // si différent pour la lecture
    colonnes: Array,        // [{k, l, f?}]
    champs: Array,          // [{k, l, type?, req?, options?}]
    defauts: { type: Object, default: () => ({ actif: true }) },
});
const emit = defineEmits(['change']);
const lignes = ref([]);
const q = ref('');
const edition = ref(null);
const erreur = ref('');

const filtres = computed(() => {
    const s = q.value.toLowerCase();
    return lignes.value.filter((r) => !s || JSON.stringify(r).toLowerCase().includes(s));
});
const afficher = (r, c) => c.f ? c.f(r) : (typeof r[c.k] === 'boolean' ? (r[c.k] ? '✓' : '') : r[c.k]);

async function charger() {
    const d = await get(props.urlListe || props.url, { tous: 1 });
    lignes.value = Array.isArray(d) ? d : d.data;
}
watch(() => props.url, charger, { immediate: true });

async function enregistrer() {
    erreur.value = '';
    try {
        const data = Object.fromEntries(props.champs.map((c) => [c.k, edition.value[c.k] === '' ? null : edition.value[c.k]]));
        if (edition.value.id) await put(`${props.url}/${edition.value.id}`, data);
        else await post(props.url, data);
        edition.value = null;
        await charger();
        emit('change');
    } catch (e) { erreur.value = e.message; }
}
</script>
