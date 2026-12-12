<template>
    <form class="space-y-4" @submit.prevent="enregistrer">
        <!-- Type d'opération -->
        <div v-if="!fournisseurFixe" class="grid grid-cols-3 gap-2">
            <button v-for="ty in TYPES" :key="ty.k" type="button"
                class="flex flex-col items-center gap-1.5 rounded-xl px-2 py-2.5 text-xs font-medium ring-1 transition"
                :class="f.type === ty.k ? 'bg-brand-50 text-brand-700 ring-brand-300' : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50'"
                @click="choisirType(ty.k)">
                <Icone :nom="ty.icone" :size="18" :class="ty.couleur" />{{ t(ty.l) }}
            </button>
        </div>

        <div v-if="f.type === 'paiement_fournisseur' && !fournisseurFixe">
            <label class="label">{{ t('Fournisseur') }}</label>
            <select v-model="f.fournisseur_id" class="input" required>
                <option :value="null" disabled>{{ t('Choisir') }}</option>
                <option v-for="x in fournisseurs" :key="x.id" :value="x.id">{{ x.raison_sociale }}<template v-if="x.compte"> — {{ t('doit') }} {{ fmtBrut.da0(x.compte.solde) }}</template></option>
            </select>
        </div>

        <div v-if="f.type === 'paiement_fournisseur' && receptions.length">
            <label class="label">{{ t('Réception payée') }} <span class="text-slate-400">({{ t('facultatif') }})</span></label>
            <select v-model="f.reception_id" class="input" @change="choisirReception">
                <option :value="null">{{ t('Paiement sur le compte, sans réception précise') }}</option>
                <option v-for="r in receptions" :key="r.id" :value="r.id">{{ r.numero }} · {{ fmtBrut.date(r.date) }} — {{ t('reste') }} {{ fmtBrut.da0(r.reste) }}</option>
            </select>
        </div>

        <div v-if="f.type === 'virement'" class="grid grid-cols-2 gap-3">
            <div>
                <label class="label">{{ t('De') }}</label>
                <select v-model="f.de" class="input" required><option v-for="c in comptesActifs" :key="c.id" :value="c.id">{{ nomCompte(c) }}</option></select>
            </div>
            <div>
                <label class="label">{{ t('Vers') }}</label>
                <select v-model="f.vers" class="input" required><option v-for="c in comptesActifs" :key="c.id" :value="c.id" :disabled="c.id === f.de">{{ nomCompte(c) }}</option></select>
            </div>
        </div>
        <div v-else>
            <label class="label">{{ sortie ? t('Payé depuis') : t('Versé sur') }}</label>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                <button v-for="c in comptesActifs" :key="c.id" type="button" class="rounded-xl px-3 py-2 text-start ring-1 transition"
                    :class="f.compte_id === c.id ? 'bg-brand-50 ring-2 ring-brand-500' : 'bg-white ring-slate-200 hover:bg-slate-50'" @click="f.compte_id = c.id">
                    <span class="block truncate text-[13px] font-medium text-slate-800">{{ nomCompte(c) }}</span>
                    <span class="tabular block text-xs text-slate-500">{{ fmt.da0(c.solde) }}</span>
                </button>
            </div>
        </div>

        <div v-if="f.type === 'depense' || f.type === 'recette'">
            <label class="label">{{ t('Catégorie') }}</label>
            <div class="flex flex-wrap gap-2">
                <button v-for="c in categoriesDuType" :key="c.id" type="button" class="chip" :class="f.categorie_id === c.id && 'chip-actif'" @click="f.categorie_id = c.id">{{ nom(c) }}</button>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="label">{{ t('Montant') }} (DA)</label>
                <input v-model.number="f.montant" type="number" step="0.01" :min="f.type === 'ajustement' ? undefined : 0.01" inputmode="decimal" class="input tabular text-lg font-semibold" required />
            </div>
            <div>
                <label class="label">{{ t('Date') }}</label>
                <input v-model="f.date" type="date" class="input" required />
            </div>
        </div>
        <p v-if="f.type === 'ajustement'" class="muted -mt-2">{{ t('Montant négatif pour diminuer le solde (écart de caisse).') }}</p>

        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="label">{{ t('Référence') }} <span class="text-slate-400">({{ t('n° chèque, virement, facture') }})</span></label>
                <input v-model="f.reference" class="input" />
            </div>
            <div>
                <label class="label">{{ t('Libellé') }}</label>
                <input v-model="f.libelle" class="input" />
            </div>
        </div>

        <Message :texte="erreur" />
        <button class="btn-primary w-full" :disabled="envoi">{{ t('Enregistrer') }}</button>
    </form>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { post } from '../api';
