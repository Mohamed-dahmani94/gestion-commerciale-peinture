<template>
    <div class="space-y-5 md:space-y-6">
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex-1">
                <h1 class="h1">{{ t('Trésorerie') }}</h1>
                <p class="muted mt-1">{{ t('Caisses, chèques et banque') }}</p>
            </div>
            <router-link :to="{ path: '/tresorerie/rapport', query: { du, au } }" class="btn-secondary no-print"><Icone nom="stats" :size="18" />{{ t('Rapport') }}</router-link>
            <button class="btn-secondary no-print" @click="ouvrir('virement')"><Icone nom="sync" :size="18" />{{ t('Virement') }}</button>
            <button class="btn-primary no-print" @click="ouvrir('depense')"><Icone nom="plus" :size="18" />{{ t('Nouvelle opération') }}</button>
        </div>

        <Message :texte="erreur" />

        <!-- Comptes -->
        <div v-if="d" class="grid gap-3 md:gap-4 lg:grid-cols-4">
            <div class="card flex flex-col justify-between bg-gradient-to-br from-brand-600 to-brand-800 text-white ring-brand-700 lg:row-span-1">
                <p class="flex items-center gap-2 text-sm text-white/80"><Icone nom="argent" :size="18" />{{ t('Trésorerie totale') }}</p>
                <p class="tabular mt-3 text-3xl font-semibold tracking-tight">{{ fmt.da0(d.total) }}</p>
                <p class="mt-1 text-xs text-white/70">{{ d.comptes.filter((c) => c.actif).length }} {{ t('comptes') }}</p>
            </div>
            <div class="scroll-fin -mx-3 flex gap-3 overflow-x-auto px-3 pb-1 lg:col-span-3 lg:mx-0 lg:grid lg:grid-cols-3 lg:overflow-visible lg:px-0 lg:pb-0">
                <button v-for="c in d.comptes.filter((x) => x.actif)" :key="c.id" class="card card-hover min-w-[11.5rem] flex-none text-start lg:min-w-0"
                    :class="filtre.compte_id === c.id && 'ring-2 ring-brand-500'" @click="filtre.compte_id = filtre.compte_id === c.id ? null : c.id; charger()">
                    <span class="flex items-center gap-2.5">
                        <span class="flex size-9 items-center justify-center rounded-xl" :class="TEINTE[c.type]"><Icone :nom="ICONE[c.type]" :size="18" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[13px] font-medium text-slate-700">{{ nom({ nom_fr: c.nom, nom_ar: c.nom_ar }) }}</span>
                            <span class="block truncate text-xs text-slate-400">{{ c.user ? c.user.name : t(LIB_TYPE[c.type]) }}</span>
                        </span>
                    </span>
                    <span class="tabular mt-3 block text-xl font-semibold" :class="c.solde < 0 ? 'text-red-700' : 'text-slate-900'">{{ fmt.da0(c.solde) }}</span>
                </button>
            </div>
        </div>
        <div v-else class="grid gap-3 lg:grid-cols-4"><div v-for="i in 4" :key="i" class="card h-32 animate-pulse bg-slate-100/60"></div></div>

        <!-- Période -->
        <div class="no-print flex flex-wrap items-center gap-2">
            <div class="scroll-fin -mx-3 flex gap-2 overflow-x-auto px-3 pb-1 md:mx-0 md:px-0">
                <button v-for="p in PERIODES" :key="p.k" class="chip flex-none" :class="periode === p.k && 'chip-actif'" @click="choisirPeriode(p.k)">{{ t(p.l) }}</button>
                <button class="chip flex-none" :class="periode === 'libre' && 'chip-actif'" @click="periode = 'libre'">{{ t('Personnalisée') }}</button>
            </div>
            <template v-if="periode === 'libre'">
                <input v-model="du" type="date" class="input h-9 w-auto text-[13px]" :aria-label="t('Du')" @change="actualiser" />
                <input v-model="au" type="date" class="input h-9 w-auto text-[13px]" :aria-label="t('Au')" @change="actualiser" />
            </template>
            <span v-else class="text-xs text-slate-400">{{ fmt.date(du) }} → {{ fmt.date(au) }}</span>
        </div>

        <div v-if="d" class="grid gap-4 lg:grid-cols-3">
            <section class="card space-y-4">
                <div class="grid grid-cols-2 gap-3">
                    <div class="rounded-xl bg-emerald-50 p-3">
                        <p class="flex items-center gap-1.5 text-xs font-medium text-emerald-800"><Icone nom="hausse" :size="14" />{{ t('Entrées') }}</p>
                        <p class="tabular mt-1 text-lg font-semibold text-slate-900">{{ fmt.da0(d.entrees) }}</p>
                    </div>
                    <div class="rounded-xl bg-red-50 p-3">
                        <p class="flex items-center gap-1.5 text-xs font-medium text-red-800"><Icone nom="baisse" :size="14" />{{ t('Sorties') }}</p>
                        <p class="tabular mt-1 text-lg font-semibold text-slate-900">{{ fmt.da0(d.sorties) }}</p>
                    </div>
                </div>
                <div class="flex items-baseline justify-between border-t border-slate-100 pt-3">
                    <span class="text-sm text-slate-500">{{ t('Résultat de trésorerie') }}</span>
                    <span class="tabular text-lg font-semibold" :class="d.entrees - d.sorties < 0 ? 'text-red-700' : 'text-emerald-700'"><span class="ltr">{{ d.entrees - d.sorties >= 0 ? '+' : '' }}</span>{{ fmt.da0(d.entrees - d.sorties) }}</span>
                </div>
                <dl class="space-y-2 border-t border-slate-100 pt-3 text-sm">
                    <div v-for="ty in RESUME" :key="ty.k" v-show="d.par_type[ty.k]" class="flex justify-between gap-2">
                        <dt class="text-slate-500">{{ t(ty.l) }}</dt>
                        <dd class="tabular font-medium text-slate-800">{{ fmt.da0(Math.abs(d.par_type[ty.k] || 0)) }}</dd>
                    </div>
                </dl>
            </section>
            <section class="card lg:col-span-2">
                <h2 class="h2 mb-1">{{ t('Dépenses par catégorie') }}</h2>
                <p class="muted mb-4">{{ t('Sur la période') }}</p>
                <BarresH :lignes="depensesParCategorie" :format="fmt.da0" couleur="#257de0" />
            </section>
        </div>

        <!-- Mouvements -->
        <section class="card p-0 md:p-0">
            <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4 md:p-5">
                <h2 class="h2 flex-1">{{ t('Mouvements') }}
                    <span v-if="filtre.compte_id" class="badge ms-1 bg-brand-50 text-brand-700">{{ d?.comptes.find((c) => c.id === filtre.compte_id)?.nom }}
                        <button class="ms-1" @click="filtre.compte_id = null; charger()"><Icone nom="fermer" :size="12" /></button></span>
                </h2>
                <select v-model="filtre.type" class="input no-print h-9 w-auto text-[13px]" @change="charger()">
                    <option v-for="o in FILTRES" :key="o.k" :value="o.k">{{ t(o.l) }}</option>
                </select>
                <select v-model="filtre.mode" class="input no-print h-9 w-auto text-[13px]" @change="charger()">
                    <option value="">{{ t('Tous les modes') }}</option>
                    <option v-for="(l, k) in MODES" :key="k" :value="k">{{ t(l) }}</option>
                </select>
                <select v-model="filtre.user_id" class="input no-print h-9 w-auto text-[13px]" @change="charger()">
                    <option :value="null">{{ t('Tous les utilisateurs') }}</option>
                    <option v-for="u in utilisateurs" :key="u.id" :value="u.id">{{ u.name }}</option>
                </select>
                <div class="no-print relative w-full sm:w-56">
                    <Icone nom="recherche" :size="16" class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-slate-400" />
                    <input v-model="filtre.q" class="input h-9 ps-9 text-[13px]" :placeholder="t('Rechercher...')" @input="chargerPlusTard" />
                </div>
            </div>
            <!-- Totaux du journal filtré (hors virements internes et mouvements annulés) -->
            <div v-if="totaux" class="grid grid-cols-2 gap-px border-b border-slate-100 bg-slate-100 text-sm sm:grid-cols-4">
                <div class="bg-white px-4 py-2"><span class="block text-xs text-slate-500">{{ t('Entrées') }}</span><span class="tabular font-semibold text-emerald-700">{{ fmt.da(totaux.entrees) }}</span></div>
                <div class="bg-white px-4 py-2"><span class="block text-xs text-slate-500">{{ t('Sorties') }}</span><span class="tabular font-semibold text-red-700">{{ fmt.da(totaux.sorties) }}</span></div>
                <div class="bg-white px-4 py-2"><span class="block text-xs text-slate-500">{{ t('Solde net') }}</span><span class="tabular font-semibold">{{ fmt.da(totaux.net) }}</span></div>
                <div class="bg-white px-4 py-2"><span class="block text-xs text-slate-500">{{ t('Mouvements') }}</span><span class="tabular font-semibold">{{ totaux.nombre }}</span></div>
            </div>
            <div class="no-print flex flex-wrap gap-2 border-b border-slate-100 px-4 py-2 md:px-5">
                <button class="btn-ghost btn-sm" @click="exporter"><Icone nom="telecharger" :size="16" />{{ t('Exporter CSV') }}</button>
                <button class="btn-ghost btn-sm" @click="imprimerJournal"><Icone nom="imprimer" :size="16" />{{ t('Imprimer le journal') }}</button>
            </div>
            <p v-if="liste && !liste.length" class="p-8 text-center text-sm text-slate-400">{{ t('Aucun mouvement') }}</p>
            <ul class="divide-y divide-slate-100">
                <li v-for="m in liste" :key="m.id" class="flex items-center gap-3 px-4 py-3 md:px-5" :class="m.annule && 'opacity-50'">
                    <span class="flex size-9 flex-none items-center justify-center rounded-full" :class="m.montant > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700'">
                        <Icone :nom="ICONE_TYPE[m.type] || 'argent'" :size="17" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-slate-900" :class="m.annule && 'line-through'">{{ titre(m) }}</p>
                        <p class="truncate text-xs text-slate-500">
                            {{ fmt.date(m.date) }} · {{ nom({ nom_fr: m.compte?.nom, nom_ar: m.compte?.nom_ar }) }}
                            <template v-if="m.mode"> · {{ t(MODES[m.mode]) }}</template>
                            <template v-if="m.reference"> · <span class="ltr">{{ m.reference }}</span></template>
                            <template v-if="m.user"> · {{ m.user.name }}</template>
                            · <span class="font-mono text-[11px]">{{ m.numero }}</span>
                        </p>
                    </div>
                    <span v-if="m.annule" class="badge bg-slate-100 text-slate-600">{{ t('Annulé') }}</span>
                    <span class="tabular whitespace-nowrap text-end text-sm font-semibold" :class="m.montant > 0 ? 'text-emerald-700' : 'text-slate-900'">
                        <span class="ltr">{{ m.montant > 0 ? '+' : '−' }}</span>{{ fmt.da(Math.abs(m.montant)) }}
                    </span>
                    <button v-if="!m.annule && MANUELS.includes(m.type)" class="btn-icon no-print size-8 flex-none" :title="t('Annuler')" @click="annuler(m)"><Icone nom="fermer" :size="16" /></button>
                    <span v-else class="hidden w-8 flex-none md:block"></span>
                </li>
            </ul>
            <div v-if="page && page.current_page < page.last_page" class="border-t border-slate-100 p-3 text-center">
                <button class="btn-ghost btn-sm" @click="charger(page.current_page + 1)">{{ t('Afficher plus') }}</button>
            </div>
        </section>

        <Fenetre :ouvert="!!fenetre" :titre="fenetre === 'virement' ? t('Virement entre comptes') : t('Nouvelle opération')" @fermer="fenetre = null">
            <OperationTresorerie v-if="fenetre && d" :key="fenetre" :type="fenetre" :comptes="d.comptes" :categories="d.categories" :fournisseurs="fournisseurs" @fait="fait" />
        </Fenetre>
    </div>
