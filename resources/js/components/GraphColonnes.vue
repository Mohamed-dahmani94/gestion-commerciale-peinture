<template>
    <div>
        <!-- Légende (toujours présente dès 2 séries) + bascule vers le tableau -->
        <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-600">
            <template v-if="series.length > 1">
                <span v-for="s in series" :key="s.cle" class="inline-flex items-center gap-1.5">
                    <span class="size-2.5 rounded-sm" :style="{ background: s.couleur }"></span>{{ s.nom }}
                </span>
            </template>
            <span class="flex-1"></span>
            <button type="button" class="font-medium text-slate-500 hover:text-slate-900" @click="tableau = !tableau">
                {{ tableau ? t('Voir le graphique') : t('Voir le tableau') }}
            </button>
        </div>

        <div v-if="tableau" class="max-h-72 overflow-y-auto">
            <table class="table tabular">
                <thead><tr><th>{{ t('Période') }}</th><th v-for="s in series" :key="s.cle" class="text-end">{{ s.nom }}</th><th v-if="series.length > 1" class="text-end">{{ t('Total') }}</th></tr></thead>
                <tbody>
                    <tr v-for="p in points" :key="p.cle">
                        <td>{{ p.label }}</td>
                        <td v-for="s in series" :key="s.cle" class="text-end">{{ format(p[s.cle]) }}</td>
                        <td v-if="series.length > 1" class="text-end font-semibold">{{ format(total(p)) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-else ref="boite" class="relative select-none" dir="ltr" :style="{ height: hauteur + 'px' }" @mouseleave="survol = null">
            <svg v-if="largeur" :width="largeur" :height="hauteur" class="block overflow-visible">
                <!-- grille horizontale, discrète -->
                <g v-for="tk in graduations" :key="tk">
                    <line :x1="gauche" :x2="largeur" :y1="y(tk)" :y2="y(tk)" stroke="#e8ebf0" stroke-width="1" />
                    <text :x="gauche - 8" :y="y(tk)" dy="0.32em" text-anchor="end" class="fill-slate-400 text-[11px] tabular">{{ compact(tk) }}</text>
                </g>
                <!-- colonnes empilées : écart de 2px couleur fond entre segments, bout arrondi de 4px -->
                <g v-for="(p, i) in points" :key="p.cle">
                    <rect :x="bandeX(i)" y="0" :width="bande" :height="hauteur - bas" fill="transparent" @mouseenter="survol = i" @touchstart.passive="survol = i" />
                    <path v-for="seg in segments(p)" :key="seg.cle" :d="seg.d" :fill="seg.couleur" :opacity="survol === null || survol === i ? 1 : 0.45" class="pointer-events-none transition-opacity" />
                </g>
                <!-- étiquettes de l'axe X (une sur n si serré) -->
                <text v-for="(p, i) in points" v-show="i % pasEtiquette === 0" :key="'x' + p.cle" :x="bandeX(i) + bande / 2" :y="hauteur - bas + 16" text-anchor="middle" class="fill-slate-400 text-[11px]">{{ p.court ?? p.label }}</text>
            </svg>

            <!-- info-bulle -->
            <div v-if="survol !== null && points[survol]" class="pointer-events-none absolute top-0 z-10 min-w-36 rounded-xl bg-slate-900 px-3 py-2 text-xs text-white shadow-pop"
                :style="infoStyle">
                <p class="mb-1 font-semibold">{{ points[survol].label }}</p>
                <p v-for="s in [...series].reverse()" :key="s.cle" class="flex items-center gap-2">
                    <span class="size-2 rounded-sm" :style="{ background: s.couleur }"></span>
                    <span class="flex-1 text-slate-300">{{ s.nom }}</span><span class="tabular font-medium">{{ format(points[survol][s.cle]) }}</span>
                </p>
                <p v-if="series.length > 1" class="mt-1 flex justify-between border-t border-white/15 pt-1"><span class="text-slate-300">{{ t('Total') }}</span><span class="tabular font-semibold">{{ format(total(points[survol])) }}</span></p>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch, nextTick } from 'vue';
import { t } from '../i18n';

const props = defineProps({
    points: { type: Array, required: true },          // [{ cle, label, court?, [serie.cle]: valeur }]
    series: { type: Array, required: true },          // [{ cle, nom, couleur }]
    format: { type: Function, default: (v) => new Intl.NumberFormat('fr-DZ').format(Math.round(v || 0)) },
    hauteur: { type: Number, default: 240 },
});

const boite = ref(null);
const largeur = ref(0);
const tableau = ref(false);
const survol = ref(null);
const gauche = 44, bas = 24, ECART = 2, RAYON = 4;

let obs;
function observer() {
    obs?.disconnect();
    if (!boite.value) return;
    obs = new ResizeObserver(([e]) => { largeur.value = e.contentRect.width; });
    obs.observe(boite.value);
}
onMounted(observer);
watch(tableau, () => nextTick(observer));
onBeforeUnmount(() => obs?.disconnect());

const total = (p) => props.series.reduce((s, x) => s + (Number(p[x.cle]) || 0), 0);
const max = computed(() => Math.max(1, ...props.points.map(total)));

// graduations « rondes » : 1, 2, 2.5, 5 × 10^n
const graduations = computed(() => {
    const brut = max.value / 4;
    const p = 10 ** Math.floor(Math.log10(brut));
    const pas = [1, 2, 2.5, 5, 10].map((m) => m * p).find((v) => v >= brut);
    const out = [];
    for (let v = 0; v <= max.value + pas * 0.001; v += pas) out.push(v);
    if (out[out.length - 1] < max.value) out.push(out[out.length - 1] + pas);
    return out;
});
const plafond = computed(() => graduations.value[graduations.value.length - 1]);
const y = (v) => 8 + (props.hauteur - bas - 8) * (1 - v / plafond.value);

const bande = computed(() => (largeur.value - gauche) / Math.max(1, props.points.length));
const epaisseur = computed(() => Math.max(2, Math.min(24, bande.value * 0.62)));
const bandeX = (i) => gauche + i * bande.value;
const pasEtiquette = computed(() => Math.max(1, Math.ceil(46 / Math.max(1, bande.value))));

function colonne(x, w, y0, y1, arrondi) {
    const h = y0 - y1;
    if (h <= 0) return '';
    if (!arrondi) return `M${x},${y0}V${y1}H${x + w}V${y0}Z`;
    const r = Math.min(RAYON, w / 2, h);
    return `M${x},${y0}V${y1 + r}Q${x},${y1} ${x + r},${y1}H${x + w - r}Q${x + w},${y1} ${x + w},${y1 + r}V${y0}Z`;
}

function segments(p) {
    const i = props.points.indexOf(p);
    const w = epaisseur.value;
    const x = bandeX(i) + (bande.value - w) / 2;
    const visibles = props.series.filter((s) => Number(p[s.cle]) > 0);
    let cumul = 0;
    return visibles.map((s, k) => {
        const bas0 = y(cumul) - (k > 0 ? ECART : 0);
        cumul += Number(p[s.cle]);
        const haut = y(cumul);
        return { cle: s.cle, couleur: s.couleur, d: colonne(x, w, bas0, Math.min(haut, bas0 - 1), k === visibles.length - 1) };
    });
}

const compact = (v) => new Intl.NumberFormat('fr', { notation: v >= 10000 ? 'compact' : 'standard', maximumFractionDigits: 1 }).format(v);

const infoStyle = computed(() => {
    const cx = bandeX(survol.value) + bande.value / 2;
    return cx > largeur.value * 0.6 ? { right: `${largeur.value - cx + 12}px` } : { left: `${cx + 12}px` };
});
</script>
