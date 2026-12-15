<template>
    <div class="space-y-6">
        <!-- Salutation -->
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex-1">
                <p class="text-sm text-slate-500">{{ aujourdhui }}</p>
                <h1 class="h1 mt-0.5">{{ t('Bonjour') }}, {{ prenom }}</h1>
            </div>
            <button v-if="!edition" class="btn-ghost btn-sm no-print" @click="edition = true"><Icone nom="modifier" :size="16" />{{ t('Personnaliser') }}</button>
            <router-link v-if="voitStats" to="/statistiques" class="btn-secondary btn-sm"><Icone nom="stats" :size="16" />{{ t('Statistiques') }}</router-link>
        </div>

        <!-- Note 22 : cartes au choix, déplaçables, en trois tailles ; disposition enregistrée par utilisateur -->
        <div v-if="edition" class="no-print flex flex-wrap items-center gap-2 rounded-2xl bg-brand-50 p-3 text-sm text-brand-900">
            <Icone nom="deplacer" :size="16" />
            <span class="flex-1">{{ t('Glissez les cartes pour les déplacer (ou flèches), choisissez leur taille, masquez celles qui ne servent pas.') }}</span>
            <button class="btn-ghost btn-sm" @click="parDefaut">{{ t('Disposition par défaut') }}</button>
            <button class="btn-primary btn-sm" :disabled="envoi" @click="terminer">{{ t('Terminer') }}</button>
        </div>
        <div v-if="edition && masquees.length" class="no-print flex flex-wrap items-center gap-2 text-sm">
            <span class="text-slate-500">{{ t('Cartes masquées') }} :</span>
            <button v-for="c in masquees" :key="c.id" class="chip" @click="c.visible = true"><Icone nom="plus" :size="14" />{{ t(CARTES[c.id].titre) }}</button>
        </div>

        <div class="grid grid-cols-6 gap-4">
            <div v-for="(c, i) in visibles" :key="c.id" class="relative col-span-6 min-w-0" :class="[TAILLES[c.taille], edition && 'rounded-2xl outline-2 outline-offset-4 outline-dashed outline-brand-300', glisse === i && 'opacity-40']"
                :draggable="edition" @dragstart="glisse = i" @dragend="glisse = null" @dragover.prevent @drop.prevent="deposer(i)">
                <!-- Barre d'outils de la carte en mode personnalisation -->
                <div v-if="edition" class="no-print mb-2 flex flex-wrap items-center gap-1 rounded-xl bg-white p-1.5 text-xs shadow-card ring-1 ring-slate-200">
                    <Icone nom="deplacer" :size="16" class="cursor-grab text-slate-400" />
                    <b class="flex-1 truncate">{{ t(CARTES[c.id].titre) }}</b>
                    <button class="btn-icon size-7" :title="t('Monter')" :disabled="i === 0" @click="bouger(i, -1)">↑</button>
                    <button class="btn-icon size-7" :title="t('Descendre')" :disabled="i === visibles.length - 1" @click="bouger(i, 1)">↓</button>
                    <button v-for="tl in ['petit', 'moyen', 'large']" :key="tl" class="rounded-md px-1.5 py-0.5 font-semibold" :class="c.taille === tl ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-600'" @click="c.taille = tl">{{ t(LIB_TAILLES[tl]) }}</button>
                    <button class="btn-icon size-7" :title="t('Masquer')" @click="c.visible = false"><Icone nom="fermer" :size="14" /></button>
                </div>
                <template v-if="c.id === 'actions'">
                <div class="grid grid-cols-2 gap-3" :class="c.taille === 'petit' ? '' : (c.taille === 'moyen' ? 'sm:grid-cols-3' : ['sm:grid-cols-3 lg:grid-cols-4', actions.length > 4 && 'xl:grid-cols-6'])">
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

                </template>
                <template v-else-if="c.id === 'kpis' && s">
                <div class="flex items-baseline gap-2">
                    <h2 class="h2 flex-1">{{ t('Ce mois-ci') }}</h2>
                    <router-link to="/statistiques" class="lien text-sm">{{ t('Tout voir') }} <span class="rtl:hidden">→</span><span class="ltr:hidden">←</span></router-link>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-3 md:gap-4" :class="c.taille === 'large' && 'xl:grid-cols-4'">
                    <StatTuile :label="t('Chiffre d\'affaires TTC')" :valeur="fmt.da0(s.kpis.ca_ttc)" icone="argent" :actuel="s.kpis.ca_ttc" :precedent="s.kpis_precedents.ca_ttc" :sous="t('vs période précédente')" />
                    <StatTuile :label="t('Encaissements')" :valeur="fmt.da0(s.kpis.encaissements)" icone="encaissement" teinte="bg-emerald-50 text-emerald-600" :actuel="s.kpis.encaissements" :precedent="s.kpis_precedents.encaissements" />
                    <StatTuile :label="t('Créances clients')" :valeur="fmt.da0(s.creances.total)" icone="clients" teinte="bg-amber-50 text-amber-600" :sous="`${s.creances.nb_clients} ${t('clients')}`" />
                    <StatTuile :label="t('Quantité vendue')" :valeur="fmt.n(s.kpis.kg_vendus, 0)" unite="kg" icone="poids" teinte="bg-sky-50 text-sky-600" :actuel="s.kpis.kg_vendus" :precedent="s.kpis_precedents.kg_vendus" />
                </div>
                </template>
                <template v-else-if="c.id === 'ventes30'">
                <section class="card">
                    <h2 class="h2">{{ t('Ventes des 30 derniers jours') }}</h2>
                    <p class="muted mb-4">{{ t('Montant TTC des BL, avec et sans facture') }}</p>
                    <GraphColonnes :points="points30" :series="SERIES" :format="fmt.da0" :hauteur="200" />
                </section>
                </template>
                <template v-else-if="c.id === 'alertes'">
                <section class="card">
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

                </template>
                <template v-else-if="c.id === 'commandes'">
                <section class="card">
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
                </template>
                <section v-else-if="c.id === 'planning'" class="card">
                    <div class="mb-3 flex items-center gap-2">
                        <h2 class="h2 flex-1">{{ t('Fabrications de la semaine') }}</h2>
                        <router-link to="/fabrications/planning" class="lien text-sm">{{ t('Tout voir') }}</router-link>
                    </div>
                    <p v-if="!planning.length" class="py-6 text-center text-sm text-slate-400">{{ t('Aucune fabrication programmée') }}</p>
                    <ul v-else class="-mx-2 divide-y divide-slate-100">
                        <li v-for="p in planning" :key="p.id" class="flex items-center gap-3 px-2 py-2 text-sm">
                            <span class="w-20 flex-none text-xs text-slate-500">{{ fmt.date(p.date_prevue) }}</span>
                            <span class="min-w-0 flex-1 truncate">{{ articleLibelle(p.article) }}</span>
                            <span class="tabular">{{ fmt.n(p.quantite_kg, 0) }} kg</span>
                            <Icone v-if="p.manques?.length" nom="alerte" :size="16" class="text-red-600" />
                        </li>
                    </ul>
                </section>
                <section v-else-if="c.id === 'caisse'" class="card">
                    <h2 class="h2 mb-3">{{ t('Ma caisse') }}</h2>
                    <p v-if="!caisse?.compte" class="text-sm text-slate-400">{{ t('Pas de caisse personnelle') }}</p>
                    <template v-else>
                        <p class="tabular text-2xl font-semibold">{{ fmt.da(caisse.solde) }}</p>
                        <p class="muted mt-1">{{ t('Encaissé aujourd\'hui') }} : {{ fmt.da(caisse.aujourdhui) }}</p>
                        <router-link to="/encaissement" class="btn-secondary btn-sm mt-3"><Icone nom="encaissement" :size="16" />{{ t('Encaissement') }}</router-link>
                    </template>
                </section>
                <section v-else-if="c.id === 'tresorerie'" class="card">
                    <div class="mb-3 flex items-center gap-2">
                        <h2 class="h2 flex-1">{{ t('Trésorerie') }}</h2>
                        <router-link to="/tresorerie" class="lien text-sm">{{ t('Tout voir') }}</router-link>
                    </div>
                    <template v-if="treso">
                        <p class="tabular text-2xl font-semibold">{{ fmt.da0(treso.total) }}</p>
                        <p class="muted mt-1">{{ t('Ce mois-ci') }} : <span class="text-emerald-700">+{{ fmt.da0(treso.entrees) }}</span> · <span class="text-red-700">−{{ fmt.da0(treso.sorties) }}</span></p>
                    </template>
                </section>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { aRole, auth, get, put, setSession } from '../api';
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

