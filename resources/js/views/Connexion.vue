<template>
    <div class="relative flex min-h-dvh items-center justify-center overflow-hidden bg-page p-4">
        <!-- fond : taches de peinture floues -->
        <div class="pointer-events-none absolute -start-32 -top-32 size-96 rounded-full bg-brand-400/30 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-40 -end-24 size-[28rem] rounded-full bg-amber-300/25 blur-3xl"></div>
        <div class="pointer-events-none absolute bottom-10 start-1/4 size-64 rounded-full bg-emerald-300/20 blur-3xl"></div>

        <div class="relative w-full max-w-sm">
            <div class="mb-6 flex items-center justify-between">
                <div class="flex items-center gap-3"><Marque /></div>
                <button type="button" class="btn-ghost btn-sm" @click="setLocale(i18n.locale === 'ar' ? 'fr' : 'ar')">
                    <Icone nom="langue" :size="16" />{{ i18n.locale === 'ar' ? 'Français' : 'العربية' }}
                </button>
            </div>
            <form class="card space-y-4 p-6 md:p-7" @submit.prevent="connecter">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ t('Connexion') }}</h1>
                    <p class="muted mt-1">{{ t('Entrez vos identifiants pour continuer.') }}</p>
                </div>
                <div>
                    <label class="label">{{ t('Identifiant') }}</label>
                    <input v-model="f.username" class="input" autocomplete="username" autocapitalize="none" required />
                </div>
                <div>
                    <label class="label">{{ t('Mot de passe') }}</label>
                    <input v-model="f.password" type="password" class="input" autocomplete="current-password" required />
                </div>
                <Message :texte="erreur" />
                <button class="btn-primary w-full" :disabled="envoi">{{ t('Se connecter') }}<Icone nom="fleche" :size="18" class="rtl:rotate-180" /></button>
            </form>
            <p class="mt-6 text-center text-xs text-slate-400">{{ t('Fonctionne aussi sans réseau, une fois connecté.') }}</p>
        </div>
    </div>
</template>

<script setup>
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { post, setSession } from '../api';
import { i18n, setLocale, t } from '../i18n';
import { synchroniser } from '../offline';
import Message from '../components/Message.vue';
import { chargerSociete } from '../societe';
import Marque from '../components/Marque.vue';

const router = useRouter();
const f = reactive({ username: '', password: '' });
const erreur = ref('');
const envoi = ref(false);

async function connecter() {
    erreur.value = '';
    envoi.value = true;
    try {
        const r = await post('login', { ...f, appareil: navigator.userAgent.slice(0, 90) });
        setSession(r.token, r.user);
        if (r.user.locale && !localStorage.getItem('locale')) setLocale(r.user.locale);
        synchroniser();
        chargerSociete();
        router.push('/');
    } catch (e) {
        erreur.value = e.message;
    } finally {
        envoi.value = false;
    }
}
</script>
