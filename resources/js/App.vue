<template>
    <div v-if="$route.meta.public"><router-view /></div>
    <div v-else class="app-shell min-h-dvh pb-24 md:pb-0 md:ps-64">
        <!-- ===== Menu latéral (PC / tablette) ===== -->
        <aside class="no-print fixed inset-y-0 start-0 z-30 hidden w-64 flex-col border-e border-slate-200/80 bg-white md:flex">
            <router-link to="/" class="flex h-16 items-center gap-3 px-5">
                <Marque />
            </router-link>

            <nav class="scroll-fin flex-1 space-y-5 overflow-y-auto px-3 pb-4 pt-2">
                <div v-for="g in groupes" :key="g.titre">
                    <p v-if="g.titre" class="mb-1 px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ t(g.titre) }}</p>
                    <router-link v-for="m in g.items" :key="m.to" :to="m.to" :class="lienClasse(m)">
                        <Icone :nom="m.icone" :size="18" />
                        <span class="flex-1 truncate">{{ t(m.label) }}</span>
                    </router-link>
                </div>
            </nav>

            <div class="space-y-2 border-t border-slate-100 p-3">
                <EtatSync />
                <div class="flex items-center gap-3 rounded-xl px-2 py-1.5">
                    <Avatar :nom="auth.user?.name" />
                    <div class="min-w-0 flex-1 leading-tight">
                        <p class="truncate text-sm font-semibold text-slate-900">{{ auth.user?.name }}</p>
                        <p class="truncate text-xs text-slate-500">{{ t(roleLibelle) }}</p>
                    </div>
                    <button class="btn-icon size-9" :title="i18n.locale === 'ar' ? 'Français' : 'العربية'" @click="basculerLangue">
                        <span class="text-xs font-bold">{{ i18n.locale === 'ar' ? 'FR' : 'ع' }}</span>
                    </button>
                    <button class="btn-icon size-9" :title="t('Déconnexion')" @click="deconnexion"><Icone nom="sortie" :size="18" /></button>
                </div>
            </div>
        </aside>

        <!-- ===== Barre du haut (téléphone) ===== -->
        <header class="no-print sticky top-0 z-20 flex h-14 items-center gap-2 border-b border-slate-200/70 bg-white/85 px-3 backdrop-blur-md md:hidden">
            <button v-if="!estRacine" class="btn-icon -ms-1" :aria-label="t('Retour')" @click="$router.back()">
                <Icone nom="precedent" class="rtl:rotate-180" />
            </button>
            <router-link to="/" class="flex min-w-0 flex-1 items-center gap-2.5"><Marque compact /></router-link>
            <EtatSync compact />
        </header>

        <main class="mx-auto max-w-7xl px-3 py-4 md:px-8 md:py-8">
            <!-- Si un écran plante, on l'explique au lieu de laisser une page blanche -->
            <div v-if="erreurPage" class="card mx-auto max-w-lg space-y-3 text-center">
                <p class="font-semibold text-slate-900">{{ t('Cette page n\'a pas pu s\'afficher.') }}</p>
                <p class="text-sm text-slate-500">{{ t('Rechargez l\'application ; si le problème continue, envoyez une capture de ce message.') }}</p>
                <p class="break-words rounded-lg bg-slate-50 p-2 font-mono text-xs text-slate-500">{{ erreurPage }}</p>
                <div class="flex justify-center gap-2">
                    <button class="btn-primary" @click="recharger">{{ t('Recharger') }}</button>
                    <button class="btn-secondary" @click="erreurPage = ''; router.back()">{{ t('Retour') }}</button>
                </div>
            </div>
            <router-view v-else v-slot="{ Component, route }">
                <transition name="page" mode="out-in"><component :is="Component" :key="route.path" /></transition>
            </router-view>
        </main>

        <!-- ===== Barre du bas (téléphone) ===== -->
        <nav class="no-print fixed inset-x-0 bottom-0 z-30 border-t border-slate-200/80 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-md md:hidden">
            <div class="mx-auto grid h-16 max-w-md grid-cols-5 items-end">
                <template v-for="(m, i) in barreBas" :key="m.to || 'plus'">
                    <router-link v-if="m.scan" :to="m.to" class="relative -top-4 mx-auto flex size-14 items-center justify-center rounded-2xl bg-brand-600 text-white shadow-lg shadow-brand-600/30 ring-4 ring-white active:scale-95" :aria-label="t(m.label)">
                        <Icone nom="scan" :size="26" />
                    </router-link>
                    <button v-else-if="m.plus" class="flex h-full flex-col items-center justify-center gap-1 text-[11px] font-medium" :class="feuille ? 'text-brand-700' : 'text-slate-500'" @click="feuille = true">
                        <Icone nom="menu" :size="22" />{{ t('Plus') }}
                    </button>
                    <router-link v-else :to="m.to" class="flex h-full flex-col items-center justify-center gap-1 text-[11px] font-medium" :class="estActif(m) ? 'text-brand-700' : 'text-slate-500'">
                        <Icone :nom="m.icone" :size="22" />
                        <span class="max-w-full truncate px-1">{{ t(m.court || m.label) }}</span>
                    </router-link>
                </template>
            </div>
        </nav>

        <!-- ===== Feuille « Plus » (téléphone) ===== -->
        <transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-200" leave-active-class="transition duration-150">
            <div v-if="feuille" class="fixed inset-0 z-40 bg-slate-900/40 md:hidden" @click="feuille = false"></div>
        </transition>
        <transition enter-from-class="translate-y-full" leave-to-class="translate-y-full" enter-active-class="transition duration-300 ease-out" leave-active-class="transition duration-200 ease-in">
            <div v-if="feuille" class="fixed inset-x-0 bottom-0 z-50 max-h-[85dvh] overflow-y-auto rounded-t-3xl bg-white px-4 pb-[calc(env(safe-area-inset-bottom)+1rem)] pt-2 shadow-pop md:hidden">
                <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200"></div>
                <div class="mb-4 flex items-center gap-3">
                    <Avatar :nom="auth.user?.name" />
                    <div class="min-w-0 flex-1 leading-tight">
                        <p class="truncate font-semibold text-slate-900">{{ auth.user?.name }}</p>
                        <p class="text-xs text-slate-500">{{ t(roleLibelle) }}</p>
                    </div>
                    <button class="btn-secondary btn-sm" @click="basculerLangue"><Icone nom="langue" :size="16" />{{ i18n.locale === 'ar' ? 'Français' : 'العربية' }}</button>
                </div>
                <div v-for="g in groupes" :key="g.titre" class="mb-4">
                    <p v-if="g.titre" class="mb-2 px-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ t(g.titre) }}</p>
                    <div class="grid grid-cols-3 gap-2">
                        <router-link v-for="m in g.items" :key="m.to" :to="m.to" class="flex flex-col items-center gap-2 rounded-2xl bg-slate-50 px-1 py-3.5 text-center text-xs font-medium text-slate-700 active:bg-slate-100" @click="feuille = false">
                            <span class="flex size-10 items-center justify-center rounded-xl bg-white text-brand-600 shadow-card ring-1 ring-slate-200/70"><Icone :nom="m.icone" /></span>
                            <span class="leading-tight">{{ t(m.label) }}</span>
                        </router-link>
                    </div>
                </div>
                <button class="btn-secondary w-full text-red-600" @click="deconnexion"><Icone nom="sortie" :size="18" />{{ t('Déconnexion') }}</button>
            </div>
        </transition>
        <SecoursImpression />
    </div>
