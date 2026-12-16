<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex-1">
                <h1 class="h1">{{ t('Soldes') }}</h1>
                <p class="muted mt-1">{{ t('Ce que les clients nous doivent et ce que nous devons aux fournisseurs') }}</p>
            </div>
            <button class="btn-secondary btn-sm no-print" :disabled="!d" @click="exporter"><Icone nom="telecharger" :size="16" />{{ t('Exporter (CSV)') }}</button>
            <button class="btn-secondary btn-sm no-print" @click="imprimer"><Icone nom="imprimer" :size="16" />{{ t('Imprimer') }}</button>
        </div>

        <!-- Note 18 : période du … au … -->
        <div class="no-print flex flex-wrap items-end gap-2">
            <div><label class="label">{{ t('Du') }}</label><input v-model="du" type="date" class="input h-10 w-auto" /></div>
            <div><label class="label">{{ t('Au') }}</label><input v-model="au" type="date" class="input h-10 w-auto" /></div>
            <button class="btn-primary h-10" @click="charger"><Icone nom="filtre" :size="16" />{{ t('Appliquer') }}</button>
            <button v-if="enPeriode" class="btn-ghost h-10" @click="du = ''; au = ''; charger()">{{ t('Tout l\'historique') }}</button>
        </div>
        <p v-if="enPeriode" class="text-sm text-slate-600">
            {{ t('Période') }} : {{ du ? fmt.date(du) : '…' }} → {{ au ? fmt.date(au) : '…' }} ·
            {{ t('Ventes') }} {{ fmt.da0(d.totaux.ventes_periode) }} · {{ t('Encaissé') }} {{ fmt.da0(d.totaux.encaisse_periode) }} ·
            {{ t('Achats') }} {{ fmt.da0(d.totaux.achats_periode) }} · {{ t('Payé') }} {{ fmt.da0(d.totaux.paye_periode) }}
        </p>

        <div v-if="d" class="grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-3">
            <StatTuile :label="t('À recevoir des clients')" :valeur="fmt.da0(d.totaux.a_recevoir)" icone="clients" teinte="bg-amber-50 text-amber-600"
                :sous="`${nbClientsDebiteurs} ${t('clients')}` + (d.totaux.avances_clients ? ` · ${t('avances')} ${fmtBrut.da0(d.totaux.avances_clients)}` : '')" />
            <StatTuile :label="t('À payer aux fournisseurs')" :valeur="fmt.da0(d.totaux.a_payer)" icone="reception" teinte="bg-red-50 text-red-600"
                :sous="`${d.fournisseurs.filter((f) => f.solde > 0).length} ${t('fournisseurs')}`" />
            <StatTuile class="col-span-2 lg:col-span-1" :label="t('Position nette')" :valeur="fmt.da0(net)" icone="argent"
                :teinte="net >= 0 ? 'bg-emerald-50 text-emerald-600' : 'bg-red-50 text-red-600'" :sous="t('À recevoir − à payer')" />
        </div>

        <div class="no-print flex flex-wrap items-center gap-3">
            <div class="onglets w-full sm:w-auto sm:min-w-72">
                <button :class="onglet === 'clients' && 'actif'" @click="onglet = 'clients'"><Icone nom="clients" :size="16" />{{ t('Clients') }}</button>
                <button :class="onglet === 'fournisseurs' && 'actif'" @click="onglet = 'fournisseurs'"><Icone nom="reception" :size="16" />{{ t('Fournisseurs') }}</button>
            </div>
            <div class="relative min-w-0 flex-1">
                <Icone nom="recherche" :size="16" class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-slate-400" />
                <input v-model="q" class="input h-10 ps-9" :placeholder="t('Rechercher...')" />
            </div>
            <select v-model="tri" class="input h-10 w-auto">
                <option value="solde">{{ t('Plus gros solde') }}</option>
                <option value="nom">{{ t('Nom') }}</option>
                <option value="ancien">{{ t('Dernier paiement le plus ancien') }}</option>
            </select>
            <label class="flex items-center gap-2 text-sm text-slate-600"><input v-model="nonNuls" type="checkbox" />{{ t('Masquer les soldes à zéro') }}</label>
        </div>

        <section class="card p-0 md:p-0">
            <div v-if="!d" class="space-y-2 p-4"><div v-for="i in 5" :key="i" class="h-12 animate-pulse rounded-xl bg-slate-100"></div></div>
            <p v-else-if="!lignes.length" class="p-10 text-center text-sm text-slate-400">{{ t('Aucun solde à afficher') }}</p>
            <template v-else>
                <div class="hidden gap-3 border-b border-slate-100 bg-slate-50/80 px-5 py-2.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500 md:grid md:rounded-t-2xl" :class="grille">
                    <span>{{ onglet === 'clients' ? t('Client') : t('Fournisseur') }}</span>
                    <span v-if="enPeriode" class="text-end">{{ t('Ouverture') }}</span>
                    <span class="text-end">{{ onglet === 'clients' ? t('Ventes') : t('Achats') }}</span>
                    <span class="text-end">{{ t('Payé') }}</span>
                    <span class="text-end">{{ enPeriode ? t('Clôture') : t('Solde') }}</span>
                </div>
                <ul class="divide-y divide-slate-100">
                    <li v-for="l in lignes" :key="l.id">
                        <router-link :to="onglet === 'clients' ? `/clients/${l.id}` : `/fournisseurs/${l.id}`"
                            class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 px-4 py-3 hover:bg-slate-50 md:px-5" :class="grille">
                            <span class="flex min-w-0 items-center gap-3">
                                <Avatar :nom="l.nom" />
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-medium text-slate-900">{{ l.nom }}</span>
                                    <span class="block truncate text-xs text-slate-500">
                                        <span class="font-mono">{{ l.code }}</span>
                                        <template v-if="l.commercial"> · {{ l.commercial }}</template>
                                        <template v-if="dernierPaiement(l)"> · {{ t('payé le') }} {{ fmt.date(dernierPaiement(l)) }}</template>
                                        <template v-else-if="l.solde > 0"> · {{ t('aucun paiement') }}</template>
                                    </span>
                                    <span v-if="onglet === 'clients' && l.plafond > 0 && l.solde > 0" class="mt-1.5 block h-1 w-40 max-w-full overflow-hidden rounded-full bg-slate-100">
                                        <span class="block h-full rounded-full" :class="l.solde > l.plafond ? 'bg-red-500' : 'bg-emerald-500'" :style="{ width: Math.min(100, (l.solde / l.plafond) * 100) + '%' }"></span>
                                    </span>
                                </span>
                            </span>
                            <span v-if="enPeriode" class="tabular hidden text-end text-sm text-slate-600 md:block">{{ fmt.da0(l.periode.ouverture) }}</span>
                            <span class="tabular hidden text-end text-sm text-slate-600 md:block">{{ fmt.da0(plus(l)) }}</span>
                            <span class="tabular hidden text-end text-sm text-slate-600 md:block">{{ fmt.da0(moins(l)) }}</span>
                            <span class="text-end">
                                <span class="tabular block text-sm font-semibold" :class="l.solde > 0 ? 'text-slate-900' : l.solde < 0 ? 'text-emerald-700' : 'text-slate-400'">{{ fmt.da0(Math.abs(l.solde)) }}</span>
                                <span v-if="l.solde < 0" class="block text-[11px] text-emerald-700">{{ t('avance') }}</span>
                                <span v-else-if="onglet === 'clients' && l.plafond > 0 && l.solde > l.plafond" class="block text-[11px] text-red-700">{{ t('Plafond dépassé') }}</span>
                            </span>
                        </router-link>
                    </li>
                </ul>
                <div class="flex justify-between border-t border-slate-200 px-4 py-3 text-sm md:px-5">
                    <span class="font-medium text-slate-600">{{ lignes.length }} {{ onglet === 'clients' ? t('clients') : t('fournisseurs') }}</span>
                    <span class="tabular font-semibold text-slate-900">{{ t('Total') }} : {{ fmt.da0(lignes.reduce((s, l) => s + l.solde, 0)) }}</span>
                </div>
            </template>
        </section>
    </div>
