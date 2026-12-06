<template>
    <div class="flex min-h-screen items-center justify-center bg-blue-900 p-4">
        <form class="card w-full max-w-sm space-y-4" @submit.prevent="connecter">
            <div class="flex items-center justify-between">
                <h1 class="h1">🎨 {{ t('Connexion') }}</h1>
                <button type="button" class="btn-secondary btn-sm" @click="setLocale(i18n.locale === 'ar' ? 'fr' : 'ar')">{{ i18n.locale === 'ar' ? 'FR' : 'عربي' }}</button>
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
            <button class="btn-primary w-full" :disabled="envoi">{{ t('Se connecter') }}</button>
        </form>
    </div>
</template>

<script setup>
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { post, setSession } from '../api';
import { i18n, setLocale } from '../i18n';
import { synchroniser } from '../offline';
import Message from '../components/Message.vue';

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
        router.push('/');
    } catch (e) {
        erreur.value = e.message;
    } finally {
        envoi.value = false;
    }
}
</script>
