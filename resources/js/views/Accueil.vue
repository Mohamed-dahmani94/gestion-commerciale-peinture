<template>
    <div class="space-y-6">
        <!-- Salutation -->
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex-1">
                <p class="text-sm text-slate-500">{{ aujourdhui }}</p>
                <h1 class="h1 mt-0.5">{{ t('Bonjour') }}, {{ prenom }}</h1>
            </div>
            <router-link v-if="voitStats" to="/statistiques" class="btn-secondary btn-sm"><Icone nom="stats" :size="16" />{{ t('Statistiques') }}</router-link>
        </div>

        <!-- Actions rapides -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4" :class="actions.length > 4 && 'xl:grid-cols-6'">
            <router-link v-for="(a, i) in actions" :key="a.to" :to="a.to"
                class="card card-hover group flex items-center gap-3 p-3.5 md:flex-col md:items-start md:gap-4 md:p-4"
                :class="i === 0 && 'bg-gradient-to-br from-brand-600 to-brand-700 text-white ring-brand-700'">
                <span class="flex size-9 flex-none items-center justify-center rounded-xl md:size-11"
                    :class="i === 0 ? 'bg-white/15 text-white' : 'bg-brand-50 text-brand-600'">
                    <Icone :nom="a.icone" :size="21" />
                </span>
                <span class="min-w-0 hyphens-auto text-[13px] font-semibold leading-tight md:text-sm" :class="i === 0 ? 'text-white' : 'text-slate-800'">{{ t(a.label) }}</span>
            </router-link>
        </div>

        <!-- Chiffres du mois (admin / commercial) -->
        <template v-if="voitStats && s">
            <div class="flex items-baseline gap-2">
                <h2 class="h2 flex-1">{{ t('Ce mois-ci') }}</h2>
                <router-link to="/statistiques" class="lien text-sm">{{ t('Tout voir') }} <span class="rtl:hidden">→</span><span class="ltr:hidden">←</span></router-link>
            </div>
            <div class="grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4">
                <StatTuile :label="t('Chiffre d\'affaires TTC')" :valeur="fmt.da0(s.kpis.ca_ttc)" icone="argent" :actuel="s.kpis.ca_ttc" :precedent="s.kpis_precedents.ca_ttc" :sous="t('vs période précédente')" />
                <StatTuile :label="t('Encaissements')" :valeur="fmt.da0(s.kpis.encaissements)" icone="encaissement" teinte="bg-emerald-50 text-emerald-600" :actuel="s.kpis.encaissements" :precedent="s.kpis_precedents.encaissements" />
                <StatTuile :label="t('Créances clients')" :valeur="fmt.da0(s.creances.total)" icone="clients" teinte="bg-amber-50 text-amber-600" :sous="`${s.creances.nb_clients} ${t('clients')}`" />
                <StatTuile :label="t('Quantité vendue')" :valeur="fmt.n(s.kpis.kg_vendus, 0)" unite="kg" icone="poids" teinte="bg-sky-50 text-sky-600" :actuel="s.kpis.kg_vendus" :precedent="s.kpis_precedents.kg_vendus" />
            </div>
            <section class="card">
                <h2 class="h2">{{ t('Ventes des 30 derniers jours') }}</h2>
                <p class="muted mb-4">{{ t('Montant TTC des BL, avec et sans facture') }}</p>
                <GraphColonnes :points="points30" :series="SERIES" :format="fmt.da0" :hauteur="200" />
            </section>
        </template>

        <div class="grid gap-4 lg:grid-cols-2">
            <!-- Alertes de production -->
            <section v-if="aRole('ouvrier')" class="card">
                <div class="mb-3 flex items-center gap-2">
                    <h2 class="h2 flex-1">{{ t('Alertes') }}</h2>
                    <span v-if="nbAlertes" class="badge bg-red-50 text-red-700">{{ nbAlertes }}</span>
                </div>
                <div v-if="!alertes" class="space-y-2"><div v-for="i in 3" :key="i" class="h-12 animate-pulse rounded-xl bg-slate-100"></div></div>
                <div v-else-if="!nbAlertes" class="flex items-center gap-3 rounded-xl bg-emerald-50 p-4 text-sm font-medium text-emerald-800">
                    <Icone nom="ok" />{{ t('Aucune alerte') }}
                </div>
                <ul v-else class="-mx-2 divide-y divide-slate-100">
                    <li v-for="a in listeAlertes" :key="a.cle">
                        <component :is="a.to ? 'router-link' : 'div'" :to="a.to" class="flex items-center gap-3 rounded-xl px-2 py-2.5" :class="a.to && 'hover:bg-slate-50'">
                            <span class="flex size-9 flex-none items-center justify-center rounded-lg" :class="a.teinte"><Icone :nom="a.icone" :size="18" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-slate-900">{{ a.titre }}</span>
                                <span class="block truncate text-xs text-slate-500">{{ a.detail }}</span>
                            </span>
                            <span class="badge flex-none" :class="a.teinte">{{ a.type }}</span>
                        </component>
                    </li>
                </ul>
            </section>

            <!-- Commandes à traiter -->
            <section v-if="aRole('ouvrier')" class="card">
                <div class="mb-3 flex items-center gap-2">
                    <h2 class="h2 flex-1">{{ t('Commandes à traiter') }}</h2>
                    <router-link to="/commandes" class="lien text-sm">{{ t('Tout voir') }}</router-link>
                </div>
                <p v-if="!aTraiter.length" class="py-6 text-center text-sm text-slate-400">{{ t('Rien à préparer pour le moment') }}</p>
                <ul v-else class="-mx-2 divide-y divide-slate-100">
                    <li v-for="c in aTraiter" :key="c.id">
                        <router-link :to="`/commandes/${c.id}`" class="flex items-center gap-3 rounded-xl px-2 py-2.5 hover:bg-slate-50">
                            <Avatar :nom="c.client?.nom" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-slate-900">{{ c.client?.nom }}</span>
                                <span class="block text-xs text-slate-500"><span class="font-mono">{{ c.numero }}</span> · {{ fmt.date(c.date) }}</span>
                            </span>
                            <span class="text-end">
                                <span class="tabular block text-sm font-semibold text-slate-900">{{ fmt.da0(c.total_ttc) }}</span>
                                <StatutBadge :statut="c.statut" />
                            </span>
                        </router-link>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { aRole, auth, get } from '../api';