</template>

<script setup>
import { imprimer as imprimerPage } from '../impression';
import { computed, onMounted, ref } from 'vue';
import { get } from '../api';
import { fmt, fmtBrut, t } from '../i18n';
import { telechargerCsv } from '../csv';
import StatTuile from '../components/StatTuile.vue';
import Avatar from '../components/Avatar.vue';

const d = ref(null);
const onglet = ref('clients');
const q = ref('');
const tri = ref('solde');
const nonNuls = ref(true);
const du = ref('');
const au = ref('');
const enPeriode = computed(() => !!(d.value?.periode?.du || d.value?.periode?.au));
const grille = computed(() => enPeriode.value ? 'md:grid-cols-[minmax(0,1fr)_8rem_8rem_8rem_9rem]' : 'md:grid-cols-[minmax(0,1fr)_8rem_8rem_9rem]');
// En période : mouvements de la période ; sinon : cumul depuis le début
const plus = (l) => enPeriode.value ? l.periode.plus : (onglet.value === 'clients' ? l.ventes : l.achats);
const moins = (l) => enPeriode.value ? l.periode.moins : l.paye;

const net = computed(() => (d.value ? d.value.totaux.a_recevoir - d.value.totaux.a_payer : 0));
const nbClientsDebiteurs = computed(() => d.value?.clients.filter((c) => c.solde > 0).length ?? 0);
const dernierPaiement = (l) => (onglet.value === 'clients' ? l.dernier_reglement : l.dernier_paiement);

const lignes = computed(() => {
    if (!d.value) return [];
    const s = q.value.toLowerCase();
    const l = d.value[onglet.value].filter((x) => (!nonNuls.value || Math.abs(x.solde) >= 0.01)
        && (!s || x.nom.toLowerCase().includes(s) || (x.code || '').toLowerCase().includes(s)));
    if (tri.value === 'nom') return [...l].sort((a, b) => a.nom.localeCompare(b.nom));
    if (tri.value === 'ancien') return [...l].sort((a, b) => (dernierPaiement(a) || '0000') .localeCompare(dernierPaiement(b) || '0000'));
    return [...l].sort((a, b) => b.solde - a.solde);
});

function exporter() {
    const cli = onglet.value === 'clients';
    const p = enPeriode.value;
    const entetes = ['Code', 'Nom', ...(p ? ['Ouverture'] : []), cli ? 'Ventes TTC' : 'Achats TTC', 'Payé', p ? 'Clôture' : 'Solde', ...(cli ? ['Plafond'] : []), 'Dernier paiement'];
    const rows = lignes.value.map((l) => [l.code, l.nom, ...(p ? [l.periode.ouverture] : []), plus(l), moins(l), l.solde, ...(cli ? [l.plafond] : []), dernierPaiement(l) || '']);
    telechargerCsv(`soldes-${onglet.value}${p ? `-${du.value || 'debut'}-${au.value || 'fin'}` : ''}`, entetes, rows);
}
const imprimer = () => imprimerPage();
async function charger() { d.value = await get('soldes', { du: du.value || undefined, au: au.value || undefined }); }
onMounted(charger);
</script>