</template>

<script setup>
import { imprimer as imprimerPage } from '../impression';
import { computed, nextTick, onMounted, reactive, ref } from 'vue';
import { get, post } from '../api';
import { fmt, nom, t } from '../i18n';
import { telechargerCsv } from '../csv';
import Message from '../components/Message.vue';
import BarresH from '../components/BarresH.vue';
import Fenetre from '../components/Fenetre.vue';
import OperationTresorerie from '../components/OperationTresorerie.vue';

const ICONE = { caisse: 'encaissement', cheques: 'facture', banque: 'entreprise' };
const TEINTE = { caisse: 'bg-emerald-50 text-emerald-700', cheques: 'bg-amber-50 text-amber-700', banque: 'bg-sky-50 text-sky-700' };
const LIB_TYPE = { caisse: 'Caisse', cheques: 'Chèques à encaisser', banque: 'Banque' };
const ICONE_TYPE = { encaissement: 'clients', remboursement: 'retours', paiement_fournisseur: 'reception', depense: 'baisse', recette: 'hausse', apport: 'plus', retrait: 'sortie', virement: 'sync', ajustement: 'parametres' };
const MANUELS = ['paiement_fournisseur', 'depense', 'recette', 'apport', 'retrait', 'virement', 'ajustement'];
const LIB_MVT = { encaissement: 'Encaissement', remboursement: 'Remboursement client', paiement_fournisseur: 'Paiement fournisseur', depense: 'Dépense', recette: 'Recette', apport: 'Apport', retrait: 'Retrait', virement: 'Virement', ajustement: 'Ajustement' };
const RESUME = [
    { k: 'encaissement', l: 'Encaissements clients' }, { k: 'recette', l: 'Recettes diverses' }, { k: 'apport', l: 'Apports' },
    { k: 'paiement_fournisseur', l: 'Paiements fournisseurs' }, { k: 'depense', l: 'Dépenses' }, { k: 'remboursement', l: 'Remboursements clients' }, { k: 'retrait', l: 'Retraits' },
];
const FILTRES = [
    { k: '', l: 'Tous les mouvements' }, { k: 'entrees', l: 'Entrées' }, { k: 'sorties', l: 'Sorties' }, { k: 'encaissement', l: 'Encaissements clients' },
    { k: 'depense', l: 'Dépenses' }, { k: 'paiement_fournisseur', l: 'Paiements fournisseurs' }, { k: 'virement', l: 'Virements' },
];
const MODES = { especes: 'Espèces', cheque: 'Chèque', virement: 'Virement' };
const PERIODES = [{ k: 'mois', l: 'Ce mois' }, { k: 'mois-1', l: 'Mois dernier' }, { k: '30j', l: '30 jours' }, { k: 'annee', l: 'Cette année' }];