// ---- Note 22 : catalogue des cartes, par rôle, et disposition par défaut ----
const TAILLES = { petit: 'md:col-span-2', moyen: 'md:col-span-3', large: 'md:col-span-6' };
const LIB_TAILLES = { petit: 'Petite', moyen: 'Moyenne', large: 'Large' };
const CARTES = {
    actions: { titre: 'Actions rapides', roles: ['admin', 'commercial', 'ouvrier', 'livreur'], taille: 'large' },
    kpis: { titre: 'Chiffres du mois', roles: ['admin', 'commercial'], taille: 'large' },
    ventes30: { titre: 'Ventes des 30 derniers jours', roles: ['admin', 'commercial'], taille: 'moyen' },
    alertes: { titre: 'Alertes', roles: ['admin', 'ouvrier'], taille: 'moyen' },
    commandes: { titre: 'Commandes à traiter', roles: ['admin', 'ouvrier'], taille: 'moyen' },
    planning: { titre: 'Fabrications de la semaine', roles: ['admin', 'ouvrier'], taille: 'moyen' },
    tresorerie: { titre: 'Trésorerie', roles: ['admin'], taille: 'petit' },
    caisse: { titre: 'Ma caisse', roles: ['commercial', 'livreur'], taille: 'petit' },
};
// Cartes masquées au départ (l'utilisateur peut les ajouter en personnalisant)
const MASQUEES_DEFAUT = { admin: ['planning'], commercial: [], ouvrier: [], livreur: [] };