import { articleLibelle, fmt, i18n, t } from '../i18n';
import StatTuile from '../components/StatTuile.vue';
import GraphColonnes from '../components/GraphColonnes.vue';
import StatutBadge from '../components/StatutBadge.vue';
import Avatar from '../components/Avatar.vue';

const SERIES = [
    { cle: 'facture', nom: t('Avec facture'), couleur: '#257de0' },
    { cle: 'non_facture', nom: t('Sans facture'), couleur: '#f47230' },
];

const ACTIONS = {
    ouvrier: [
        { to: '/scan', icone: 'scan', label: 'Scanner un lot' },
        { to: '/receptions/nouvelle', icone: 'reception', label: 'Nouvelle réception' },
        { to: '/fabrications/nouvelle', icone: 'fabrication', label: 'Nouvelle fabrication' },
        { to: '/conditionnements/nouveau', icone: 'conditionnement', label: 'Nouveau conditionnement' },
        { to: '/commandes', icone: 'commandes', label: 'Préparer les commandes' },
        { to: '/stock', icone: 'stock', label: 'Stock' },
        { to: '/lots', icone: 'recherche', label: 'Rappel de lot' },
    ],
    commercial: [
        { to: '/commandes/nouvelle', icone: 'plus', label: 'Nouvelle commande' },
        { to: '/clients', icone: 'clients', label: 'Clients' },
        { to: '/encaissement', icone: 'encaissement', label: 'Encaissement' },
        { to: '/retours/nouveau', icone: 'retours', label: 'Nouveau retour' },
    ],
    livreur: [
        { to: '/tournee', icone: 'tournee', label: 'Mes livraisons' },
        { to: '/encaissement', icone: 'encaissement', label: 'Encaissement' },
        { to: '/retours/nouveau', icone: 'retours', label: 'Nouveau retour' },
        { to: '/scan', icone: 'scan', label: 'Scanner un lot' },
    ],
    admin: [
        { to: '/commandes/nouvelle', icone: 'plus', label: 'Nouvelle commande' },
        { to: '/receptions/nouvelle', icone: 'reception', label: 'Nouvelle réception' },
        { to: '/conditionnements/nouveau', icone: 'conditionnement', label: 'Nouveau conditionnement' },
        { to: '/commandes', icone: 'commandes', label: 'Préparer les commandes' },
        { to: '/encaissement', icone: 'encaissement', label: 'Encaissement' },
        { to: '/scan', icone: 'scan', label: 'Scanner un lot' },
    ],
};

