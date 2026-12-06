<template>
    <div v-if="texte" class="no-print my-3 rounded-lg px-4 py-3 text-sm font-medium" :class="classes[type]">
        {{ texte }}
    </div>
</template>
<script setup>
defineProps({ texte: String, type: { type: String, default: 'erreur' } });
const classes = { erreur: 'bg-red-50 text-red-800 ring-1 ring-red-200', ok: 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200', info: 'bg-amber-50 text-amber-900 ring-1 ring-amber-200' };
</script>
