<template>
    <span class="flex size-9 flex-none items-center justify-center rounded-full text-[13px] font-semibold" :class="teinte">{{ initiales }}</span>
</template>
<script setup>
import { computed } from 'vue';
const props = defineProps({ nom: { type: String, default: '' } });
const TEINTES = ['bg-brand-100 text-brand-700', 'bg-emerald-100 text-emerald-700', 'bg-amber-100 text-amber-800', 'bg-sky-100 text-sky-700', 'bg-rose-100 text-rose-700'];
const initiales = computed(() => (props.nom || '?').split(/\s+/).filter((m) => /\p{L}/u.test(m[0] || '')).slice(0, 2).map((m) => m[0].toUpperCase()).join('') || '?');
const teinte = computed(() => TEINTES[[...(props.nom || '')].reduce((s, c) => s + c.charCodeAt(0), 0) % TEINTES.length]);
</script>
