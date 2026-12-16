import { createRouter, createWebHistory } from 'vue-router';
import { auth } from './api';

const v = (n) => () => import(`./views/${n}.vue`);

// roles : qui voit l'écran (l'admin voit tout)
export const routes = [
    { path: '/connexion', name: 'connexion', component: v('Connexion'), meta: { public: true } },
    { path: '/', name: 'accueil', component: v('Accueil') },
    { path: '/statistiques', name: 'statistiques', component: v('Statistiques'), meta: { roles: ['commercial'] } },
    { path: '/scan', name: 'scan', component: v('Scan') },
    { path: '/lots/:id', name: 'lot', component: v('LotFiche'), props: true },
    { path: '/lots/:id/rappel', name: 'rappel', component: v('Rappel'), props: true, meta: { roles: ['ouvrier'] } },
    { path: '/lots/:id/etiquettes', name: 'etiquettes', component: v('Etiquettes'), props: true, meta: { roles: ['ouvrier'] } },
    { path: '/lots', name: 'lots', component: v('Lots'), meta: { roles: ['ouvrier'] } },

    { path: '/receptions', name: 'receptions', component: v('Receptions'), meta: { roles: ['ouvrier'] } },
    { path: '/receptions/nouvelle', name: 'reception-nouvelle', component: v('ReceptionNouvelle'), meta: { roles: ['ouvrier'] } },
    { path: '/receptions/:id', name: 'reception', component: v('ReceptionDetail'), props: true, meta: { roles: ['ouvrier'] } },
    { path: '/fabrications', name: 'fabrications', component: v('Fabrications'), meta: { roles: ['ouvrier'] } },
    { path: '/fabrications/planning', name: 'planning-fabrication', component: v('PlanningFabrication'), meta: { roles: ['ouvrier'] } },
    { path: '/fabrications/nouvelle', name: 'fabrication-nouvelle', component: v('FabricationNouvelle'), meta: { roles: ['ouvrier'] } },
    { path: '/conditionnements', name: 'conditionnements', component: v('Conditionnements'), meta: { roles: ['ouvrier'] } },
    { path: '/conditionnements/nouveau', name: 'conditionnement-nouveau', component: v('ConditionnementNouveau'), meta: { roles: ['ouvrier'] } },
    { path: '/stock', name: 'stock', component: v('Stock'), meta: { roles: ['ouvrier', 'commercial'] } },

    { path: '/commandes', name: 'commandes', component: v('Commandes'), meta: { roles: ['ouvrier', 'commercial'] } },
    { path: '/commandes/nouvelle', name: 'commande-nouvelle', component: v('CommandeNouvelle'), meta: { roles: ['commercial'] } },
    { path: '/commandes/:id', name: 'commande', component: v('CommandeDetail'), props: true, meta: { roles: ['ouvrier', 'commercial'] } },
    { path: '/commandes/:id/preparer', name: 'preparer', component: v('Preparation'), props: true, meta: { roles: ['ouvrier'] } },
    { path: '/bl', name: 'bls', component: v('BonsLivraison') },
    { path: '/bl/:id', name: 'bl', component: v('BlDetail'), props: true },
    { path: '/tournee', name: 'tournee', component: v('Tournee'), meta: { roles: ['livreur'] } },

    { path: '/retours', name: 'retours', component: v('Retours') },
    { path: '/retours/nouveau', name: 'retour-nouveau', component: v('RetourNouveau'), meta: { roles: ['commercial', 'livreur'] } },
    { path: '/retours/:id', name: 'retour', component: v('RetourDetail'), props: true },

    { path: '/clients', name: 'clients', component: v('Clients'), meta: { roles: ['commercial', 'livreur'] } },
    { path: '/clients/:id', name: 'client', component: v('ClientDetail'), props: true, meta: { roles: ['commercial', 'livreur'] } },
    { path: '/clients/:id/releve', name: 'releve-client', component: v('Releve'), props: (r) => ({ id: r.params.id, type: 'client' }), meta: { roles: ['commercial'] } },
    { path: '/reglements/:id', name: 'recu', component: v('RecuReglement'), props: true, meta: { roles: ['commercial', 'livreur'] } },
    { path: '/encaissement', name: 'encaissement', component: v('Encaissement'), meta: { roles: ['commercial', 'livreur'] } },

    { path: '/tresorerie', name: 'tresorerie', component: v('Tresorerie'), meta: { roles: [] } },
    { path: '/tresorerie/rapport', name: 'rapport-tresorerie', component: v('RapportTresorerie'), meta: { roles: [] } },
    { path: '/soldes', name: 'soldes', component: v('Soldes'), meta: { roles: [] } },
    { path: '/factures', name: 'factures', component: v('Factures'), meta: { roles: [] } },
    { path: '/factures/:id', name: 'facture', component: v('FactureDetail'), props: true, meta: { roles: [] } },
    { path: '/fournisseurs', name: 'fournisseurs', component: v('Fournisseurs'), meta: { roles: [] } },
    { path: '/fournisseurs/:id', name: 'fournisseur', component: v('FournisseurDetail'), props: true, meta: { roles: [] } },
    { path: '/fournisseurs/:id/releve', name: 'releve-fournisseur', component: v('Releve'), props: (r) => ({ id: r.params.id, type: 'fournisseur' }), meta: { roles: [] } },
    { path: '/entreprise', name: 'entreprise', component: v('Societe'), meta: { roles: [] } },
    { path: '/parametres', name: 'parametres', component: v('Parametres'), meta: { roles: [] } },
    { path: '/utilisateurs', name: 'utilisateurs', component: v('Utilisateurs'), meta: { roles: [] } },
    { path: '/synchronisation', name: 'sync', component: v('Synchronisation') },
    { path: '/:pathMatch(.*)*', redirect: '/' },
];

export const router = createRouter({ history: createWebHistory(), routes });

router.beforeEach((to) => {
    if (!to.meta.public && !auth.token) return { name: 'connexion' };
    const roles = to.meta.roles;
    if (roles && auth.user?.role !== 'admin' && !roles.includes(auth.user?.role)) return { name: 'accueil' };
});
