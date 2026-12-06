<template>
    <form class="mx-auto max-w-3xl space-y-4" @submit.prevent="enregistrer">
        <h1 class="h1">🏢 {{ t('Entreprise') }}</h1>
        <p class="text-sm text-slate-600">{{ t('Ces informations et le logo apparaissent sur tous les documents imprimés : bons de livraison, factures, étiquettes.') }}</p>

        <div class="card space-y-3">
            <h2 class="h2">{{ t('Logo') }}</h2>
            <div class="flex flex-wrap items-center gap-4">
                <div class="flex h-28 w-44 items-center justify-center rounded-lg bg-slate-50 ring-1 ring-slate-200">
                    <img v-if="f.logo" :src="f.logo" alt="" class="max-h-24 max-w-40 object-contain" />
                    <span v-else class="text-xs text-slate-400">{{ t('Aucun logo') }}</span>
                </div>
                <div class="space-y-2">
                    <input ref="fichier" type="file" accept="image/png,image/jpeg,image/webp" class="text-sm" @change="choisirLogo" />
                    <button v-if="f.logo" type="button" class="btn-secondary btn-sm" @click="f.logo = null">{{ t('Supprimer') }}</button>
                    <p class="text-xs text-slate-500">PNG, JPEG ou WebP. {{ t('L\'image est réduite automatiquement.') }}</p>
                </div>
            </div>
        </div>

        <div class="card grid gap-3 md:grid-cols-2">
            <div><label class="label">{{ t('Nom') }} (FR) *</label><input v-model="f.nom" class="input" required /></div>
            <div><label class="label">{{ t('Nom') }} (AR)</label><input v-model="f.nom_ar" class="input" dir="rtl" /></div>
            <div><label class="label">{{ t('Activité') }} (FR)</label><input v-model="f.activite" class="input" /></div>
            <div><label class="label">{{ t('Activité') }} (AR)</label><input v-model="f.activite_ar" class="input" dir="rtl" /></div>
            <div><label class="label">{{ t('Adresse') }} (FR)</label><input v-model="f.adresse" class="input" /></div>
            <div><label class="label">{{ t('Adresse') }} (AR)</label><input v-model="f.adresse_ar" class="input" dir="rtl" /></div>
            <div><label class="label">{{ t('Téléphone') }}</label><input v-model="f.telephone" class="input" dir="ltr" /></div>
            <div><label class="label">Email</label><input v-model="f.email" type="email" class="input" dir="ltr" /></div>
        </div>

        <div class="card grid gap-3 md:grid-cols-4">
            <div><label class="label">RC</label><input v-model="f.rc" class="input" dir="ltr" /></div>
            <div><label class="label">NIF</label><input v-model="f.nif" class="input" dir="ltr" /></div>
            <div><label class="label">NIS</label><input v-model="f.nis" class="input" dir="ltr" /></div>
            <div><label class="label">AI</label><input v-model="f.ai" class="input" dir="ltr" /></div>
            <div class="md:col-span-2"><label class="label">{{ t('Banque') }}</label><input v-model="f.banque" class="input" /></div>
            <div class="md:col-span-2"><label class="label">RIB</label><input v-model="f.rib" class="input" dir="ltr" /></div>
            <div class="md:col-span-4"><label class="label">{{ t('Pied de page des documents') }}</label><textarea v-model="f.pied_de_page" class="input" rows="2"></textarea></div>
        </div>

        <div class="card">
            <h2 class="h2 mb-2">{{ t('Aperçu') }}</h2>
            <div class="rounded-lg p-4 ring-1 ring-slate-200"><EnteteSociete /><PiedSociete /></div>
        </div>

        <Message :texte="msg.texte" :type="msg.type" />
        <button class="btn-primary w-full md:w-auto" :disabled="envoi">{{ t('Enregistrer') }}</button>
    </form>
</template>

<script setup>
import { onMounted, reactive, ref, watch } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import { put } from '../api';
import { t } from '../i18n';
import { chargerSociete, majSociete, societe } from '../societe';
import EnteteSociete from '../components/EnteteSociete.vue';
import PiedSociete from '../components/PiedSociete.vue';
import Message from '../components/Message.vue';

const CHAMPS = ['nom', 'nom_ar', 'activite', 'activite_ar', 'adresse', 'adresse_ar', 'telephone', 'email', 'nif', 'nis', 'rc', 'ai', 'banque', 'rib', 'pied_de_page', 'logo'];
const f = reactive(Object.fromEntries(CHAMPS.map((k) => [k, null])));
const envoi = ref(false);
const msg = reactive({ texte: '', type: 'ok' });
let original = null;

onMounted(async () => {
    await chargerSociete();
    original = { ...societe };
    CHAMPS.forEach((k) => { f[k] = societe[k] ?? null; });
});

// L'aperçu suit la saisie ; rétabli si on quitte sans enregistrer
watch(f, () => Object.assign(societe, f), { deep: true });
onBeforeRouteLeave(() => { if (original) majSociete(original); });

/** Réduit l'image (max 600 × 300 px) pour garder des documents légers. */
function choisirLogo(e) {
    const file = e.target.files[0];
    if (!file) return;
    const img = new Image();
    img.onload = () => {
        const r = Math.min(1, 600 / img.width, 300 / img.height);
        const c = document.createElement('canvas');
        c.width = Math.round(img.width * r);
        c.height = Math.round(img.height * r);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/png';
        f.logo = c.toDataURL(type, 0.9);
        URL.revokeObjectURL(img.src);
    };
    img.onerror = () => Object.assign(msg, { texte: t('Image illisible.'), type: 'erreur' });
    img.src = URL.createObjectURL(file);
}

async function enregistrer() {
    envoi.value = true;
    msg.texte = '';
    try {
        const s = await put('societe', { ...f });
        majSociete(s);
        original = { ...s };
        Object.assign(msg, { texte: t('Enregistré'), type: 'ok' });
    } catch (e) { Object.assign(msg, { texte: e.message, type: 'erreur' }); } finally { envoi.value = false; }
}
</script>
