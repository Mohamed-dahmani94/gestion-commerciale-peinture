<template>
    <div class="space-y-4">
        <h1 class="h1">{{ t('Accueil') }} — {{ auth.user?.name }}</h1>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <router-link v-for="a in actions" :key="a.to" :to="a.to" class="card flex flex-col items-center gap-1 py-5 text-center hover:ring-blue-400">
                <span class="text-3xl">{{ a.icone }}</span>
                <span class="text-sm font-semibold">{{ t(a.label) }}</span>
            </router-link>
        </div>

        <div v-if="aRole('ouvrier')" class="card">
            <h2 class="h2 mb-2">{{ t('Alertes') }}</h2>
            <p v-if="!alertes" class="text-sm text-slate-500">{{ t('Chargement...') }}</p>
            <template v-else>
                <p v-if="!nbAlertes" class="text-sm text-emerald-700">✓ {{ t('Aucune alerte') }}</p>
                <ul class="space-y-1 text-sm">
                    <li v-for="l in alertes.bloques" :key="'b' + l.id">
                        ⛔ <router-link :to="`/lots/${l.id}`" class="font-semibold text-red-700 underline">{{ l.numero }}</router-link>
                        {{ articleLibelle(l.article) }} {{ l.format?.libelle }} — {{ t('Bloqué') }} : {{ l.motif_blocage }}
                    </li>
                    <li v-for="l in alertes.dlu" :key="'d' + l.id">
                        ⏰ <router-link :to="`/lots/${l.id}`" class="font-semibold underline">{{ l.numero }}</router-link>
                        {{ articleLibelle(l.article) }} {{ l.format?.libelle }} — {{ t('DLU') }} {{ fmt.date(l.dlu) }}
                    </li>
                    <li v-for="a in alertes.vrac" :key="'v' + a.id">📉 {{ a.produit }} — {{ a.couleur }} : {{ fmt.n(a.stock_kg) }} kg (< {{ fmt.n(a.seuil) }})</li>
                    <li v-for="c in alertes.emballages" :key="'e' + c.id">📦 {{ c.nom }} : {{ fmt.n(c.stock, 0) }} (< {{ fmt.n(c.seuil, 0) }})</li>
                </ul>
            </template>
        </div>

        <div v-if="aRole('ouvrier') && attente.length" class="card">
            <h2 class="h2 mb-2">{{ t('En attente de validation') }}</h2>
            <ul class="text-sm">
                <li v-for="c in attente" :key="c.id">
                    <router-link :to="`/commandes/${c.id}`" class="underline">{{ c.numero }}</router-link> — {{ c.client?.nom }} — {{ fmt.da(c.total_ttc) }}
                </li>
            </ul>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { aRole, auth, get } from '../api';

const alertes = ref(null);
const attente = ref([]);
const nbAlertes = computed(() => alertes.value ? ['bloques', 'dlu', 'vrac', 'emballages'].reduce((s, k) => s + alertes.value[k].length, 0) : 0);

const ACTIONS = {
    ouvrier: [
        { to: '/scan', icone: '📷', label: 'Scanner' },
        { to: '/receptions/nouvelle', icone: '📥', label: 'Nouvelle réception' },
        { to: '/conditionnements/nouveau', icone: '🪣', label: 'Nouveau conditionnement' },
        { to: '/commandes', icone: '🧾', label: 'Préparation' },
        { to: '/stock', icone: '📦', label: 'Stock' },
        { to: '/lots', icone: '🔎', label: 'Rappel de lot' },
        { to: '/retours', icone: '↩️', label: 'Retours' },
        { to: '/bl', icone: '📄', label: 'Bons de livraison' },
    ],
    commercial: [
        { to: '/commandes/nouvelle', icone: '🧾', label: 'Nouvelle commande' },
        { to: '/clients', icone: '👥', label: 'Clients' },
        { to: '/encaissement', icone: '💵', label: 'Encaissement' },
        { to: '/retours/nouveau', icone: '↩️', label: 'Nouveau retour' },
        { to: '/stock', icone: '📦', label: 'Stock' },
        { to: '/scan', icone: '📷', label: 'Scanner' },
    ],
    livreur: [
        { to: '/tournee', icone: '🚚', label: 'Mes livraisons' },
        { to: '/encaissement', icone: '💵', label: 'Encaissement' },
        { to: '/retours/nouveau', icone: '↩️', label: 'Nouveau retour' },
        { to: '/scan', icone: '📷', label: 'Scanner' },
    ],
};
ACTIONS.admin = [...ACTIONS.ouvrier, { to: '/commandes/nouvelle', icone: '🧾', label: 'Nouvelle commande' }, { to: '/encaissement', icone: '💵', label: 'Encaissement' }, { to: '/entreprise', icone: '🏢', label: 'Entreprise' }, { to: '/parametres', icone: '⚙️', label: 'Paramètres' }, { to: '/utilisateurs', icone: '🔑', label: 'Utilisateurs' }];
const actions = computed(() => ACTIONS[auth.user?.role] ?? []);

onMounted(async () => {
    if (!aRole('ouvrier')) return;
    try {
        alertes.value = await get('stock/alertes');
        attente.value = (await get('commandes', { statut: 'en_attente_validation' })).data;
    } catch (e) { alertes.value = { bloques: [], dlu: [], vrac: [], emballages: [] }; }
});
</script>
