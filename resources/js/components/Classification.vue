<template>
    <!-- Note 23 : catégories de clients / fournisseurs, avec des règles ; recalcul à la demande -->
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-2">
            <button v-for="(l, k) in TYPES" :key="k" class="chip" :class="type === k && 'chip-actif'" @click="type = k">{{ t(l) }}</button>
            <span class="flex-1"></span>
            <button class="btn-secondary btn-sm" :disabled="calcul" @click="recalculer"><Icone nom="sync" :size="16" />{{ t('Recalculer maintenant') }}</button>
            <button class="btn-primary btn-sm" @click="ouvrir()"><Icone nom="plus" :size="16" />{{ t('Nouvelle catégorie') }}</button>
        </div>
        <p class="muted">{{ t('Chaque tiers reçoit la première catégorie (dans l\'ordre) dont toutes les règles sont vraies. Une catégorie sans règle prend tout le reste. Une catégorie choisie à la main sur la fiche n\'est jamais remplacée.') }}</p>

        <div v-if="resultat" class="flex flex-wrap items-center gap-2 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900">
            <Icone nom="ok" :size="16" />
            <span>{{ resultat.total }} {{ t(type === 'client' ? 'clients' : 'fournisseurs') }} :</span>
            <span v-for="(n, id) in resultat.par_categorie" :key="id" class="badge" :style="pastille(categorie(id))">{{ nomCat(categorie(id)) }} · {{ n }}</span>
            <span class="badge bg-slate-100 text-slate-600">{{ t('Sans catégorie') }} · {{ resultat.sans_categorie }}</span>
            <span v-if="resultat.manuels" class="badge bg-slate-100 text-slate-600">{{ t('Choisis à la main') }} · {{ resultat.manuels }}</span>
        </div>

        <p v-if="!liste.length" class="card py-8 text-center text-sm text-slate-400">{{ t('Aucune catégorie') }}</p>
        <div v-else class="space-y-2">
            <div v-for="c in liste" :key="c.id" class="card flex flex-wrap items-center gap-3 py-3" :class="!c.actif && 'opacity-60'">
                <span class="w-8 text-center font-mono text-xs text-slate-400">{{ c.ordre }}</span>
                <span class="badge" :style="pastille(c)">{{ nomCat(c) }}</span>
                <span class="min-w-0 flex-1 text-sm text-slate-600">
                    <template v-if="!c.regles?.length">{{ t('Tous les autres') }}</template>
                    <template v-for="(r, i) in c.regles" :key="i"><b v-if="i" class="text-slate-400"> {{ t('et') }} </b>{{ libCritere(r.critere) }} <b>{{ r.operateur }}</b> {{ r.valeur }}</template>
                </span>
                <span v-if="!c.actif" class="badge bg-slate-100 text-slate-500">{{ t('Inactive') }}</span>
                <button class="btn-icon" :title="t('Modifier')" @click="ouvrir(c)"><Icone nom="modifier" :size="16" /></button>
            </div>
        </div>

        <Fenetre :ouvert="!!edition" :titre="edition?.id ? t('Modifier la catégorie') : t('Nouvelle catégorie')" @fermer="edition = null">
            <form v-if="edition" class="space-y-3" @submit.prevent="enregistrer">
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="label">{{ t('Nom') }}</label><input v-model="edition.nom" class="input" required maxlength="60" /></div>
                    <div><label class="label">الاسم بالعربية</label><input v-model="edition.nom_ar" class="input" dir="rtl" maxlength="60" /></div>
                    <div><label class="label">{{ t('Ordre') }}</label><input v-model.number="edition.ordre" class="input" type="number" min="0" /></div>
                    <div><label class="label">{{ t('Couleur') }}</label><input v-model="edition.couleur" class="input h-10 p-1" type="color" /></div>
                </div>
                <div>
                    <label class="label">{{ t('Règles (toutes doivent être vraies)') }}</label>
                    <div v-for="(r, i) in edition.regles" :key="i" class="mb-2 flex gap-2">
                        <select v-model="r.critere" class="input min-w-0 flex-1 pe-9">
                            <option v-for="(c, k) in criteres[type]" :key="k" :value="k">{{ t(c[0]) }}</option>
                        </select>
                        <select v-model="r.operateur" class="input w-20 pe-7">
                            <option v-for="o in operateurs" :key="o" :value="o">{{ o }}</option>
                        </select>
                        <input v-model="r.valeur" class="input w-28" :type="criteres[type]?.[r.critere]?.[1] === 'nombre' ? 'number' : 'text'" step="any" required />
                        <button type="button" class="btn-icon" :title="t('Retirer')" @click="edition.regles.splice(i, 1)"><Icone nom="fermer" :size="16" /></button>
                    </div>
                    <button type="button" class="btn-ghost btn-sm" @click="ajouterRegle"><Icone nom="plus" :size="16" />{{ t('Ajouter une règle') }}</button>
                    <p v-if="!edition.regles.length" class="muted mt-1">{{ t('Sans règle : la catégorie prend tous les tiers non classés avant elle.') }}</p>
                </div>
                <label class="flex items-center gap-2 text-sm"><input v-model="edition.actif" type="checkbox" class="size-4" />{{ t('Active') }}</label>
                <Message :texte="erreur" />
                <div class="flex gap-2"><button class="btn-primary flex-1">{{ t('Enregistrer') }}</button><button type="button" class="btn-secondary" @click="edition = null">{{ t('Annuler') }}</button></div>
            </form>
        </Fenetre>
    </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { get, post, put } from '../api';
