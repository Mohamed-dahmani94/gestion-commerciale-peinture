<template>
    <div class="card flex flex-col gap-3">
        <div class="flex items-center gap-2.5">
            <span class="flex size-9 items-center justify-center rounded-xl" :class="teinte"><Icone :nom="icone" :size="18" /></span>
            <p class="min-w-0 flex-1 truncate text-[13px] font-medium text-slate-500">{{ label }}</p>
        </div>
        <p class="tabular truncate text-2xl font-semibold tracking-tight text-slate-900 md:text-[26px]">
            {{ valeur }}<span v-if="unite" class="ms-1 text-sm font-medium text-slate-400">{{ unite }}</span>
        </p>
        <div v-if="variation !== null || sous" class="flex flex-wrap items-center gap-2 text-xs">
            <span v-if="variation !== null" class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-semibold" :class="couleurVariation">
                <Icone :nom="variation > 0 ? 'hausse' : variation < 0 ? 'baisse' : 'stable'" :size="13" />
                <span class="ltr tabular">{{ variation > 0 ? '+' : '' }}{{ variation }}%</span>
            </span>
            <span v-if="sous" class="text-slate-500">{{ sous }}</span>
        </div>
    </div>
</template>
<script setup>
import { computed } from 'vue';
import Icone from './Icone.vue';
const props = defineProps({
    label: String, valeur: [String, Number], unite: String, icone: { type: String, default: 'stats' },
    actuel: { type: Number, default: null }, precedent: { type: Number, default: null },
    hausseBonne: { type: Boolean, default: true }, sous: String,
    teinte: { type: String, default: 'bg-brand-50 text-brand-600' },
});
// Variation en % par rapport à la période précédente (rien si la base est nulle)
const variation = computed(() => {
    if (props.actuel === null || props.precedent === null || !props.precedent) return null;
    return Math.round(((props.actuel - props.precedent) / Math.abs(props.precedent)) * 1000) / 10;
});
const couleurVariation = computed(() => {
    if (!variation.value) return 'bg-slate-100 text-slate-600';
    return (variation.value > 0) === props.hausseBonne ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700';
});
</script>
