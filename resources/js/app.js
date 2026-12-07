import { createApp } from 'vue';
import App from './App.vue';
import Icone from './components/Icone.vue';
import { router } from './router';
import { t, fmt, nom, articleLibelle } from './i18n';
import { chargerCache, synchroniser } from './offline';
import { auth } from './api';
import { chargerSociete } from './societe';

const app = createApp(App);
app.component('Icone', Icone);
app.config.globalProperties.t = t;
app.config.globalProperties.fmt = fmt;
app.config.globalProperties.nom = nom;
app.config.globalProperties.articleLibelle = articleLibelle;
app.use(router).mount('#app');

chargerCache().then(() => {
    if (auth.token) chargerSociete();
    if (auth.token && navigator.onLine) synchroniser();
});

if ('serviceWorker' in navigator && import.meta.env.PROD) {
    navigator.serviceWorker.register('/sw.js', { scope: '/' });
}
