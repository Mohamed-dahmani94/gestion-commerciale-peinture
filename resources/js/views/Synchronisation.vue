<template>
    <div class="mx-auto max-w-2xl space-y-3">
        <h1 class="h1">{{ t('Synchroniser') }}</h1>
        <div class="card space-y-2 text-sm">
            <p>{{ etat.enLigne ? t('En ligne') : t('Hors ligne') }}</p>
            <p>{{ t('Dernière mise à jour') }} : <b>{{ etat.derniereMaj ? new Date(etat.derniereMaj).toLocaleString('fr-FR') : '—' }}</b></p>
            <p>{{ t('Opérations en attente') }} : <b>{{ etat.enAttente }}</b></p>
            <button class="btn-primary" :disabled="!etat.enLigne || etat.syncEnCours" @click="sync">{{ etat.syncEnCours ? t('Chargement...') : t('Mettre à jour les données') }}</button>
        </div>
        <div v-if="erreurs.length" class="card space-y-2">
            <h2 class="h2 text-red-800"><Icone nom="alerte" :size="16" /> {{ t('Erreur') }} ({{ erreurs.length }})</h2>
            <div v-for="o in erreurs" :key="o.uuid" class="rounded bg-red-50 p-2 text-sm">
                <b>{{ o.type }}</b> · {{ new Date(o.cree_le).toLocaleString('fr-FR') }}
                <div class="text-red-800">{{ o.erreur }}</div>
                <div class="mt-1 flex gap-2">
                    <button class="btn-secondary btn-sm" @click="reessayer(o.uuid).then(charger)">↻</button>
                    <button class="btn-danger btn-sm" @click="supprimer(o)">{{ t('Supprimer') }}</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { t } from '../i18n';
import { etat, operationsEnErreur, reessayer, supprimerOperation, synchroniser } from '../offline';

const erreurs = ref([]);
async function charger() { erreurs.value = await operationsEnErreur(); }
async function sync() { await synchroniser(); await charger(); }
async function supprimer(o) { if (confirm(t('Supprimer') + ' ?')) { await supprimerOperation(o.uuid); charger(); } }
onMounted(charger);
</script>
