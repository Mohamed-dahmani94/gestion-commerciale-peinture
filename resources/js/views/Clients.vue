<template>
    <div class="space-y-3">
        <div class="flex items-center gap-2">
            <h1 class="h1 flex-1">{{ t('Clients') }}</h1>
            <button v-if="auth.user.droits.peut_creer_client" class="btn-primary" @click="nouveau = { nom: '', telephone: '', adresse: '', wilaya: '', nif: '', rc: '' }">+ {{ t('Nouveau client') }}</button>
        </div>
        <input v-model="q" class="input" :placeholder="t('Rechercher...')" />
        <!-- Note 23 : filtre par catégorie -->
        <div v-if="categories.length" class="scroll-fin -mx-3 flex gap-2 overflow-x-auto px-3 pb-1 md:mx-0 md:flex-wrap md:px-0">
            <button class="chip flex-none" :class="cat === null && 'chip-actif'" @click="cat = null">{{ t('Toutes') }}</button>
            <button v-for="c in categories" :key="c.id" class="chip flex-none" :class="cat === c.id && 'chip-actif'" @click="cat = c.id">
                <span class="size-2.5 rounded-full" :style="{ backgroundColor: c.couleur || '#64748b' }"></span>{{ nomCat(c) }} <span class="opacity-60">{{ c.n }}</span>
            </button>
            <button class="chip flex-none" :class="cat === 0 && 'chip-actif'" @click="cat = 0">{{ t('Sans catégorie') }}</button>
        </div>
        <div class="space-y-2">
            <router-link v-for="c in liste" :key="c.id" :to="`/clients/${c.id}`" class="card flex items-center gap-3 py-3">
                <div class="flex-1">
                    <div class="font-semibold">{{ c.nom }} <span class="text-xs text-slate-500">{{ c.code }}</span>
                        <span v-if="c.categorie" class="badge ms-1 align-middle" :style="pastille(c.categorie)">{{ nomCat(c.categorie) }}</span></div>
                    <div class="text-xs text-slate-500">{{ c.telephone }} · {{ c.adresse }} {{ c.wilaya }}</div>
                </div>
                <div v-if="c.solde !== undefined" class="text-end text-sm" :class="Number(c.solde) > 0 ? 'text-red-700' : 'text-emerald-700'">{{ fmt.da(c.solde) }}</div>
            </router-link>
            <p v-if="!liste.length" class="text-sm text-slate-500">{{ t('Aucun résultat') }}</p>
        </div>

        <div v-if="nouveau" class="fixed inset-0 z-30 flex items-end justify-center bg-black/40 p-3 md:items-center" @click.self="nouveau = null">
            <form class="card w-full max-w-md space-y-2" @submit.prevent="creer">
                <h2 class="h2">{{ t('Nouveau client') }}</h2>
                <div><label class="label">{{ t('Nom') }}</label><input v-model="nouveau.nom" class="input" required /></div>
                <div><label class="label">{{ t('Téléphone') }}</label><input v-model="nouveau.telephone" class="input" type="tel" /></div>
                <div><label class="label">{{ t('Adresse') }}</label><input v-model="nouveau.adresse" class="input" /></div>
                <div class="grid grid-cols-3 gap-2">
                    <div><label class="label">{{ t('Wilaya') }}</label><input v-model="nouveau.wilaya" class="input" /></div>
                    <div><label class="label">NIF</label><input v-model="nouveau.nif" class="input" /></div>
                    <div><label class="label">RC</label><input v-model="nouveau.rc" class="input" /></div>
                </div>
                <Message :texte="erreur" />
                <div class="flex gap-2"><button class="btn-primary flex-1">{{ t('Enregistrer') }}</button><button type="button" class="btn-secondary" @click="nouveau = null">{{ t('Annuler') }}</button></div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { auth } from '../api';
import { t } from '../i18n';
import { chargerCache, etat, operation, synchroniser, uuid } from '../offline';
import { donnees } from '../terrain';
import Message from '../components/Message.vue';
import { nomCat, pastille } from '../categories';

const q = ref('');
const cat = ref(null); // null : toutes ; 0 : sans catégorie
const categories = computed(() => {
    const m = new Map();
    for (const c of donnees.value.clients) if (c.categorie) m.set(c.categorie.id, { ...c.categorie, n: (m.get(c.categorie.id)?.n ?? 0) + 1 });
    return [...m.values()];
});
const nouveau = ref(null);
const erreur = ref('');
const liste = computed(() => {
    const s = q.value.toLowerCase();
    return donnees.value.clients.filter((c) => cat.value === null || (c.categorie_id ?? 0) === cat.value).filter((c) => !s || c.nom.toLowerCase().includes(s) || (c.code || '').toLowerCase().includes(s) || (c.telephone || '').includes(s));
});

onMounted(async () => { await chargerCache(); if (etat.enLigne) synchroniser(); });

async function creer() {
    erreur.value = '';
    try {
        const id = uuid();
        const r = await operation('client', { ...nouveau.value, uuid: id });
        if (r.horsLigne) {
            alert(t('Enregistré hors ligne : sera envoyé au retour du réseau.'));
        } else {
            await synchroniser();
        }
        nouveau.value = null;
    } catch (e) { erreur.value = e.message; }
}
</script>
