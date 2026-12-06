<template>
    <div>
        <canvas ref="canvas" class="h-40 w-full touch-none rounded-lg bg-white ring-1 ring-slate-300"
            @pointerdown="debut" @pointermove="trace" @pointerup="fin" @pointerleave="fin"></canvas>
        <button type="button" class="btn-secondary btn-sm mt-1" @click="effacer">{{ t('Effacer') }}</button>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { t } from '../i18n';

const emit = defineEmits(['update:modelValue']);
const canvas = ref(null);
let ctx;
let dessine = false;
let vide = true;

onMounted(() => {
    const c = canvas.value;
    c.width = c.offsetWidth * 2;
    c.height = c.offsetHeight * 2;
    ctx = c.getContext('2d');
    ctx.scale(2, 2);
    ctx.lineWidth = 2;
    ctx.lineCap = 'round';
    ctx.strokeStyle = '#0f172a';
});

function pos(e) {
    const r = canvas.value.getBoundingClientRect();
    return [e.clientX - r.left, e.clientY - r.top];
}
function debut(e) { dessine = true; ctx.beginPath(); ctx.moveTo(...pos(e)); }
function trace(e) { if (!dessine) return; ctx.lineTo(...pos(e)); ctx.stroke(); vide = false; }
function fin() {
    if (!dessine) return;
    dessine = false;
    emit('update:modelValue', vide ? null : canvas.value.toDataURL('image/png'));
}
function effacer() {
    ctx.clearRect(0, 0, canvas.value.width, canvas.value.height);
    vide = true;
    emit('update:modelValue', null);
}
</script>
