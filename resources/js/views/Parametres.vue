<template>
    <div class="space-y-3">
        <h1 class="h1">{{ t('Paramètres') }}</h1>
        <div class="scroll-fin -mx-3 flex gap-2 overflow-x-auto px-3 pb-1 md:mx-0 md:flex-wrap md:px-0">
            <button v-for="o in onglets" :key="o.k" class="chip flex-none" :class="onglet === o.k && 'chip-actif'" @click="onglet = o.k">{{ t(o.l) }}</button>
        </div>

        <TarifsGrille v-if="onglet === 'tarifs'" />
        <EditeurTable v-else :key="onglet" v-bind="config[onglet]" @change="chargerRef(true)" />
    </div>
</template>

<script setup>
import { onMounted, ref as vref } from 'vue';
import { chargerRef, ref } from '../ref';
import { get } from '../api';
import EditeurTable from '../components/EditeurTable.vue';
import TarifsGrille from '../components/TarifsGrille.vue';

const onglet = vref('clients');
const onglets = [
    { k: 'clients', l: 'Clients' }, { k: 'tarifs', l: 'Tarifs' }, { k: 'articles', l: 'Articles' }, { k: 'produits', l: 'Produits' },
    { k: 'couleurs', l: 'Couleurs' }, { k: 'formats', l: 'Formats' }, { k: 'composants', l: 'Emballages' },
    { k: 'fournisseurs', l: 'Fournisseurs' }, { k: 'depots', l: 'Dépôts' }, { k: 'emplacements', l: 'Emplacements' },
];
const commerciaux = vref([]);
const actif = { k: 'actif', l: 'Actif', type: 'bool' };
const opt = (liste, l) => () => liste().map((x) => ({ v: x.id, l: l(x) }));

