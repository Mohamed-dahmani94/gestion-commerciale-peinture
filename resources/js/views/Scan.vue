<template>
    <div class="mx-auto max-w-md space-y-3">
        <h1 class="h1">📷 {{ t('Scanner un lot') }}</h1>
        <div class="card"><ScanCamera @code="ouvrir" /></div>
        <Message :texte="erreur" />
    </div>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { get } from '../api';
import ScanCamera from '../components/ScanCamera.vue';
import Message from '../components/Message.vue';

const router = useRouter();
const erreur = ref('');

async function ouvrir(code) {
    erreur.value = '';
    try {
        const lot = await get(`lots/scan/${encodeURIComponent(code)}`);
        router.push(`/lots/${lot.id}`);
    } catch (e) {
        erreur.value = e.status === 0 ? 'Pas de réseau : la fiche du lot nécessite une connexion.' : e.message;
    }
}
</script>