import { fmt, fmtBrut, nom, t } from '../i18n';
import Icone from './Icone.vue';
import Message from './Message.vue';

const props = defineProps({
    comptes: { type: Array, required: true },
    categories: { type: Array, default: () => [] },
    fournisseurs: { type: Array, default: () => [] },
    type: { type: String, default: 'depense' },
    fournisseurFixe: { type: Number, default: null },
    montant: { type: Number, default: null },
    receptions: { type: Array, default: () => [] },
    reception: { type: Number, default: null },
});
const emit = defineEmits(['fait']);

const TYPES = [
    { k: 'depense', l: 'Dépense', icone: 'baisse', couleur: 'text-red-600' },
    { k: 'paiement_fournisseur', l: 'Payer un fournisseur', icone: 'reception', couleur: 'text-red-600' },
    { k: 'virement', l: 'Virement', icone: 'sync', couleur: 'text-brand-600' },
    { k: 'recette', l: 'Recette', icone: 'hausse', couleur: 'text-emerald-600' },
    { k: 'apport', l: 'Apport', icone: 'plus', couleur: 'text-emerald-600' },
    { k: 'retrait', l: 'Retrait', icone: 'sortie', couleur: 'text-amber-600' },
];

const aujourdhui = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const comptesActifs = computed(() => props.comptes.filter((c) => c.actif));
const nomCompte = (c) => nom({ nom_fr: c.nom, nom_ar: c.nom_ar });

const f = reactive({
    type: props.fournisseurFixe ? 'paiement_fournisseur' : props.type,
    compte_id: null, de: null, vers: null, categorie_id: null,
    fournisseur_id: props.fournisseurFixe, reception_id: props.reception, montant: props.montant, date: aujourdhui(), reference: '', libelle: '',
});
function choisirReception() {
    const r = props.receptions.find((x) => x.id === f.reception_id);
    if (r) f.montant = Number(r.reste);
}
const sortie = computed(() => ['depense', 'paiement_fournisseur', 'retrait'].includes(f.type));
const categoriesDuType = computed(() => props.categories.filter((c) => c.actif && c.sens === (f.type === 'recette' ? 'entree' : 'sortie')));

function compteDefaut() {
    const banque = comptesActifs.value.find((c) => c.type === 'banque');
    const caisse = comptesActifs.value.find((c) => c.type === 'caisse' && !c.user_id) ?? comptesActifs.value[0];
    f.compte_id = f.type === 'paiement_fournisseur' ? (banque ?? caisse)?.id : caisse?.id;
    f.de = caisse?.id;
    f.vers = (banque ?? comptesActifs.value.find((c) => c.id !== caisse?.id))?.id;
}
function choisirType(k) { f.type = k; f.categorie_id = null; compteDefaut(); }
watch(() => props.comptes, compteDefaut, { immediate: true });

const envoi = ref(false);
const erreur = ref('');
async function enregistrer() {
    erreur.value = '';
    if ((f.type === 'depense' || f.type === 'recette') && !f.categorie_id) { erreur.value = t('Choisissez une catégorie.'); return; }
    envoi.value = true;
    try {
        const commun = { montant: f.montant, date: f.date, reference: f.reference || null, libelle: f.libelle || null };
        const r = f.type === 'virement'
            ? await post('tresorerie/virements', { ...commun, de: f.de, vers: f.vers })
            : await post('tresorerie/operations', { ...commun, type: f.type, compte_id: f.compte_id, categorie_id: f.categorie_id, fournisseur_id: f.fournisseur_id, reception_id: f.type === 'paiement_fournisseur' ? f.reception_id : null });
        emit('fait', r);
    } catch (e) {
        erreur.value = e.message;
    } finally {
        envoi.value = false;
    }
}
</script>