</template>

<script setup>
import { computed, onErrorCaptured, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { auth, post, setSession } from './api';
import { i18n, setLocale, t } from './i18n';
import Icone from './components/Icone.vue';
import Avatar from './components/Avatar.vue';
import Marque from './components/Marque.vue';
import EtatSync from './components/EtatSync.vue';
import SecoursImpression from './components/SecoursImpression.vue';

const router = useRouter();
const route = useRoute();
const feuille = ref(false);
const erreurPage = ref('');
watch(() => route.fullPath, () => { feuille.value = false; erreurPage.value = ''; });
onErrorCaptured((e) => {
    erreurPage.value = e?.message || String(e);
    console.error(e);
    return false;
});
// Recharge en récupérant la dernière version publiée (service worker compris).
async function recharger() {
    try { await (await navigator.serviceWorker?.getRegistration())?.update(); } catch { /* sans importance */ }
    location.reload();
}

// roles : qui voit l'entrée (l'admin voit tout ; [] = admin seulement)
const MENU = [
    { groupe: '', to: '/', icone: 'accueil', label: 'Tableau de bord', court: 'Accueil', roles: ['ouvrier', 'commercial', 'livreur'], exact: true },
    { groupe: '', to: '/statistiques', icone: 'stats', label: 'Statistiques', roles: ['commercial'] },
    { groupe: '', to: '/scan', icone: 'scan', label: 'Scanner', roles: ['ouvrier', 'commercial', 'livreur'] },
    { groupe: 'Production', to: '/receptions', icone: 'reception', label: 'Réceptions', roles: ['ouvrier'] },
    { groupe: 'Production', to: '/fabrications', icone: 'fabrication', label: 'Fabrication', roles: ['ouvrier'] },
    { groupe: 'Production', to: '/conditionnements', icone: 'conditionnement', label: 'Conditionnement', roles: ['ouvrier'] },
    { groupe: 'Production', to: '/stock', icone: 'stock', label: 'Stock', roles: ['ouvrier', 'commercial'] },
    { groupe: 'Production', to: '/lots', icone: 'lots', label: 'Lots', roles: ['ouvrier'] },
    { groupe: 'Ventes', to: '/commandes', icone: 'commandes', label: 'Commandes', roles: ['ouvrier', 'commercial'] },
    { groupe: 'Ventes', to: '/bl', icone: 'bl', label: 'Bons de livraison', court: 'BL', roles: ['ouvrier', 'commercial', 'livreur'] },
    { groupe: 'Ventes', to: '/tournee', icone: 'tournee', label: 'Mes livraisons', court: 'Tournée', roles: ['livreur'] },
    { groupe: 'Ventes', to: '/retours', icone: 'retours', label: 'Retours', roles: ['ouvrier', 'commercial', 'livreur'] },
    { groupe: 'Ventes', to: '/clients', icone: 'clients', label: 'Clients', roles: ['commercial', 'livreur'] },
    { groupe: 'Ventes', to: '/encaissement', icone: 'encaissement', label: 'Encaissement', court: 'Encaisser', roles: ['commercial', 'livreur'] },
    { groupe: 'Finances', to: '/tresorerie', icone: 'argent', label: 'Trésorerie', roles: [] },
    { groupe: 'Finances', to: '/soldes', icone: 'facture', label: 'Soldes', roles: [] },
    { groupe: 'Finances', to: '/factures', icone: 'bl', label: 'Factures', roles: [] },
    { groupe: 'Finances', to: '/fournisseurs', icone: 'usine', label: 'Fournisseurs', roles: [] },
    { groupe: 'Administration', to: '/entreprise', icone: 'entreprise', label: 'Entreprise', roles: [] },
    { groupe: 'Administration', to: '/parametres', icone: 'parametres', label: 'Paramètres', roles: [] },
    { groupe: 'Administration', to: '/utilisateurs', icone: 'utilisateurs', label: 'Utilisateurs', roles: [] },
    { groupe: 'Administration', to: '/synchronisation', icone: 'sync', label: 'Synchronisation', roles: ['ouvrier', 'commercial', 'livreur'] },
];

const role = computed(() => auth.user?.role);
const menu = computed(() => MENU.filter((m) => role.value === 'admin' || m.roles.includes(role.value)));
const groupes = computed(() => {
    const g = [];
    for (const m of menu.value) {
        let bloc = g.find((x) => x.titre === m.groupe);
        if (!bloc) g.push(bloc = { titre: m.groupe, items: [] });
        bloc.items.push(m);
    }
    return g;
});

const barreBas = computed(() => {
    const deux = {
        livreur: ['/', '/tournee', null, '/encaissement'],
        commercial: ['/', '/clients', null, '/commandes'],
    }[role.value] ?? ['/', '/stock', null, '/commandes'];
    return [
        ...deux.map((to) => to === null ? { scan: true, to: '/scan', label: 'Scanner' } : MENU.find((m) => m.to === to)),
        { plus: true },
    ];
});

const estActif = (m) => (m.exact ? route.path === m.to : route.path === m.to || route.path.startsWith(m.to + '/'));
const lienClasse = (m) => [
    'group flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition',
    estActif(m) ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900',
];
const estRacine = computed(() => route.path === '/' || menu.value.some((m) => m.to === route.path));
const roleLibelle = computed(() => ({ admin: 'Administrateur', commercial: 'Commercial', ouvrier: 'Ouvrier', livreur: 'Livreur' })[role.value] ?? '');

function basculerLangue() { setLocale(i18n.locale === 'ar' ? 'fr' : 'ar'); }

async function deconnexion() {
    try { await post('logout'); } catch (e) { /* hors ligne : on sort quand même */ }
    setSession(null, null);
    router.push('/connexion');
}
</script>
