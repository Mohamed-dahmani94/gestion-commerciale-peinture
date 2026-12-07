<template>
    <div class="space-y-2">
        <div v-show="actif" :id="id" class="overflow-hidden rounded-lg bg-black"></div>
        <div class="flex gap-2">
            <button type="button" class="btn-primary flex-1" @click="actif ? arreter() : demarrer()">
                <Icone nom="scan" :size="16" /> {{ actif ? t('Fermer') : t('Scanner') }}
            </button>
        </div>
        <form class="flex gap-2" @submit.prevent="emit('code', saisie.trim()); saisie = ''">
            <input v-model="saisie" class="input" :placeholder="t('Saisir le code')" />
            <button class="btn-secondary" :disabled="!saisie.trim()">{{ t('Ouvrir') }}</button>
        </form>
        <p v-if="erreur" class="text-xs text-red-700">{{ erreur }}</p>
    </div>
</template>

<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { t } from '../i18n';

const emit = defineEmits(['code']);
const id = 'scan-' + Math.random().toString(36).slice(2);
const actif = ref(false);
const saisie = ref('');
const erreur = ref('');
let scanner = null;

async function demarrer() {
    erreur.value = '';
    const { Html5Qrcode, Html5QrcodeSupportedFormats: F } = await import('html5-qrcode');
    scanner = new Html5Qrcode(id, { formatsToSupport: [F.QR_CODE, F.CODE_128, F.CODE_39, F.EAN_13], verbose: false });
    actif.value = true;
    try {
        await scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 240, height: 240 } }, (texte) => {
            arreter();
            if (navigator.vibrate) navigator.vibrate(80);
            emit('code', texte.trim());
        });
    } catch (e) {
        actif.value = false;
        erreur.value = 'Caméra indisponible (autorisez la caméra, et utilisez HTTPS). Vous pouvez saisir le code.';
    }
}

async function arreter() {
    actif.value = false;
    try { await scanner?.stop(); } catch (e) { /* déjà arrêté */ }
}

onBeforeUnmount(arreter);
</script>
