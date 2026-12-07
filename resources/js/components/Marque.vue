<template>
    <img v-if="societe.logo" :src="societe.logo" alt="" class="max-h-9 max-w-[7rem] flex-none object-contain" />
    <span v-else class="flex size-9 flex-none items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-sm shadow-brand-600/30">
        <Icone nom="conditionnement" :size="19" />
    </span>
    <span class="min-w-0 leading-tight">
        <span class="block truncate text-[15px] font-semibold text-slate-900">{{ nomAffiche }}</span>
        <span v-if="!compact" class="block truncate text-xs text-slate-500">{{ t('Gestion commerciale') }}</span>
    </span>
</template>
<script setup>
import { computed } from 'vue';
import { i18n, t } from '../i18n';
import { societe } from '../societe';
import Icone from './Icone.vue';
defineProps({ compact: Boolean });
const nomAffiche = computed(() => (i18n.locale === 'ar' && societe.nom_ar) || societe.nom || 'Gestion Peinture');
</script>
