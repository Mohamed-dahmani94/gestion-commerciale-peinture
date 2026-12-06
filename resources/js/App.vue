<template>
    <div v-if="$route.meta.public"><router-view /></div>
    <div v-else class="min-h-screen pb-20 md:pb-0 md:ps-56">
        <!-- Barre du haut -->
        <header class="no-print sticky top-0 z-20 flex items-center gap-2 bg-blue-900 px-3 py-2 text-white shadow">
            <router-link to="/" class="font-bold">🎨 {{ t('Accueil') }}</router-link>
            <span class="flex-1"></span>
            <router-link to="/synchronisation" class="badge" :class="etat.enLigne ? 'bg-emerald-500' : 'bg-amber-500'">
                {{ etat.enLigne ? t('En ligne') : t('Hors ligne') }}
                <template v-if="etat.enAttente"> · {{ etat.enAttente }} {{ t('en attente') }}</template>
                <template v-if="etat.erreurs"> · ⚠ {{ etat.erreurs }}</template>
            </router-link>
            <button class="rounded bg-blue-800 px-2 py-1 text-xs" @click="setLocale(i18n.locale === 'ar' ? 'fr' : 'ar')">
                {{ i18n.locale === 'ar' ? 'FR' : 'عربي' }}
            </button>
            <button class="rounded bg-blue-800 px-2 py-1 text-xs" @click="deconnexion">{{ t('Déconnexion') }}</button>
        </header>

        <!-- Menu latéral (PC) -->
        <nav class="no-print fixed inset-y-0 start-0 z-10 hidden w-56 overflow-y-auto bg-white pt-14 shadow md:block">
            <div class="px-3 py-2 text-xs text-slate-500">{{ auth.user?.name }} · {{ t(roleLibelle) }}</div>
            <router-link v-for="m in menu" :key="m.to" :to="m.to" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-slate-100" active-class="bg-blue-50 font-semibold text-blue-900">
                <span>{{ m.icone }}</span> {{ t(m.label) }}
            </router-link>
        </nav>

        <main class="mx-auto max-w-6xl p-3 md:p-6"><router-view /></main>

        <!-- Barre du bas (téléphone) -->
        <nav class="no-print fixed inset-x-0 bottom-0 z-20 flex justify-around border-t bg-white py-1 md:hidden">
            <router-link v-for="m in menuMobile" :key="m.to" :to="m.to" class="flex flex-col items-center px-2 py-1 text-[11px]" active-class="text-blue-900 font-semibold">
                <span class="text-xl">{{ m.icone }}</span>{{ t(m.label) }}
            </router-link>
        </nav>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { auth, post, setSession } from './api';
import { i18n, setLocale, t } from './i18n';
import { etat } from './offline';

const router = useRouter();

const MENU = [
    { to: '/', icone: '🏠', label: 'Accueil', roles: ['ouvrier', 'commercial', 'livreur'] },
    { to: '/scan', icone: '📷', label: 'Scanner', roles: ['ouvrier', 'commercial', 'livreur'] },
    { to: '/tournee', icone: '🚚', label: 'Mes livraisons', roles: ['livreur'] },
    { to: '/receptions', icone: '📥', label: 'Réceptions', roles: ['ouvrier'] },
    { to: '/conditionnements', icone: '🪣', label: 'Conditionnement', roles: ['ouvrier'] },
    { to: '/stock', icone: '📦', label: 'Stock', roles: ['ouvrier', 'commercial'] },
    { to: '/lots', icone: '🏷️', label: 'Lots', roles: ['ouvrier'] },
    { to: '/commandes', icone: '🧾', label: 'Commandes', roles: ['ouvrier', 'commercial'] },
    { to: '/bl', icone: '📄', label: 'Bons de livraison', roles: ['ouvrier', 'commercial', 'livreur'] },
    { to: '/retours', icone: '↩️', label: 'Retours', roles: ['ouvrier', 'commercial', 'livreur'] },
    { to: '/clients', icone: '👥', label: 'Clients', roles: ['commercial', 'livreur'] },
    { to: '/encaissement', icone: '💵', label: 'Encaissement', roles: ['commercial', 'livreur'] },
    { to: '/entreprise', icone: '🏢', label: 'Entreprise', roles: [] },
    { to: '/parametres', icone: '⚙️', label: 'Paramètres', roles: [] },
    { to: '/utilisateurs', icone: '🔑', label: 'Utilisateurs', roles: [] },
];

const menu = computed(() => MENU.filter((m) => auth.user?.role === 'admin' || m.roles.includes(auth.user?.role)));
const menuMobile = computed(() => {
    const prio = { livreur: ['/', '/tournee', '/scan', '/encaissement', '/retours'], commercial: ['/', '/clients', '/commandes', '/encaissement', '/scan'] }[auth.user?.role]
        ?? ['/', '/scan', '/conditionnements', '/stock', '/commandes'];
    return prio.map((p) => MENU.find((m) => m.to === p)).filter(Boolean);
});
const roleLibelle = computed(() => ({ admin: 'Administrateur', commercial: 'Commercial', ouvrier: 'Ouvrier', livreur: 'Livreur' })[auth.user?.role] ?? '');

async function deconnexion() {
    try { await post('logout'); } catch (e) { /* hors ligne : on sort quand même */ }
    setSession(null, null);
    router.push('/connexion');
}
</script>
