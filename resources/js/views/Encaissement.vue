<template>
    <form class="mx-auto max-w-md space-y-3" @submit.prevent="enregistrer">
        <h1 class="h1">💵 {{ t('Encaissement') }}</h1>
        <div class="card space-y-3">
            <div>
                <label class="label">{{ t('Client') }}</label>
                <select v-model="f.client_id" class="input" required><option v-for="c in donnees.clients" :key="c.id" :value="c.id">{{ c.nom }} ({{ c.code }})</option></select>
                <p v-if="cl?.solde !== undefined" class="mt-1 text-sm">{{ t('Solde') }} : <b>{{ fmt.da(cl.solde) }}</b></p>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label">{{ t('Mode') }}</label>
                    <select v-model="f.mode" class="input"><option value="especes">{{ t('Espèces') }}</option><option value="cheque">{{ t('Chèque') }}</option><option value="virement">{{ t('Virement') }}</option></select></div>
                <div><label class="label">{{ t('Montant') }} (DA)</label><input v-model.number="f.montant" type="number" min="0.01" step="0.01" class="input" required /></div>
            </div>
            <div v-if="f.mode === 'cheque'" class="grid grid-cols-2 gap-2">
                <div><label class="label">{{ t('N° chèque') }}</label><input v-model="f.cheque_numero" class="input" required /></div>
                <div><label class="label">{{ t('Banque') }}</label><input v-model="f.cheque_banque" class="input" /></div>
                <div><label class="label">{{ t('Échéance') }}</label><input v-model="f.cheque_echeance" type="date" class="input" /></div>
            </div>
            <div><label class="label">{{ t('Notes') }}</label><input v-model="f.notes" class="input" /></div>
        </div>
        <Message :texte="msg.texte" :type="msg.type" />
        <button class="btn-primary w-full" :disabled="envoi">{{ t('Encaisser') }}</button>
    </form>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { t, fmt } from '../i18n';
import { chargerCache, operation } from '../offline';
import { donnees } from '../terrain';
import Message from '../components/Message.vue';

const route = useRoute();
const vide = () => ({ client_id: route.query.client ? Number(route.query.client) : null, mode: 'especes', montant: null, cheque_numero: '', cheque_banque: '', cheque_echeance: null, notes: '' });
const f = reactive(vide());
const envoi = ref(false);
const msg = reactive({ texte: '', type: 'ok' });
const cl = computed(() => donnees.value.clients.find((c) => c.id === f.client_id));
onMounted(chargerCache);

async function enregistrer() {
    envoi.value = true;
    msg.texte = '';
    try {
        const r = await operation('reglement', { ...f, date: new Date().toISOString().slice(0, 10) });
        Object.assign(msg, r.horsLigne
            ? { texte: t('Enregistré hors ligne : sera envoyé au retour du réseau.'), type: 'info' }
            : { texte: `${r.resultat.numero} — ${fmt.da(f.montant)} — ${t('Enregistré')}`, type: 'ok' });
        Object.assign(f, vide());
    } catch (e) { Object.assign(msg, { texte: e.message, type: 'erreur' }); } finally { envoi.value = false; }
}
</script>
