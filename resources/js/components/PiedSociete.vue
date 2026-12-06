<template>
    <div v-if="societe.pied_de_page || societe.rib" class="mt-6 border-t pt-2 text-center text-xs text-slate-600">
        <div v-if="societe.rib">{{ societe.banque }} — RIB <bdi>{{ societe.rib }}</bdi></div>
        <div v-if="societe.pied_de_page" class="whitespace-pre-line">{{ societe.pied_de_page }}</div>
    </div>
</template>

<script setup>
import { societe } from '../societe';
</script>
