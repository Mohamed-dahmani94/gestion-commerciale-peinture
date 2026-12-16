<template>
    <div v-if="d" class="space-y-5">
        <!-- En-tête -->
        <div class="flex flex-wrap items-center gap-3">
            <Avatar :nom="f.raison_sociale" class="size-12 text-base" />
            <div class="min-w-0 flex-1">
                <h1 class="h1 truncate">{{ f.raison_sociale }}</h1>
                <p class="muted flex flex-wrap gap-x-3">
                    <span class="font-mono">{{ f.code }}</span>
                    <a v-if="f.telephone" :href="`tel:${f.telephone}`" class="lien inline-flex items-center gap-1"><Icone nom="telephone" :size="14" />{{ f.telephone }}</a>
                    <span v-if="f.adresse" class="inline-flex items-center gap-1"><Icone nom="lieu" :size="14" />{{ f.adresse }}</span>
                    <span v-if="f.nif">NIF {{ f.nif }}</span><span v-if="f.rc">RC {{ f.rc }}</span>
                </p>
                <ChoixCategorie class="mt-1" type="fournisseur" :tiers="f" @change="(m) => Object.assign(d.fournisseur, m)" />
            </div>
            <div class="no-print flex flex-wrap gap-2">
                <button class="btn-secondary btn-sm" @click="fenetre = 'modifier'"><Icone nom="parametres" :size="16" />{{ t('Modifier') }}</button>
                <router-link :to="`/receptions/nouvelle?fournisseur=${f.id}`" class="btn-secondary btn-sm"><Icone nom="reception" :size="16" />{{ t('Nouvelle réception') }}</router-link>
                <button class="btn-primary btn-sm" @click="ouvrirPaiement()"><Icone nom="encaissement" :size="16" />{{ t('Payer') }}</button>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-3 md:gap-4">
            <div class="card"><p class="text-xs font-medium text-slate-500 md:text-[13px]">{{ t('Achats') }}</p><p class="tabular mt-2 text-lg font-semibold text-slate-900 md:text-2xl">{{ fmt.da0(d.compte.achats) }}</p></div>
            <div class="card"><p class="text-xs font-medium text-slate-500 md:text-[13px]">{{ t('Payé') }}</p><p class="tabular mt-2 text-lg font-semibold text-slate-900 md:text-2xl">{{ fmt.da0(d.compte.paiements) }}</p></div>
            <div class="card" :class="d.compte.solde > 0 ? 'bg-red-50/60 ring-red-100' : 'bg-emerald-50/60 ring-emerald-100'">
                <p class="text-xs font-medium md:text-[13px]" :class="d.compte.solde > 0 ? 'text-red-800' : 'text-emerald-800'">{{ d.compte.solde > 0 ? t('Reste à payer') : d.compte.solde < 0 ? t('Avance versée') : t('Soldé') }}</p>
                <p class="tabular mt-2 text-lg font-semibold text-slate-900 md:text-2xl">{{ fmt.da0(Math.abs(d.compte.solde)) }}</p>
            </div>
        </div>

        <div class="onglets no-print max-w-md">
            <button v-for="o in ONGLETS" :key="o.k" :class="onglet === o.k && 'actif'" @click="onglet = o.k">{{ t(o.l) }}</button>
        </div>

        <!-- Relevé de compte -->
        <section v-if="onglet === 'releve'" class="card">
            <div class="mb-3 flex items-center gap-2">
                <h2 class="h2 flex-1">{{ t('Relevé de compte') }}</h2>
                <router-link :to="`/fournisseurs/${f.id}/releve`" class="btn-ghost btn-sm no-print"><Icone nom="filtre" :size="16" />{{ t('Relevé détaillé par période') }}</router-link>
                <button class="btn-ghost btn-sm no-print" @click="imprimer"><Icone nom="imprimer" :size="16" />{{ t('Imprimer') }}</button>
            </div>
            <p v-if="!d.releve.length" class="py-8 text-center text-sm text-slate-400">{{ t('Aucune opération') }}</p>
            <table v-else class="table tabular">
                <thead><tr><th>{{ t('Date') }}</th><th>{{ t('Pièce') }}</th><th class="hidden md:table-cell">{{ t('Libellé') }}</th><th class="text-end">{{ t('Achat') }}</th><th class="text-end">{{ t('Paiement') }}</th><th class="text-end">{{ t('Solde') }}</th></tr></thead>
                <tbody>
                    <tr v-for="l in d.releve" :key="l.type + l.id">
                        <td>{{ fmt.date(l.date) }}</td>
                        <td><span class="inline-flex items-center gap-1.5"><Icone :nom="l.type === 'reception' ? 'reception' : 'encaissement'" :size="14" class="text-slate-400" /><span class="font-mono text-xs">{{ l.numero }}</span></span></td>
                        <td class="hidden text-slate-500 md:table-cell">{{ l.libelle }}</td>
                        <td class="text-end">{{ l.debit ? fmt.da(l.debit) : '' }}</td>
                        <td class="text-end text-emerald-700">{{ l.credit ? fmt.da(l.credit) : '' }}</td>
                        <td class="text-end font-semibold" :class="l.solde > 0 ? 'text-slate-900' : 'text-emerald-700'">{{ fmt.da(l.solde) }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <!-- Réceptions -->
        <section v-if="onglet === 'receptions'" class="space-y-3">
            <p v-if="!d.receptions.length" class="card py-8 text-center text-sm text-slate-400">{{ t('Aucune réception') }}</p>
            <div v-for="r in d.receptions" :key="r.id" class="card">
                <div class="flex flex-wrap items-center gap-2">
                    <router-link :to="`/receptions/${r.id}`" class="lien font-mono text-sm font-semibold">{{ r.numero }}</router-link>
                    <span class="text-sm text-slate-500">{{ fmt.date(r.date) }}</span>
                    <span v-if="r.reference_fournisseur" class="badge bg-slate-100 text-slate-600">{{ t('Réf.') }} {{ r.reference_fournisseur }}</span>
                    <span class="flex-1"></span>
                    <span class="tabular font-semibold text-slate-900">{{ fmt.da(r.montant_ttc) }}</span>
                    <span v-if="r.reste > 0" class="badge bg-amber-100 text-amber-900">{{ t('reste') }} {{ fmt.da0(r.reste) }}</span>
                    <span v-else class="badge bg-emerald-100 text-emerald-800">{{ t('Payée') }}</span>
                    <button v-if="r.reste > 0" class="btn-secondary btn-sm no-print" @click="ouvrirPaiement(r)">{{ t('Payer') }}</button>
                    <button class="btn-icon no-print size-8" :title="t('Corriger le montant')" @click="corriger(r)"><Icone nom="parametres" :size="15" /></button>
                </div>
                <ul class="mt-2 space-y-1 text-sm text-slate-600">
                    <li v-for="l in r.lignes" :key="l.id" class="flex flex-wrap gap-x-2">
                        <template v-if="l.type === 'vrac'">
                            <span>{{ articleLibelle(l.article) }}</span>
                            <span class="tabular text-slate-900">{{ fmt.n(l.quantite_saisie) }} {{ l.unite }}</span>
                            <router-link v-if="l.lot" :to="`/lots/${l.lot.id}`" class="lien font-mono text-xs">{{ l.lot.numero }}</router-link>
                        </template>
                        <template v-else><span>{{ l.composant?.nom }}</span><span class="tabular text-slate-900">× {{ fmt.n(l.quantite, 0) }}</span></template>
                        <span v-if="l.prix_unitaire" class="text-slate-400">@ {{ fmt.da(l.prix_unitaire) }}</span>
                    </li>
                </ul>
            </div>
        </section>

        <!-- Paiements -->
        <section v-if="onglet === 'paiements'" class="card p-0 md:p-0">
            <p v-if="!d.paiements.length" class="py-8 text-center text-sm text-slate-400">{{ t('Aucun paiement') }}</p>
            <ul class="divide-y divide-slate-100">
                <li v-for="p in d.paiements" :key="p.id" class="flex items-center gap-3 px-4 py-3 md:px-5" :class="p.annule && 'opacity-50'">
                    <span class="flex size-9 flex-none items-center justify-center rounded-full bg-slate-100 text-slate-600"><Icone nom="encaissement" :size="17" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-slate-900" :class="p.annule && 'line-through'">{{ nom({ nom_fr: p.compte?.nom, nom_ar: p.compte?.nom_ar }) }}<template v-if="p.reference"> · <span class="ltr">{{ p.reference }}</span></template></p>
                        <p class="truncate text-xs text-slate-500">{{ fmt.date(p.date) }} · <span class="font-mono">{{ p.numero }}</span><template v-if="p.reception"> · <span class="font-mono">{{ p.reception.numero }}</span></template><template v-if="p.libelle"> · {{ p.libelle }}</template></p>
                    </div>
                    <span v-if="p.annule" class="badge bg-slate-100 text-slate-600">{{ t('Annulé') }}</span>
                    <span class="tabular text-sm font-semibold text-slate-900">{{ fmt.da(-p.montant) }}</span>
                    <button v-if="!p.annule" class="btn-icon no-print size-8" :title="t('Annuler')" @click="annulerPaiement(p)"><Icone nom="fermer" :size="16" /></button>
                </li>
            </ul>
        </section>

        <Fenetre :ouvert="fenetre === 'payer'" :titre="`${t('Payer')} ${f.raison_sociale}`" @fermer="fenetre = null">
            <OperationTresorerie v-if="fenetre === 'payer' && tresorerie" :comptes="tresorerie.comptes" :fournisseur-fixe="f.id"
                :receptions="receptionsAPayer" :reception="receptionChoisie?.id ?? null"
                :montant="receptionChoisie ? Number(receptionChoisie.reste) : d.compte.solde > 0 ? d.compte.solde : null" @fait="fenetre = null; charger()" />
        </Fenetre>
        <Fenetre :ouvert="fenetre === 'modifier'" :titre="t('Modifier le fournisseur')" @fermer="fenetre = null">
            <FormFournisseur v-if="fenetre === 'modifier'" :fournisseur="f" @fait="fenetre = null; charger()" />
        </Fenetre>
    </div>
    <div v-else-if="erreur"><Message :texte="erreur" /></div>
    <div v-else class="space-y-3"><div class="card h-20 animate-pulse bg-slate-100/60"></div><div class="card h-64 animate-pulse bg-slate-100/60"></div></div>
</template>

<script setup>
import { imprimer as imprimerPage } from '../impression';
import { computed, onMounted, ref } from 'vue';
import { get, post, put } from '../api';
import { nom, t } from '../i18n';
import Avatar from '../components/Avatar.vue';
import Message from '../components/Message.vue';
import Fenetre from '../components/Fenetre.vue';
import OperationTresorerie from '../components/OperationTresorerie.vue';
import FormFournisseur from '../components/FormFournisseur.vue';
import ChoixCategorie from '../components/ChoixCategorie.vue';

const props = defineProps({ id: [String, Number] });
const ONGLETS = [{ k: 'releve', l: 'Relevé' }, { k: 'receptions', l: 'Réceptions' }, { k: 'paiements', l: 'Paiements' }];
const d = ref(null);
const erreur = ref('');
const onglet = ref('releve');
const fenetre = ref(null);
const tresorerie = ref(null);
const f = computed(() => d.value.fournisseur);

async function charger() {
    try { d.value = await get(`fournisseurs/${props.id}`); } catch (e) { erreur.value = e.message; }
}
const receptionChoisie = ref(null);
const receptionsAPayer = computed(() => d.value.receptions.filter((r) => r.reste > 0));
async function ouvrirPaiement(r = null) {
    receptionChoisie.value = r;
    fenetre.value = 'payer';
    if (!tresorerie.value) tresorerie.value = await get('tresorerie');
}
async function corriger(r) {
    const v = prompt(`${t('Montant de l\'achat')} ${r.numero} (DA TTC)`, r.montant_ttc);
    if (v === null || v === '' || isNaN(Number(v.replace(',', '.')))) return;
    try { await put(`receptions/${r.id}/montant`, { montant_ttc: Number(v.replace(',', '.')) }); charger(); } catch (e) { alert(e.message); }
}
async function annulerPaiement(p) {
    if (!confirm(`${t('Annuler ce paiement ?')} ${p.numero}`)) return;
    try { await post(`tresorerie/mouvements/${p.id}/annuler`); charger(); } catch (e) { alert(e.message); }
}
const imprimer = () => imprimerPage();
onMounted(charger);
</script>
