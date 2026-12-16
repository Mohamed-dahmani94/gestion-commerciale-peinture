<template>
    <div class="space-y-4">
        <!-- Note 20 : rapport de trésorerie imprimable -->
        <div class="no-print flex flex-wrap items-end gap-2">
            <router-link to="/tresorerie" class="btn-secondary h-10"><Icone nom="retour" :size="16" /> {{ t('Trésorerie') }}</router-link>
            <div><label class="label">{{ t('Du') }}</label><input v-model="du" type="date" class="input h-10 w-auto" /></div>
            <div><label class="label">{{ t('Au') }}</label><input v-model="au" type="date" class="input h-10 w-auto" /></div>
            <button class="btn-primary h-10" @click="charger"><Icone nom="filtre" :size="16" />{{ t('Appliquer') }}</button>
            <span class="flex-1"></span>
            <button class="btn-secondary h-10" :disabled="!r" @click="exporter"><Icone nom="telecharger" :size="16" />CSV</button>
            <button class="btn-secondary h-10" :disabled="!r" @click="imprimer"><Icone nom="imprimer" :size="16" />{{ t('Imprimer le rapport') }}</button>
        </div>
        <Message :texte="erreur" />

        <div v-if="r" class="card space-y-6 print:shadow-none print:ring-0">
            <div class="flex flex-wrap justify-between gap-3 border-b pb-3">
                <EnteteSociete :langue="i18n.locale" />
                <div class="text-end">
                    <div class="text-xl font-bold">{{ t('RAPPORT DE TRÉSORERIE') }}</div>
                    <div class="text-sm">{{ fmt.date(r.periode.du) }} → {{ fmt.date(r.periode.au) }}</div>
                    <div class="text-xs text-slate-500">{{ t('Édité le') }} {{ new Date().toLocaleString(i18n.locale === 'ar' ? 'ar-DZ' : 'fr-FR') }}</div>
                </div>
            </div>

            <!-- Résumé -->
            <div class="grid grid-cols-3 gap-3 text-center">
                <div class="rounded-xl bg-emerald-50 p-3"><div class="text-xs text-emerald-800">{{ t('Entrées') }}</div><div class="tabular text-lg font-semibold">{{ fmt.da(r.resume.entrees) }}</div></div>
                <div class="rounded-xl bg-red-50 p-3"><div class="text-xs text-red-800">{{ t('Sorties') }}</div><div class="tabular text-lg font-semibold">{{ fmt.da(r.resume.sorties) }}</div></div>
                <div class="rounded-xl bg-slate-50 p-3"><div class="text-xs text-slate-600">{{ t('Résultat de trésorerie') }}</div><div class="tabular text-lg font-semibold" :class="r.resume.net < 0 ? 'text-red-700' : 'text-emerald-700'">{{ fmt.da(r.resume.net) }}</div></div>
            </div>
            <p class="text-xs text-slate-500">{{ t('Hors virements entre comptes et mouvements annulés.') }}</p>

            <!-- État des comptes -->
            <section class="break-inside-avoid">
                <h2 class="h2 mb-2">{{ t('État des comptes') }}</h2>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ t('Compte') }}</th><th class="text-end">{{ t('Solde au début') }}</th><th class="text-end">{{ t('Entrées') }}</th><th class="text-end">{{ t('Sorties') }}</th><th class="text-end">{{ t('Solde à la fin') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="c in r.caisse" :key="c.compte">
                                <td>{{ c.compte }}</td>
                                <td class="text-end tabular whitespace-nowrap">{{ fmt.da(c.ouverture) }}</td>
                                <td class="text-end tabular whitespace-nowrap text-emerald-700">{{ fmt.da(c.entrees) }}</td>
                                <td class="text-end tabular whitespace-nowrap text-red-700">{{ fmt.da(c.sorties) }}</td>
                                <td class="text-end tabular whitespace-nowrap font-semibold">{{ fmt.da(c.cloture) }}</td>
                            </tr>
                        </tbody>
                        <tfoot><tr class="font-semibold">
                            <td>{{ t('Total') }}</td>
                            <td class="text-end tabular whitespace-nowrap">{{ fmt.da(somme(r.caisse, 'ouverture')) }}</td>
                            <td class="text-end tabular whitespace-nowrap">{{ fmt.da(somme(r.caisse, 'entrees')) }}</td>
                            <td class="text-end tabular whitespace-nowrap">{{ fmt.da(somme(r.caisse, 'sorties')) }}</td>
                            <td class="text-end tabular whitespace-nowrap">{{ fmt.da(somme(r.caisse, 'cloture')) }}</td>
                        </tr></tfoot>
                    </table>
                </div>
            </section>

            <div class="grid gap-6 md:grid-cols-2 print:grid-cols-2">
                <section class="break-inside-avoid">
                    <h2 class="h2 mb-2">{{ t('Entrées par mode') }}</h2>
                    <table class="table">
                        <tbody>
                            <tr v-for="m in r.par_mode" :key="m.mode"><td>{{ t(MODES[m.mode] ?? 'Autre') }}</td><td class="text-end text-slate-500">{{ m.nombre }}</td><td class="text-end tabular whitespace-nowrap">{{ fmt.da(m.total) }}</td></tr>
                            <tr v-if="!r.par_mode.length"><td class="text-slate-400">{{ t('Aucune donnée sur la période') }}</td></tr>
                        </tbody>
                    </table>
                </section>
                <section class="break-inside-avoid">
                    <h2 class="h2 mb-2">{{ t('Sorties par catégorie') }}</h2>
                    <table class="table">
                        <tbody>
                            <tr v-for="c in r.par_categorie" :key="c.libelle"><td>{{ LIB_TYPE[c.libelle] ? t(LIB_TYPE[c.libelle]) : c.libelle }}</td><td class="text-end tabular whitespace-nowrap">{{ fmt.da(c.total) }}</td></tr>
                            <tr v-if="!r.par_categorie.length"><td class="text-slate-400">{{ t('Aucune donnée sur la période') }}</td></tr>
                        </tbody>
                    </table>
                </section>
                <section class="break-inside-avoid">
                    <h2 class="h2 mb-2">{{ t('Meilleurs encaissements clients') }}</h2>
                    <table class="table">
                        <tbody>
                            <tr v-for="(c, i) in r.top_encaissements" :key="i"><td>{{ i + 1 }}. {{ c.client }}</td><td class="text-end tabular whitespace-nowrap">{{ fmt.da(c.total) }}</td></tr>
                            <tr v-if="!r.top_encaissements.length"><td class="text-slate-400">{{ t('Aucune donnée sur la période') }}</td></tr>
                        </tbody>
                    </table>
                </section>
                <section class="break-inside-avoid">
                    <h2 class="h2 mb-2">{{ t('Plus grosses créances clients') }} <span class="text-xs font-normal text-slate-500">({{ t('aujourd\'hui') }})</span></h2>
                    <table class="table">
                        <tbody>
                            <tr v-for="(c, i) in r.top_creances" :key="i">
                                <td>{{ i + 1 }}. {{ c.client }}</td>
                                <td class="text-end tabular whitespace-nowrap" :class="c.plafond && c.solde > c.plafond ? 'text-red-700' : ''">{{ fmt.da(c.solde) }}</td>
                            </tr>
                            <tr v-if="!r.top_creances.length"><td class="text-slate-400">{{ t('Aucune créance') }}</td></tr>
                        </tbody>
                    </table>
                </section>
            </div>

            <!-- Évolution sur 12 mois -->
            <section class="break-inside-avoid">
                <h2 class="h2 mb-2">{{ t('Évolution sur 12 mois') }}</h2>
                <table class="table">
                    <thead><tr><th>{{ t('Mois') }}</th><th class="w-1/2"></th><th class="text-end">{{ t('Entrées') }}</th><th class="text-end">{{ t('Sorties') }}</th><th class="text-end">{{ t('Net') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="m in r.mois" :key="m.mois">
                            <td class="whitespace-nowrap">{{ libMois(m.mois) }}</td>
                            <td>
                                <div class="h-1.5 rounded-full bg-emerald-500" :style="{ width: largeur(m.entrees) }"></div>
                                <div class="mt-0.5 h-1.5 rounded-full bg-red-400" :style="{ width: largeur(m.sorties) }"></div>
                            </td>
                            <td class="text-end tabular whitespace-nowrap">{{ fmt.da0(m.entrees) }}</td>
                            <td class="text-end tabular whitespace-nowrap">{{ fmt.da0(m.sorties) }}</td>
                            <td class="text-end tabular whitespace-nowrap font-medium" :class="m.entrees - m.sorties < 0 ? 'text-red-700' : ''">{{ fmt.da0(m.entrees - m.sorties) }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
            <PiedSociete />
        </div>
        <p v-else-if="!erreur">{{ t('Chargement...') }}</p>
    </div>
</template>

<script setup>
import { imprimer as imprimerPage } from '../impression';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { get } from '../api';
import { fmt, i18n, t } from '../i18n';
import { telechargerCsv } from '../csv';
import Message from '../components/Message.vue';
import EnteteSociete from '../components/EnteteSociete.vue';
import PiedSociete from '../components/PiedSociete.vue';
import { majSociete } from '../societe';

const route = useRoute();
const MODES = { especes: 'Espèces', cheque: 'Chèque', virement: 'Virement' };
const LIB_TYPE = { paiement_fournisseur: 'Paiements fournisseurs', depense: 'Dépenses', remboursement: 'Remboursements clients', retrait: 'Retraits', ajustement: 'Ajustement' };
const r = ref(null);
const erreur = ref('');
const iso = (x) => new Date(x.getTime() - x.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const n = new Date();
const du = ref(route.query.du || iso(new Date(n.getFullYear(), n.getMonth(), 1)));
const au = ref(route.query.au || iso(n));

const somme = (l, k) => l.reduce((s, x) => s + Number(x[k] || 0), 0);
const maxMois = computed(() => Math.max(1, ...(r.value?.mois ?? []).flatMap((m) => [m.entrees, m.sorties])));
const largeur = (v) => `${Math.max(0.5, (v / maxMois.value) * 100)}%`;
const libMois = (m) => new Date(`${m}-01T00:00:00`).toLocaleDateString(i18n.locale === 'ar' ? 'ar-DZ' : 'fr-FR', { month: 'short', year: 'numeric' });

async function charger() {
    erreur.value = '';
    try {
        r.value = await get('tresorerie/rapport', { du: du.value, au: au.value });
        majSociete(r.value.societe);
    } catch (e) { erreur.value = e.message; }
}
function exporter() {
    const x = r.value;
    const lignes = [
        [t('Période'), `${x.periode.du} → ${x.periode.au}`],
        [t('Entrées'), x.resume.entrees], [t('Sorties'), x.resume.sorties], [t('Résultat de trésorerie'), x.resume.net], [],
        [t('Compte'), t('Solde au début'), t('Entrées'), t('Sorties'), t('Solde à la fin')],
        ...x.caisse.map((c) => [c.compte, c.ouverture, c.entrees, c.sorties, c.cloture]), [],
        [t('Entrées par mode')], ...x.par_mode.map((m) => [t(MODES[m.mode] ?? 'Autre'), m.total, m.nombre]), [],
        [t('Sorties par catégorie')], ...x.par_categorie.map((c) => [LIB_TYPE[c.libelle] ? t(LIB_TYPE[c.libelle]) : c.libelle, c.total]), [],
        [t('Mois'), t('Entrées'), t('Sorties')], ...x.mois.map((m) => [m.mois, m.entrees, m.sorties]),
    ];
    telechargerCsv(`rapport-tresorerie-${x.periode.du}-${x.periode.au}`, [t('RAPPORT DE TRÉSORERIE')], lignes);
}
const imprimer = () => imprimerPage();
onMounted(charger);
</script>
