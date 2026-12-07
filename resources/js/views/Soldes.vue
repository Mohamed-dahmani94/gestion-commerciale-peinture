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
                <div class="hidden grid-cols-[minmax(0,1fr)_8rem_8rem_9rem] gap-3 border-b border-slate-100 bg-slate-50/80 px-5 py-2.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500 md:grid md:rounded-t-2xl">
                    <span>{{ onglet === 'clients' ? t('Client') : t('Fournisseur') }}</span>
                    <span class="text-end">{{ onglet === 'clients' ? t('Ventes') : t('Achats') }}</span>
                    <span class="text-end">{{ onglet === 'clients' ? t('Payé') : t('Payé') }}</span>
                    <span class="text-end">{{ t('Solde') }}</span>
                </div>
                <ul class="divide-y divide-slate-100">
                    <li v-for="l in lignes" :key="l.id">
                        <router-link :to="onglet === 'clients' ? `/clients/${l.id}` : `/fournisseurs/${l.id}`"
                            class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 px-4 py-3 hover:bg-slate-50 md:grid-cols-[minmax(0,1fr)_8rem_8rem_9rem] md:px-5">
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
                            <span class="tabular hidden text-end text-sm text-slate-600 md:block">{{ fmt.da0(onglet === 'clients' ? l.ventes : l.achats) }}</span>
                            <span class="tabular hidden text-end text-sm text-slate-600 md:block">{{ fmt.da0(l.paye) }}</span>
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
import { computed, onMounted, ref } from 'vue';
import { get } from '../api';
import { fmtBrut, t } from '../i18n';
import StatTuile from '../components/StatTuile.vue';
import Avatar from '../components/Avatar.vue';

const d = ref(null);
const onglet = ref('clients');
const q = ref('');
const tri = ref('solde');
const nonNuls = ref(true);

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
    const entetes = ['Code', 'Nom', cli ? 'Ventes TTC' : 'Achats TTC', 'Payé', 'Solde', cli ? 'Plafond' : '', 'Dernier paiement'];
    const rows = lignes.value.map((l) => [l.code, l.nom, cli ? l.ventes : l.achats, l.paye, l.solde, cli ? l.plafond : '', dernierPaiement(l) || '']);
    const csv = [entetes, ...rows].map((r) => r.map((v) => `"${String(v ?? '').replace(/"/g, '""')}"`).join(';')).join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
    a.download = `soldes-${onglet.value}-${new Date().toISOString().slice(0, 10)}.csv`;
    a.click();
}
const imprimer = () => window.print();
onMounted(async () => { d.value = await get('soldes'); });
</script>
