<template>
    <div class="space-y-3">
        <div class="flex items-center gap-2">
            <h1 class="h1 flex-1">{{ t('Utilisateurs') }}</h1>
            <button class="btn-primary" @click="ouvrir()">+ {{ t('Nouveau') }}</button>
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ t('Nom') }}</th><th>{{ t('Identifiant') }}</th><th>{{ t('Rôle') }}</th><th>{{ t('Téléphone') }}</th><th>{{ t('Actif') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="u in users" :key="u.id" :class="u.actif ? '' : 'opacity-50'">
                        <td>{{ u.name }}</td><td>{{ u.username }}</td><td>{{ t(roles[u.role]) }}</td><td>{{ u.telephone }}</td><td><Icone v-if="u.actif" nom="ok" :size="16" class="text-emerald-600" /></td>
                        <td><button class="btn-secondary btn-sm" @click="ouvrir(u)">{{ t('Modifier') }}</button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="e" class="fixed inset-0 z-30 flex items-end justify-center bg-black/40 p-3 md:items-center" @click.self="e = null">
            <form class="card max-h-[90vh] w-full max-w-lg space-y-2 overflow-y-auto" @submit.prevent="enregistrer">
                <h2 class="h2">{{ e.id ? t('Modifier') : t('Nouveau') }}</h2>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="label">{{ t('Nom') }}</label><input v-model="e.name" class="input" required /></div>
                    <div><label class="label">{{ t('Identifiant') }}</label><input v-model="e.username" class="input" autocapitalize="none" required /></div>
                    <div><label class="label">{{ t('Rôle') }}</label>
                        <select v-model="e.role" class="input"><option v-for="(l, k) in roles" :key="k" :value="k">{{ t(l) }}</option></select></div>
                    <div><label class="label">{{ t('Téléphone') }}</label><input v-model="e.telephone" class="input" /></div>
                    <div><label class="label">{{ t('Langue') }}</label><select v-model="e.locale" class="input"><option value="fr">Français</option><option value="ar">العربية</option></select></div>
                    <div><label class="label">{{ t('Mot de passe') }}</label><input v-model="e.password" type="password" class="input" :required="!e.id" minlength="6" :placeholder="e.id ? '(inchangé)' : ''" autocomplete="new-password" /></div>
                </div>
                <label class="flex items-center gap-2 text-sm"><input v-model="e.actif" type="checkbox" /> {{ t('Actif') }} <span class="text-xs text-slate-500">(décocher = déconnecter le téléphone immédiatement)</span></label>

                <div v-if="e.role === 'commercial'" class="space-y-2 rounded-lg bg-slate-50 p-3">
                    <h3 class="text-sm font-bold">{{ t('Droits du commercial') }}</h3>
                    <label class="flex items-center gap-2 text-sm"><input v-model="e.droits.peut_creer_client" type="checkbox" /> Peut créer des clients</label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="e.droits.voit_tous_clients" type="checkbox" /> Voit tous les clients (sinon : seulement les siens)</label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="e.droits.voit_stock" type="checkbox" /> Voit le stock</label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="e.droits.voit_credit" type="checkbox" /> Voit le crédit des clients</label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="e.droits.peut_depasser_plafond" type="checkbox" /> Peut dépasser le plafond de crédit (sinon : validation admin)</label>
                    <div class="flex items-center gap-2 text-sm">Remise maximum <input v-model.number="e.droits.remise_max_pct" type="number" min="0" max="100" step="0.5" class="input w-24" /> %</div>
                </div>
                <Message :texte="erreur" />
                <div class="flex gap-2"><button class="btn-primary flex-1">{{ t('Enregistrer') }}</button><button type="button" class="btn-secondary" @click="e = null">{{ t('Annuler') }}</button></div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { get, post, put } from '../api';
import Message from '../components/Message.vue';

const roles = { admin: 'Administrateur', commercial: 'Commercial', ouvrier: 'Ouvrier', livreur: 'Livreur' };
const users = ref([]);
const e = ref(null);
const erreur = ref('');
const droitsDefaut = { peut_creer_client: false, voit_tous_clients: false, voit_stock: true, voit_credit: true, peut_depasser_plafond: false, remise_max_pct: 0 };

async function charger() { users.value = await get('utilisateurs'); }
function ouvrir(u) {
    erreur.value = '';
    e.value = u
        ? { ...u, password: '', droits: { ...droitsDefaut, ...(u.commercial_setting ?? {}) } }
        : { name: '', username: '', role: 'ouvrier', telephone: '', locale: 'ar', actif: true, password: '', droits: { ...droitsDefaut } };
}
async function enregistrer() {
    erreur.value = '';
    const { id, name, username, role, telephone, locale, actif, password, droits } = e.value;
    const data = { name, username, role, telephone, locale, actif, droits: { ...droits } };
    if (password) data.password = password;
    delete data.droits.id; delete data.droits.user_id; delete data.droits.created_at; delete data.droits.updated_at;
    try {
        id ? await put(`utilisateurs/${id}`, data) : await post('utilisateurs', data);
        e.value = null;
        charger();
    } catch (x) { erreur.value = x.message; }
}
onMounted(charger);
</script>