const d = ref(null);
const liste = ref(null);
const page = ref(null);
const fournisseurs = ref([]);
const erreur = ref('');
const fenetre = ref(null);
const periode = ref('mois');
const du = ref('');
const au = ref('');
const filtre = reactive({ compte_id: null, type: '', q: '', mode: '', user_id: null });
const totaux = ref(null);
const utilisateurs = ref([]);

const iso = (x) => new Date(x.getTime() - x.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
function choisirPeriode(k) {
    periode.value = k;
    const n = new Date();
    let a = new Date(n.getFullYear(), n.getMonth(), 1); let b = n;
    if (k === 'mois-1') { a = new Date(n.getFullYear(), n.getMonth() - 1, 1); b = new Date(n.getFullYear(), n.getMonth(), 0); }
    if (k === '30j') { a = new Date(); a.setDate(n.getDate() - 29); }
    if (k === 'annee') a = new Date(n.getFullYear(), 0, 1);
    du.value = iso(a); au.value = iso(b);
    actualiser();
}
function actualiser() { if (du.value && au.value) { resume(); charger(); } }

async function resume() {
    try { d.value = await get('tresorerie', { du: du.value, au: au.value }); } catch (e) { erreur.value = e.message; }
}
const params = () => ({ du: du.value, au: au.value, compte_id: filtre.compte_id || undefined, type: filtre.type || undefined, q: filtre.q || undefined, mode: filtre.mode || undefined, user_id: filtre.user_id || undefined });
async function charger(n = 1) {
    try {
        const r = await get('tresorerie/mouvements', { page: n, ...params() });
        liste.value = n === 1 ? r.data : [...liste.value, ...r.data];
        page.value = r;
        totaux.value = r.totaux;
    } catch (e) { erreur.value = e.message; }
}
// Tout le journal filtré (5000 lignes au plus), pour l'export et l'impression
const toutCharger = () => get('tresorerie/mouvements', { ...params(), tout: 1 });
async function exporter() {
    try {
        const r = await toutCharger();
        telechargerCsv('journal-tresorerie', [t('Date'), 'N°', t('Type'), t('Libellé'), t('Compte'), t('Mode'), t('Référence'), t('Utilisateur'), t('Entrée'), t('Sortie'), t('Annulé')],
            r.data.map((m) => [fmt.date(m.date), m.numero, t(LIB_MVT[m.type] || m.type), titre(m), m.compte?.nom, m.mode ? t(MODES[m.mode]) : '', m.reference, m.user?.name,
                m.montant > 0 ? Number(m.montant) : '', m.montant < 0 ? -Number(m.montant) : '', m.annule ? t('Oui') : '']));
    } catch (e) { erreur.value = e.message; }
}
async function imprimerJournal() {
    try {
        const r = await toutCharger();
        liste.value = r.data; page.value = null; totaux.value = r.totaux;
        await nextTick();
        imprimerPage();
    } catch (e) { erreur.value = e.message; }
}
let minuteur;
function chargerPlusTard() { clearTimeout(minuteur); minuteur = setTimeout(() => charger(), 300); }

const depensesParCategorie = computed(() => (d.value?.categories ?? [])
    .filter((c) => c.sens === 'sortie' && d.value.par_categorie[c.id])
    .map((c) => ({ cle: c.id, label: nom(c), valeur: Math.abs(d.value.par_categorie[c.id]) }))
    .sort((a, b) => b.valeur - a.valeur));

function titre(m) {
    if (m.type === 'encaissement' || m.type === 'remboursement') return `${t(LIB_MVT[m.type])} — ${m.client?.nom ?? ''}`;
    if (m.type === 'paiement_fournisseur') return `${t('Paiement')} — ${m.fournisseur?.raison_sociale ?? ''}`;
    if (m.categorie) return m.libelle ? `${nom(m.categorie)} — ${m.libelle}` : nom(m.categorie);
    return m.libelle || t(LIB_MVT[m.type] || m.type);
}

async function ouvrir(type) {
    fenetre.value = type;
    if (!fournisseurs.value.length) fournisseurs.value = await get('fournisseurs').catch(() => []);
}
function fait() { fenetre.value = null; resume(); charger(); }
async function annuler(m) {
    if (!confirm(`${t('Annuler ce mouvement ?')}\n${m.numero} — ${titre(m)}`)) return;
    try { await post(`tresorerie/mouvements/${m.id}/annuler`); resume(); charger(); } catch (e) { alert(e.message); }
}

onMounted(() => {
    choisirPeriode('mois');
    get('utilisateurs').then((u) => { utilisateurs.value = u.data ?? u; }).catch(() => {});
});
</script>
