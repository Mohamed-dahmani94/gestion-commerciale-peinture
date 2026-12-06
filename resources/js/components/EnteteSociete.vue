<template>
    <!-- En-tête commun à tous les documents imprimés : logo + informations de l'entreprise -->
    <div class="flex items-start gap-3 text-sm">
        <img v-if="societe.logo" :src="societe.logo" alt="" class="max-h-20 max-w-32 object-contain" />
        <div>
            <div class="text-lg font-bold leading-tight">{{ v('nom') }}</div>
            <div v-if="v('activite')">{{ v('activite') }}</div>
            <div v-if="v('adresse')">{{ v('adresse') }}</div>
            <div v-if="societe.telephone || societe.email"><bdi>{{ societe.telephone }}</bdi><span v-if="societe.telephone && societe.email"> · </span>{{ societe.email }}</div>
            <div class="text-xs">
                <span v-if="societe.rc">RC {{ societe.rc }} · </span><span v-if="societe.nif">NIF {{ societe.nif }} · </span>
                <span v-if="societe.nis">NIS {{ societe.nis }} · </span><span v-if="societe.ai">AI {{ societe.ai }}</span>
            </div>
        </div>
    </div>
</template>

<script setup>
import { societe } from '../societe';

const props = defineProps({ langue: { type: String, default: 'fr' } });
// En arabe : champ _ar s'il est rempli, sinon le texte français
const v = (k) => (props.langue === 'ar' && societe[`${k}_ar`]) ? societe[`${k}_ar`] : societe[k];
</script>
