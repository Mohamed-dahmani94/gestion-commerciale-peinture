<template>
    <span class="badge" :class="c[statut] || 'bg-slate-100 text-slate-700'">{{ t(l[statut] || statut) }}</span>
</template>
<script setup>
import { t } from '../i18n';
defineProps({ statut: String });
const c = {
    disponible: 'bg-emerald-100 text-emerald-800', bloque: 'bg-red-100 text-red-800',
    validee: 'bg-brand-100 text-brand-800', en_attente_validation: 'bg-amber-100 text-amber-900', preparee: 'bg-emerald-100 text-emerald-800', livree: 'bg-emerald-100 text-emerald-800', soldee: 'bg-slate-200 text-slate-700', annulee: 'bg-slate-200 text-slate-600',
    prepare: 'bg-brand-100 text-brand-800', livre: 'bg-emerald-100 text-emerald-800', annule: 'bg-slate-200 text-slate-600',
    declare: 'bg-amber-100 text-amber-900', recu: 'bg-brand-100 text-brand-800', traite: 'bg-emerald-100 text-emerald-800',
    avoir: 'bg-brand-100 text-brand-800', especes: 'bg-emerald-100 text-emerald-800', mixte: 'bg-emerald-100 text-emerald-800',
    en_attente: 'bg-amber-100 text-amber-900', remis_en_stock: 'bg-emerald-100 text-emerald-800', rebut: 'bg-red-100 text-red-800',
};
const l = {
    disponible: 'Disponible', bloque: 'Bloqué', validee: 'Validée', en_attente_validation: 'En attente de validation', preparee: 'Préparée', livree: 'Livrée', soldee: 'Soldée', annulee: 'Annulée',
    prepare: 'Préparé', livre: 'Livré', annule: 'Annulé', declare: 'Déclaré', recu: 'Reçu', traite: 'Traité',
    en_attente: 'en attente', remis_en_stock: 'Remettre en stock', rebut: 'Rebut',
};
</script>