function catalogue() {
    const role = auth.user?.role;
    return Object.keys(CARTES).filter((id) => CARTES[id].roles.includes(role));
}
function dispositionDefaut() {
    const role = auth.user?.role;
    return catalogue().map((id) => ({ id, taille: CARTES[id].taille, visible: !(MASQUEES_DEFAUT[role] ?? []).includes(id) }));
}
/** Disposition enregistrée, complétée par les cartes nouvelles du catalogue (et purgée des cartes non autorisées). */
function dispositionUtilisateur() {
    const permis = catalogue();
    const enregistree = (auth.user?.tableau_bord ?? []).filter((c) => permis.includes(c.id) && TAILLES[c.taille]);
    if (!enregistree.length) return dispositionDefaut();
    const vus = new Set(enregistree.map((c) => c.id));
    return [...enregistree.map((c) => ({ ...c })), ...dispositionDefaut().filter((c) => !vus.has(c.id))];
}

const cartes = ref(dispositionUtilisateur());
const visibles = computed(() => cartes.value.filter((c) => c.visible));
const masquees = computed(() => cartes.value.filter((c) => !c.visible));
const edition = ref(false);
const envoi = ref(false);
const glisse = ref(null);

/** Déplace la carte visible n° i vers la position visible j (dans la liste complète). */
function deplacer(i, j) {
    if (i === j || i == null || j < 0 || j >= visibles.value.length) return;
    const a = visibles.value[i];
    const b = visibles.value[j];
    const liste = cartes.value.filter((c) => c !== a);
    const pos = liste.indexOf(b) + (j > i ? 1 : 0);
    liste.splice(pos, 0, a);
    cartes.value = liste;
}
const bouger = (i, d) => deplacer(i, i + d);
function deposer(j) { deplacer(glisse.value, j); glisse.value = null; }

function memoriser(tableau) {
    setSession(auth.token, { ...auth.user, tableau_bord: tableau });
}
async function enregistrer(valeur) {
    envoi.value = true;
    try {
        const r = await put('me/tableau-bord', { cartes: valeur });
        memoriser(r.tableau_bord);
    } catch {
        memoriser(valeur); // hors-ligne : gardé sur l'appareil, renvoyé à la prochaine personnalisation
    } finally {
        envoi.value = false;
    }
}
async function terminer() {
    await enregistrer(cartes.value.map(({ id, taille, visible }) => ({ id, taille, visible })));
    edition.value = false;
    charger();
}
async function parDefaut() {
    cartes.value = dispositionDefaut();
    await enregistrer(null);
    edition.value = false;
    charger();
}

// ---- Données, chargées seulement pour les cartes affichées ----
const planning = ref([]);
const caisse = ref(null);
const treso = ref(null);
const charges = new Set();

function chargerCarte(id) {
    const fin = new Date();
    switch (id) {
        case 'kpis':
            return get('statistiques', { du: iso(new Date(fin.getFullYear(), fin.getMonth(), 1)), au: iso(fin) }).then((r) => { s.value = r; });
        case 'ventes30': {
            const debut30 = new Date(); debut30.setDate(fin.getDate() - 29);
            return get('statistiques', { du: iso(debut30), au: iso(fin) }).then((r) => { s30.value = r; });
        }
        case 'alertes':
            return get('stock/alertes').then((r) => { alertes.value = r; }).catch(() => { alertes.value = { bloques: [], dlu: [], vrac: [], emballages: [] }; });
        case 'commandes':
            return Promise.all([get('commandes', { statut: 'en_attente_validation' }), get('commandes', { statut: 'validee' })])
                .then(([a, b]) => { aTraiter.value = [...a.data, ...b.data].slice(0, 6); });
        case 'planning': {
            const lundi = new Date(); lundi.setDate(lundi.getDate() - ((lundi.getDay() + 6) % 7));
            const dimanche = new Date(lundi); dimanche.setDate(lundi.getDate() + 6);
            return get('plans-fabrication', { du: iso(lundi), au: iso(dimanche) })
                .then((r) => { planning.value = (r.plans ?? r.data ?? r).filter((p) => ['prevue', 'en_cours'].includes(p.statut)).slice(0, 8); });
        }
        case 'caisse':
            return get('ma-caisse').then((r) => { caisse.value = r; });
        case 'tresorerie':
            return get('tresorerie').then((r) => { treso.value = r; });
    }
}
function charger() {
    return Promise.allSettled(visibles.value.filter((c) => !charges.has(c.id)).map((c) => { charges.add(c.id); return chargerCarte(c.id); }));
}

onMounted(charger);
</script>
