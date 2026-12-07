<template>
    <form class="space-y-3" @submit.prevent="enregistrer">
        <div><label class="label">{{ t('Nom / raison sociale') }}</label><input v-model="f.raison_sociale" class="input" required /></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">{{ t('Code') }} <span class="text-slate-400">({{ t('auto si vide') }})</span></label><input v-model="f.code" class="input" /></div>
            <div><label class="label">{{ t('Téléphone') }}</label><input v-model="f.telephone" type="tel" class="input" /></div>
        </div>
        <div><label class="label">{{ t('Adresse') }}</label><input v-model="f.adresse" class="input" /></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">NIF</label><input v-model="f.nif" class="input" /></div>
            <div><label class="label">RC</label><input v-model="f.rc" class="input" /></div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input v-model="f.actif" type="checkbox" /> {{ t('Actif') }}</label>
        <Message :texte="erreur" />
        <button class="btn-primary w-full" :disabled="envoi">{{ t('Enregistrer') }}</button>
    </form>
</template>
<script setup>
import { reactive, ref } from 'vue';
import { post, put } from '../api';
import { t } from '../i18n';
import Message from './Message.vue';
const props = defineProps({ fournisseur: { type: Object, default: null } });
const emit = defineEmits(['fait']);
const f = reactive({ code: '', raison_sociale: '', telephone: '', adresse: '', nif: '', rc: '', actif: true, ...(props.fournisseur || {}) });
const envoi = ref(false);
const erreur = ref('');
async function enregistrer() {
    envoi.value = true; erreur.value = '';
    const data = { code: f.code || null, raison_sociale: f.raison_sociale, telephone: f.telephone || null, adresse: f.adresse || null, nif: f.nif || null, rc: f.rc || null, actif: !!f.actif };
    try {
        emit('fait', props.fournisseur?.id ? await put(`fournisseurs/${props.fournisseur.id}`, data) : await post('fournisseurs', data));
    } catch (e) { erreur.value = e.message; } finally { envoi.value = false; }
}
</script>
