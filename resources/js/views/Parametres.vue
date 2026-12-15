<template>
    <div class="space-y-3">
        <h1 class="h1">{{ t('Paramètres') }}</h1>
        <div class="scroll-fin -mx-3 flex gap-2 overflow-x-auto px-3 pb-1 md:mx-0 md:flex-wrap md:px-0">
            <button v-for="o in onglets" :key="o.k" class="chip flex-none" :class="onglet === o.k && 'chip-actif'" @click="onglet = o.k">{{ t(o.l) }}</button>
        </div>

        <TarifsGrille v-if="onglet === 'tarifs'" />
        <Classification v-else-if="onglet === 'classification'" />
        <EditeurTable v-else :key="onglet" v-bind="config[onglet]" @change="chargerRef(true)" />
    </div>
</template>

<script setup>
import { onMounted, ref as vref } from 'vue';
import { chargerRef, emplacementLibelle, ref } from '../ref';
import { get } from '../api';
import { articleLibelle, t } from '../i18n';
import EditeurTable from '../components/EditeurTable.vue';
import TarifsGrille from '../components/TarifsGrille.vue';
import Classification from '../components/Classification.vue';

const onglet = vref('clients');
const onglets = [
    { k: 'clients', l: 'Clients' }, { k: 'classification', l: 'Classification' }, { k: 'tarifs', l: 'Tarifs' }, { k: 'articles', l: 'Articles' }, { k: 'produits', l: 'Produits' },
    { k: 'couleurs', l: 'Couleurs' }, { k: 'formats', l: 'Formats' }, { k: 'colisages', l: 'Colisages' }, { k: 'produitFormats', l: 'Formats par produit' },
    { k: 'composants', l: 'Emballages' }, { k: 'emplacementsDefaut', l: 'Emplacements fixes' },
    { k: 'fournisseurs', l: 'Fournisseurs' }, { k: 'depots', l: 'Dépôts' }, { k: 'emplacements', l: 'Emplacements' },
    { k: 'comptes', l: 'Comptes de trésorerie' }, { k: 'categories', l: 'Catégories de dépenses' },
];
const utilisateurs = vref([]);
const commerciaux = vref([]);
const actif = { k: 'actif', l: 'Actif', type: 'bool' };
const NATURES = { fini: 'Produit fini', matiere: 'Matière première', negoce: 'Négoce (revendu tel quel)' };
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
        colonnes: [{ k: 'reference', l: 'Référence' }, { k: 'nature', l: 'Nature', f: (r) => t(NATURES[r.nature]) }, { k: 'produit', l: 'Produit', f: (r) => r.produit?.nom_fr }, { k: 'couleur', l: 'Couleur', f: (r) => r.couleur?.nom_fr ?? '—' },
            { k: 'seuil_alerte_kg', l: 'Seuil d\'alerte' }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'nature', l: 'Nature', req: true, options: () => Object.entries(NATURES).map(([v, l]) => ({ v, l: t(l) })) },
            { k: 'produit_id', l: 'Produit', req: true, options: opt(() => ref.produits, (x) => x.nom_fr) },
            { k: 'couleur_id', l: 'Couleur (facultatif)', options: opt(() => ref.couleurs, (x) => `${x.code} — ${x.nom_fr}`) },
            { k: 'reference', l: 'Référence', req: true }, { k: 'seuil_alerte_kg', l: 'Seuil d\'alerte', type: 'number' }, actif],
        defauts: { actif: true, nature: 'fini' },
    },
    formats: {
        url: 'ref/formats',
        colonnes: [{ k: 'code', l: 'Code' }, { k: 'libelle', l: 'Libellé' }, { k: 'poids_kg', l: 'Poids (kg)', f: (r) => r.poids_kg ?? 'Libre' },
            { k: 'composants', l: 'Emballages', f: (r) => (r.composants || []).map((c) => c.nom).join(', ') }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'code', l: 'Code', req: true }, { k: 'libelle', l: 'Libellé', req: true }, { k: 'poids_kg', l: 'Poids (kg)', type: 'number', step: '0.001' }, { k: 'ordre', l: 'Ordre', type: 'number' }, actif],
    },
    // Note 8 : colis d'un format (carton de 12 bidons de 1 kg…)
    colisages: {
        url: 'ref/colisages',
        colonnes: [{ k: 'format', l: 'Format', f: (r) => r.format?.libelle }, { k: 'libelle', l: 'Colis' }, { k: 'libelle_ar', l: 'عربي' },
            { k: 'unites', l: 'Unités par colis' }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'format_id', l: 'Format', req: true, options: opt(() => ref.formats, (x) => x.libelle) }, { k: 'libelle', l: 'Colis (ex. Carton)', req: true },
            { k: 'libelle_ar', l: 'الاسم بالعربية' }, { k: 'unites', l: 'Unités par colis', type: 'number', req: true }, actif],
        defauts: { actif: true, libelle: 'Carton' },
    },
    // Note 9 : formats prévus pour chaque produit (un produit sans ligne accepte tous les formats)
    produitFormats: {
        url: 'ref/produit-formats',
        colonnes: [{ k: 'produit', l: 'Produit', f: (r) => r.produit?.nom_fr }, { k: 'format', l: 'Format', f: (r) => r.format?.libelle },
            { k: 'colisage', l: 'Colisage', f: (r) => (r.colisage ? `${r.colisage.libelle} × ${r.colisage.unites}` : t('Celui du format')) }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'produit_id', l: 'Produit', req: true, options: opt(() => ref.produits, (x) => x.nom_fr) },
            { k: 'format_id', l: 'Format', req: true, options: opt(() => ref.formats, (x) => x.libelle) },
            { k: 'colisage_id', l: 'Colisage (facultatif)', options: opt(() => ref.colisages, (x) => `${ref.formats.find((f) => f.id === x.format_id)?.libelle ?? ''} : ${x.libelle} × ${x.unites}`) }, actif],
    },
    // Note 2 : emplacement fixe d'un article par dépôt (format vide : tous les formats)
    emplacementsDefaut: {
        url: 'ref/emplacements-defaut',
        colonnes: [{ k: 'article', l: 'Article', f: (r) => articleLibelle(r.article) }, { k: 'format', l: 'Format', f: (r) => r.format?.libelle ?? t('Tous') },
            { k: 'depot', l: 'Dépôt', f: (r) => r.depot?.code }, { k: 'emplacement', l: 'Emplacement', f: (r) => r.emplacement?.code }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'article_id', l: 'Article', req: true, options: opt(() => ref.articles, (x) => `${articleLibelle(x)} (${x.reference})`) },
            { k: 'format_id', l: 'Format (vide : tous)', options: opt(() => ref.formats, (x) => x.libelle) },
            { k: 'emplacement_id', l: 'Emplacement', req: true, options: opt(() => ref.emplacements.filter((e) => e.type === 'stockage'), (x) => emplacementLibelle(x)) }, actif],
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
    comptes: {
        url: 'ref/comptes-tresorerie',
        colonnes: [{ k: 'code', l: 'Code' }, { k: 'nom', l: 'Nom' }, { k: 'type', l: 'Type', f: (r) => t({ caisse: 'Caisse', cheques: 'Chèques à encaisser', banque: 'Banque' }[r.type]) },
            { k: 'usage', l: 'Par défaut pour', f: (r) => t({ especes: 'Espèces', cheque: 'Chèque', virement: 'Virement' }[r.usage] || '') }, { k: 'user', l: 'Caisse de', f: (r) => r.user?.name }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'code', l: 'Code', req: true }, { k: 'nom', l: 'Nom', req: true }, { k: 'nom_ar', l: 'الاسم بالعربية' },
            { k: 'type', l: 'Type', req: true, options: [{ v: 'caisse', l: 'Caisse' }, { v: 'cheques', l: 'Chèques à encaisser' }, { v: 'banque', l: 'Banque' }] },
            { k: 'usage', l: 'Par défaut pour', options: [{ v: 'especes', l: 'Espèces' }, { v: 'cheque', l: 'Chèque' }, { v: 'virement', l: 'Virement' }] },
            { k: 'user_id', l: 'Caisse de (commercial / livreur)', options: () => utilisateurs.value.map((u) => ({ v: u.id, l: u.name })) },
            { k: 'banque', l: 'Banque' }, { k: 'rib', l: 'RIB' }, { k: 'solde_initial', l: 'Solde de départ', type: 'number', step: '0.01' }, actif],
        defauts: { actif: true, type: 'caisse', solde_initial: 0 },
    },
    categories: {
        url: 'ref/categories-tresorerie',
        colonnes: [{ k: 'nom', l: 'Nom' }, { k: 'nom_ar', l: 'الاسم بالعربية' }, { k: 'sens', l: 'Sens', f: (r) => t(r.sens === 'sortie' ? 'Dépense' : 'Recette') }, { k: 'actif', l: 'Actif' }],
        champs: [{ k: 'nom', l: 'Nom', req: true }, { k: 'nom_ar', l: 'الاسم بالعربية' }, { k: 'sens', l: 'Sens', req: true, options: [{ v: 'sortie', l: 'Dépense' }, { v: 'entree', l: 'Recette' }] }, actif],
        defauts: { actif: true, sens: 'sortie' },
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

onMounted(async () => { await chargerRef(); commerciaux.value = await get('utilisateurs/role/commercial'); utilisateurs.value = (await get('utilisateurs')).filter((u) => u.actif !== false); });
</script>