import { t } from '../i18n';
import Fenetre from './Fenetre.vue';
import Message from './Message.vue';
import { nomCat, pastille } from '../categories';

const TYPES = { client: 'Clients', fournisseur: 'Fournisseurs' };
const type = ref('client');
const toutes = ref([]);
const criteres = ref({});
const operateurs = ref([]);
const edition = ref(null);
const erreur = ref('');
const calcul = ref(false);
const resultat = ref(null);

const liste = computed(() => toutes.value.filter((c) => c.type === type.value).sort((a, b) => a.ordre - b.ordre || a.id - b.id));
const categorie = (id) => toutes.value.find((c) => c.id === Number(id));
const libCritere = (k) => t(criteres.value[type.value]?.[k]?.[0] ?? k);

async function charger() {
    const d = await get('ref/categories-tiers', { tous: 1 });
    toutes.value = Array.isArray(d) ? d : d.data;
}
onMounted(async () => {
    const c = await get('classification/criteres');
    criteres.value = c.criteres;
    operateurs.value = c.operateurs;
    await charger();
});
watch(type, () => { resultat.value = null; });

function ajouterRegle() {
    edition.value.regles.push({ critere: Object.keys(criteres.value[type.value] ?? {})[0], operateur: '>=', valeur: '' });
}
function ouvrir(c) {
    erreur.value = '';
    const ordreSuivant = liste.value.reduce((m, x) => Math.max(m, x.ordre ?? 0), 0) + 10;
    edition.value = c
        ? { ...c, couleur: c.couleur || '#64748b', regles: (c.regles ?? []).map((r) => ({ ...r })) }
        : { type: type.value, nom: '', nom_ar: '', couleur: '#257de0', ordre: ordreSuivant, regles: [], actif: true };
}
async function enregistrer() {
    erreur.value = '';
    const e = edition.value;
    const data = { type: e.type, nom: e.nom, nom_ar: e.nom_ar || null, couleur: e.couleur, ordre: e.ordre ?? 0, actif: e.actif,
        regles: e.regles.map((r) => ({ critere: r.critere, operateur: r.operateur, valeur: String(r.valeur ?? '') })) };
    try {
        if (e.id) await put(`ref/categories-tiers/${e.id}`, data);
        else await post('ref/categories-tiers', data);
        edition.value = null;
        await charger();
    } catch (x) { erreur.value = x.message; }
}
async function recalculer() {
    calcul.value = true;
    try { resultat.value = await post('classification/recalculer', { type: type.value }); } finally { calcul.value = false; }
}
</script>

