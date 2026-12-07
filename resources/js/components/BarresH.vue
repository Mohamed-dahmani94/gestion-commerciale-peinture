<template>
    <!-- Barres horizontales, une seule série : le titre de la carte la nomme, pas de légende -->
    <p v-if="!lignes.length" class="py-6 text-center text-sm text-slate-400">{{ t('Aucune donnée sur la période') }}</p>
    <ul v-else class="space-y-3">
        <li v-for="(l, i) in lignes" :key="l.cle ?? i" class="group" :title="`${l.label} : ${format(l.valeur)}`">
            <div class="mb-1 flex items-baseline gap-2 text-sm">
                <span v-if="l.pastille" class="size-2.5 flex-none translate-y-px rounded-full ring-1 ring-slate-300" :style="{ background: l.pastille }"></span>
                <component :is="l.to ? 'router-link' : 'span'" :to="l.to" class="min-w-0 flex-1 truncate text-slate-700" :class="l.to && 'hover:text-brand-700 hover:underline'">{{ l.label }}</component>
                <span v-if="l.detail" class="hidden text-xs text-slate-400 sm:inline">{{ l.detail }}</span>
                <span class="tabular font-semibold text-slate-900">{{ format(l.valeur) }}</span>
            </div>
            <div class="h-2 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full transition-[width] duration-500 group-hover:opacity-80" :style="{ width: pct(l.valeur) + '%', background: l.couleur || couleur }"></div>
            </div>
        </li>
    </ul>
</template>
<script setup>
import { computed } from 'vue';
import { t } from '../i18n';
const props = defineProps({
    lignes: { type: Array, required: true }, // [{ label, valeur, detail?, to?, pastille?, couleur? }]
    couleur: { type: String, default: '#257de0' },
    format: { type: Function, default: (v) => new Intl.NumberFormat('fr-DZ').format(Math.round(v || 0)) },
});
const max = computed(() => Math.max(1, ...props.lignes.map((l) => l.valeur)));
const pct = (v) => Math.max(1.5, (v / max.value) * 100);
</script>