const config = {
    clients: {
        url: 'clients', urlListe: 'clients',
        colonnes: [{ k: 'code', l: 'Code' }, { k: 'nom', l: 'Nom' }, { k: 'telephone', l: 'Téléphone' }, { k: 'wilaya', l: 'Wilaya' },
            { k: 'plafond_credit', l: 'Plafond' }, { k: 'commercial', l: 'Commercial', f: (r) => r.commercial?.name }],
        champs: [{ k: 'code', l: 'Code' }, { k: 'nom', l: 'Nom', req: true }, { k: 'telephone', l: 'Téléphone' }, { k: 'adresse', l: 'Adresse' },
            { k: 'wilaya', l: 'Wilaya' }, { k: 'nif', l: 'NIF' }, { k: 'nis', l: 'NIS' }, { k: 'rc', l: 'RC' }, { k: 'ai', l: 'AI' },
            { k: 'plafond_credit', l: 'Plafond', type: 'number', step: '0.01' },
            { k: 'commercial_id', l: 'Commercial', options: () => commerciaux.value.map((u) => ({ v: u.id, l: u.name })) }, actif],
    },
    produits: {
        url: 'ref/produits',
        colonnes: [{ k: 'code', l: 'Code' }, { k: 'nom_fr', l: 'Nom' }, { k: 'nom_ar', l: 'عربي' }, { k: 'densite', l: 'Densité (kg/L)' }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'code', l: 'Code', req: true }, { k: 'nom_fr', l: 'Nom', req: true }, { k: 'nom_ar', l: 'الاسم بالعربية' }, { k: 'densite', l: 'Densité (kg/L)', type: 'number', step: '0.0001' }, actif],
    },
    couleurs: {
        url: 'ref/couleurs',
        colonnes: [{ k: 'code', l: 'Code' }, { k: 'nom_fr', l: 'Nom' }, { k: 'nom_ar', l: 'عربي' }, { k: 'hex', l: 'Couleur' }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'code', l: 'Code', req: true }, { k: 'nom_fr', l: 'Nom', req: true }, { k: 'nom_ar', l: 'الاسم بالعربية' }, { k: 'hex', l: 'Couleur', type: 'color' }, actif],
        defauts: { actif: true, hex: '#ffffff' },
    },
    articles: {
        url: 'ref/articles',
        colonnes: [{ k: 'reference', l: 'Référence' }, { k: 'produit', l: 'Produit', f: (r) => r.produit?.nom_fr }, { k: 'couleur', l: 'Couleur', f: (r) => r.couleur?.nom_fr },
            { k: 'seuil_alerte_kg', l: 'Seuil d\'alerte' }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'produit_id', l: 'Produit', req: true, options: opt(() => ref.produits, (x) => x.nom_fr) },
            { k: 'couleur_id', l: 'Couleur', req: true, options: opt(() => ref.couleurs, (x) => `${x.code} — ${x.nom_fr}`) },
            { k: 'reference', l: 'Référence', req: true }, { k: 'seuil_alerte_kg', l: 'Seuil d\'alerte', type: 'number' }, actif],
    },
    formats: {
        url: 'ref/formats',
        colonnes: [{ k: 'code', l: 'Code' }, { k: 'libelle', l: 'Libellé' }, { k: 'poids_kg', l: 'Poids (kg)', f: (r) => r.poids_kg ?? 'Libre' },
            { k: 'composants', l: 'Emballages', f: (r) => (r.composants || []).map((c) => c.nom).join(', ') }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'code', l: 'Code', req: true }, { k: 'libelle', l: 'Libellé', req: true }, { k: 'poids_kg', l: 'Poids (kg)', type: 'number', step: '0.001' }, { k: 'ordre', l: 'Ordre', type: 'number' }, actif],
    },
    composants: {
        url: 'ref/composants',
        colonnes: [{ k: 'code', l: 'Code' }, { k: 'nom', l: 'Nom' }, { k: 'seuil_alerte', l: 'Seuil d\'alerte' }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'code', l: 'Code', req: true }, { k: 'nom', l: 'Nom', req: true }, { k: 'seuil_alerte', l: 'Seuil d\'alerte', type: 'number' }, actif],
    },
    fournisseurs: {
        url: 'ref/fournisseurs',
        colonnes: [{ k: 'code', l: 'Code' }, { k: 'raison_sociale', l: 'Nom' }, { k: 'telephone', l: 'Téléphone' }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'code', l: 'Code', req: true }, { k: 'raison_sociale', l: 'Nom', req: true }, { k: 'telephone', l: 'Téléphone' }, { k: 'adresse', l: 'Adresse' }, { k: 'nif', l: 'NIF' }, { k: 'rc', l: 'RC' }, actif],
    },
    depots: {
        url: 'ref/depots',
        colonnes: [{ k: 'code', l: 'Code' }, { k: 'nom', l: 'Nom' }, { k: 'adresse', l: 'Adresse' }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'code', l: 'Code', req: true }, { k: 'nom', l: 'Nom', req: true }, { k: 'adresse', l: 'Adresse' }, actif],
    },
    emplacements: {
        url: 'ref/emplacements',
        colonnes: [{ k: 'depot', l: 'Dépôt', f: (r) => r.depot?.code }, { k: 'code', l: 'Code' }, { k: 'libelle', l: 'Libellé' }, { k: 'type', l: 'Type' }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'depot_id', l: 'Dépôt', req: true, options: opt(() => ref.depots, (x) => x.code) }, { k: 'code', l: 'Code', req: true }, { k: 'libelle', l: 'Libellé' },
            { k: 'type', l: 'Type', req: true, options: [{ v: 'stockage', l: 'Stockage' }, { v: 'quarantaine', l: 'Quarantaine' }, { v: 'rebut', l: 'Rebut' }] }, actif],
        defauts: { actif: true, type: 'stockage' },
    },
};

onMounted(async () => { await chargerRef(); commerciaux.value = await get('utilisateurs/role/commercial'); });
</script>
