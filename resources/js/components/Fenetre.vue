<template>
    <!-- Fenêtre : feuille en bas sur téléphone, boîte centrée sur PC -->
    <Teleport to="body">
        <transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-200" leave-active-class="transition duration-150">
            <div v-if="ouvert" class="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-[1px]" @click="$emit('fermer')"></div>
        </transition>
        <transition enter-from-class="translate-y-full md:translate-y-4 md:opacity-0" leave-to-class="translate-y-full md:translate-y-4 md:opacity-0" enter-active-class="transition duration-300 ease-out" leave-active-class="transition duration-150 ease-in">
            <div v-if="ouvert" class="fixed inset-x-0 bottom-0 z-50 flex max-h-[92dvh] flex-col rounded-t-3xl bg-white shadow-pop md:inset-x-auto md:bottom-auto md:start-1/2 md:top-[8vh] md:w-full md:-translate-x-1/2 md:rounded-2xl rtl:md:translate-x-1/2" :class="large ? 'md:max-w-2xl' : 'md:max-w-lg'" role="dialog" aria-modal="true">
                <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-4">
                    <h2 class="h2 flex-1">{{ titre }}</h2>
                    <button type="button" class="btn-icon -me-2" :aria-label="t('Fermer')" @click="$emit('fermer')"><Icone nom="fermer" /></button>
                </div>
                <div class="overflow-y-auto px-5 py-4 pb-[calc(env(safe-area-inset-bottom)+1rem)]"><slot /></div>
            </div>
        </transition>
    </Teleport>
</template>
<script setup>
import { t } from '../i18n';
import Icone from './Icone.vue';
defineProps({ ouvert: Boolean, titre: String, large: Boolean });
defineEmits(['fermer']);
</script>