const actions = computed(() => ACTIONS[auth.user?.role] ?? []);
const voitStats = computed(() => ['admin', 'commercial'].includes(auth.user?.role));
const prenom = computed(() => (auth.user?.name || '').split(/[\s(]/)[0]);
const aujourdhui = computed(() => new Date().toLocaleDateString(i18n.locale === 'ar' ? 'ar-DZ' : 'fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }));

const s = ref(null);
const s30 = ref(null);
const alertes = ref(null);
const aTraiter = ref([]);

const points30 = computed(() => (s30.value?.serie_ventes ?? []).map((x) => {
    const d = new Date(x.cle);
    return { ...x, label: d.toLocaleDateString(i18n.locale === 'ar' ? 'ar-DZ' : 'fr-FR', { weekday: 'short', day: 'numeric', month: 'short' }), court: d.toLocaleDateString('fr-FR', { day: 'numeric', month: 'numeric' }) };
}));

// Note 1 : trois niveaux de DLU (périmé, moins de 30 jours, moins de 90 jours)
const NIVEAUX_DLU = {
    perime: { label: 'Périmé', teinte: 'bg-red-50 text-red-700' },
    urgent: { label: 'DLU < 30 j', teinte: 'bg-orange-50 text-orange-700' },
    attention: { label: 'DLU < 90 j', teinte: 'bg-amber-50 text-amber-800' },
};
function dluReste(l) {
    if (l.jours_restants === undefined) return '';
    if (l.jours_restants < 0) return t('périmé depuis') + ' ' + -l.jours_restants + ' ' + t('j');
    return l.jours_restants === 0 ? t('expire aujourd\'hui') : t('reste') + ' ' + l.jours_restants + ' ' + t('j');
}
const nbAlertes = computed(() => (alertes.value ? ['bloques', 'dlu', 'vrac', 'emballages'].reduce((n, k) => n + alertes.value[k].length, 0) : 0));
const listeAlertes = computed(() => {
    const a = alertes.value;
    if (!a) return [];
    return [
        ...a.bloques.map((l) => ({ cle: 'b' + l.id, to: `/lots/${l.id}`, icone: 'bloque', teinte: 'bg-red-50 text-red-700', type: t('Bloqué'), titre: `${l.numero} · ${articleLibelle(l.article)} ${l.format?.libelle ?? ''}`, detail: l.motif_blocage })),
        ...a.dlu.map((l) => ({ cle: 'd' + l.id, to: `/lots/${l.id}`, icone: 'horloge', teinte: NIVEAUX_DLU[l.niveau]?.teinte ?? NIVEAUX_DLU.attention.teinte, type: t(NIVEAUX_DLU[l.niveau]?.label ?? 'DLU'), titre: `${l.numero} · ${articleLibelle(l.article)} ${l.format?.libelle ?? ''}`, detail: `${t('DLU')} ${fmt.date(l.dlu)} · ${dluReste(l)} · ${fmt.n(l.quantite_stock, 0)} ${l.type === 'interne' ? t('unités') : 'kg'}` })),
        ...a.vrac.map((v) => ({ cle: 'v' + v.id, icone: 'rupture', teinte: 'bg-orange-50 text-orange-700', type: t('Vrac'), titre: `${v.produit} — ${v.couleur}`, detail: `${fmt.n(v.stock_kg)} kg · ${t('seuil')} ${fmt.n(v.seuil)} kg` })),
        ...a.emballages.map((c) => ({ cle: 'e' + c.id, icone: 'colis', teinte: 'bg-sky-50 text-sky-700', type: t('Emballages'), titre: c.nom, detail: `${fmt.n(c.stock, 0)} · ${t('seuil')} ${fmt.n(c.seuil, 0)}` })),
    ];
});

const iso = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);

onMounted(async () => {
    const taches = [];
    if (voitStats.value) {
        const fin = new Date();
        const debutMois = new Date(fin.getFullYear(), fin.getMonth(), 1);
        const debut30 = new Date(); debut30.setDate(fin.getDate() - 29);
        taches.push(get('statistiques', { du: iso(debutMois), au: iso(fin) }).then((r) => { s.value = r; }));
        taches.push(get('statistiques', { du: iso(debut30), au: iso(fin) }).then((r) => { s30.value = r; }));
    }
    if (aRole('ouvrier')) {
        taches.push(get('stock/alertes').then((r) => { alertes.value = r; }).catch(() => { alertes.value = { bloques: [], dlu: [], vrac: [], emballages: [] }; }));
        taches.push(Promise.all([
            get('commandes', { statut: 'en_attente_validation' }),
            get('commandes', { statut: 'validee' }),
        ]).then(([a, b]) => { aTraiter.value = [...a.data, ...b.data].slice(0, 6); }));
    }
    await Promise.allSettled(taches);
});
</script>
