<template>
    <!-- Quand le navigateur du téléphone n'ouvre pas l'impression : PDF à partager / imprimer -->
    <div v-if="secours.visible" class="no-print fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-3 md:items-center" @click.self="secours.visible = false">
        <div class="card w-full max-w-sm space-y-3">
            <div class="flex items-center gap-2">
                <Icone nom="imprimer" :size="20" class="text-brand-600" />
                <h2 class="h2 flex-1">{{ t('Impression') }}</h2>
                <button class="btn-icon" :title="t('Fermer')" @click="secours.visible = false"><Icone nom="fermer" :size="18" /></button>
            </div>
            <p class="text-sm text-slate-600">{{ t('Ce navigateur n\'a pas ouvert l\'impression. Fabriquez un PDF de la page : vous pourrez l\'imprimer, l\'envoyer ou l\'enregistrer.') }}</p>
            <button class="btn-primary w-full" :disabled="secours.enCours" @click="genererPdf">
                <Icone nom="telecharger" :size="18" />{{ secours.enCours ? t('Préparation du PDF…') : t('Obtenir le PDF') }}
            </button>
            <a v-if="chrome" :href="chrome" class="btn-secondary w-full">{{ t('Ouvrir dans Chrome') }}</a>
            <p v-if="secours.erreur" class="text-sm text-red-700">{{ secours.erreur }}</p>
        </div>
    </div>
</template>

<script setup>
import { t } from '../i18n';
import { genererPdf, lienChrome, secours } from '../impression';

const chrome = lienChrome();
</script>
