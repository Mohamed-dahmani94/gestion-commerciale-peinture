<template>
    <router-link to="/synchronisation" :title="titre"
        :class="compact
            ? 'flex h-8 items-center gap-1.5 rounded-full px-2.5 text-xs font-medium ring-1 ring-inset ' + couleur
            : 'flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium ring-1 ring-inset ' + couleur">
        <span class="relative flex size-2">
            <span v-if="etat.syncEnCours" class="absolute inline-flex size-full animate-ping rounded-full bg-current opacity-60"></span>
            <span class="relative inline-flex size-2 rounded-full bg-current"></span>
        </span>
        <span :class="compact ? 'max-w-[7rem] truncate' : 'flex-1'">{{ texte }}</span>
        <Icone v-if="!compact" :nom="etat.enLigne ? 'enligne' : 'horsligne'" :size="15" />
    </router-link>
</template>
<script setup>
import { computed } from 'vue';
import { t } from '../i18n';
import { etat } from '../offline';
import Icone from './Icone.vue';
defineProps({ compact: Boolean });
const couleur = computed(() => etat.erreurs ? 'bg-red-50 text-red-700 ring-red-200' : !etat.enLigne ? 'bg-amber-50 text-amber-800 ring-amber-200' : etat.enAttente ? 'bg-sky-50 text-sky-700 ring-sky-200' : 'bg-emerald-50 text-emerald-700 ring-emerald-200');
const texte = computed(() => {
    if (etat.erreurs) return `${etat.erreurs} ${t('erreur(s)')}`;
    if (etat.enAttente) return `${etat.enAttente} ${t('en attente')}`;
    return etat.enLigne ? t('En ligne') : t('Hors ligne');
});
const titre = computed(() => etat.derniereMaj ? `${t('Dernière mise à jour')} : ${new Date(etat.derniereMaj).toLocaleString()}` : '');
</script>
