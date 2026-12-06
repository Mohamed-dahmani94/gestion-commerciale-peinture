<template>
    <form class="space-y-4" @submit.prevent="enregistrer">
        <h1 class="h1">🧾 {{ t('Nouvelle commande') }}</h1>
        <Message v-if="!etat.donnees" :texte="t('Mettre à jour les données')" type="info" />

        <div class="card space-y-3">
            <div>
                <label class="label">{{ t('Client') }}</label>
                <input v-model="rechercheClient" class="input mb-1" :placeholder="t('Rechercher...')" />
                <select v-model="f.client_id" class="input" required size="4">
                    <option v-for="c in clientsFiltres" :key="c.id" :value="c.id">{{ c.nom }} ({{ c.code }})</option>
                </select>
            </div>
            <div v-if="clientChoisi && clientChoisi.solde !== undefined" class="text-sm">
                {{ t('Solde') }} : <b :class="depassement ? 'text-red-700' : ''">{{ fmt.da(clientChoisi.solde) }}</b>
                <span v-if="Number(clientChoisi.plafond_credit)"> / {{ t('Plafond') }} {{ fmt.da(clientChoisi.plafond_credit) }}</span>
                <span v-if="depassement" class="ms-2 font-semibold text-amber-800">⚠ {{ t('En attente de validation') }}</span>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <select v-model="f.mode_livraison" class="input"><option value="livraison">🚚 {{ t('Livraison') }}</option><option value="enlevement">🏭 {{ t('Enlèvement à l\'usine') }}</option></select>
                <select v-model="f.a_facturer" class="input"><option :value="false">{{ t('Sans facture') }}</option><option :value="true">{{ t('À facturer') }}</option></select>
            </div>
        </div>

        <div v-for="(l, i) in f.lignes" :key="i" class="card space-y-2">
            <div class="flex gap-2">
                <select v-model="l.article_id" class="input flex-1" required>
                    <option v-for="a in donnees.articles" :key="a.id" :value="a.id">{{ articleLibelle(a) }}</option>
                </select>
                <button type="button" class="btn-secondary btn-sm" :disabled="f.lignes.length === 1" @click="f.lignes.splice(i, 1)">✕</button>
            </div>
            <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
                <select v-model="l.format_id" class="input" required><option v-for="x in donnees.formats" :key="x.id" :value="x.id">{{ x.libelle }}</option></select>
                <input v-if="estLibre(l)" v-model.number="l.poids_unitaire_kg" type="number" step="0.001" min="0.001" class="input" :placeholder="t('Poids (kg)')" required />
                <input v-model.number="l.quantite" type="number" min="1" class="input" :placeholder="t('Quantité')" required />
                <input v-model.number="l.remise_pct" type="number" min="0" :max="auth.user.droits.remise_max_pct" step="0.5" class="input" :placeholder="t('Remise %') + ' (max ' + auth.user.droits.remise_max_pct + ')'" />
            </div>
            <p class="text-sm">
                <template v-if="pu(l) !== null">{{ fmt.da(pu(l)) }} × {{ l.quantite || 0 }} = <b>{{ fmt.da(montant(l)) }}</b></template>
                <span v-else-if="l.article_id && l.format_id" class="text-red-700">Pas de prix pour ce format.</span>
                <span v-if="stockDispo(l) !== null" class="ms-2 text-xs" :class="stockDispo(l) < (l.quantite || 0) ? 'text-red-700' : 'text-slate-500'">{{ t('Stock') }} : {{ stockDispo(l) }}</span>
            </p>
        </div>
        <button type="button" class="btn-secondary" @click="ajouter">+ {{ t('Ajouter une ligne') }}</button>

        <div><label class="label">{{ t('Notes') }}</label><textarea v-model="f.notes" class="input" rows="2"></textarea></div>
        <div class="card flex items-center justify-between">
            <span class="text-lg font-bold">{{ t('Total') }} : {{ fmt.da(total) }}</span>
            <button class="btn-primary" :disabled="envoi || !f.client_id">{{ t('Enregistrer') }}</button>
        </div>
        <Message :texte="msg.texte" :type="msg.type" />
    </form>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { auth } from '../api';
import { t } from '../i18n';
import { chargerCache, etat, operation, telecharger } from '../offline';
import { donnees, prix } from '../terrain';
import Message from '../components/Message.vue';

const router = useRouter();
const f = reactive({ client_id: null, mode_livraison: 'livraison', a_facturer: false, notes: '', lignes: [] });
const rechercheClient = ref('');
const envoi = ref(false);
const msg = reactive({ texte: '', type: 'ok' });

const clientsFiltres = computed(() => {
    const q = rechercheClient.value.toLowerCase();
    return donnees.value.clients.filter((c) => !q || c.nom.toLowerCase().includes(q) || (c.code || '').toLowerCase().includes(q) || (c.telephone || '').includes(q));
});
const clientChoisi = computed(() => donnees.value.clients.find((c) => c.id === f.client_id));
const formatDe = (l) => donnees.value.formats.find((x) => x.id === l.format_id);
const estLibre = (l) => formatDe(l)?.poids_kg === null;
const pu = (l) => (l.article_id && formatDe(l) && f.client_id) ? prix(f.client_id, l.article_id, formatDe(l), l.poids_unitaire_kg) : null;
const montant = (l) => Math.round((pu(l) ?? 0) * (l.quantite || 0) * (1 - (l.remise_pct || 0) / 100) * 100) / 100;
const total = computed(() => f.lignes.reduce((s, l) => s + montant(l), 0));
const depassement = computed(() => {
    const c = clientChoisi.value;
    return c && Number(c.plafond_credit) > 0 && c.solde !== undefined && Number(c.solde) + total.value > Number(c.plafond_credit) && !auth.user.droits.peut_depasser_plafond;
});
function stockDispo(l) {
    const s = donnees.value.stock;
    if (!s || !l.article_id || !l.format_id) return null;
    return Number(s.find((x) => x.article_id === l.article_id && x.format_id === l.format_id)?.quantite ?? 0);
}

function ajouter() {
    f.lignes.push({ article_id: null, format_id: donnees.value.formats.find((x) => x.code === '25KG')?.id ?? null, quantite: null, poids_unitaire_kg: null, remise_pct: null });
}

onMounted(async () => {
    await chargerCache();
    if (!etat.donnees && etat.enLigne) await telecharger();
    if (router.currentRoute.value.query.client) f.client_id = Number(router.currentRoute.value.query.client);
    ajouter();
});

async function enregistrer() {
    msg.texte = '';
    if (f.lignes.some((l) => pu(l) === null)) { Object.assign(msg, { texte: 'Une ligne n\'a pas de prix.', type: 'erreur' }); return; }
    envoi.value = true;
    try {
        const data = { ...f, date: new Date().toISOString().slice(0, 10), lignes: f.lignes.map((l) => ({ ...l, poids_unitaire_kg: estLibre(l) ? l.poids_unitaire_kg : null, remise_pct: l.remise_pct || 0 })) };
        const r = await operation('commande', data);
        if (r.horsLigne) {
            alert(t('Enregistré hors ligne : sera envoyé au retour du réseau.'));
            router.push('/');
        } else {
            if (r.resultat.statut === 'en_attente_validation') alert(`${r.resultat.numero} : ${t('En attente de validation')}`);
            router.push(`/commandes/${r.resultat.id}`);
        }
    } catch (e) { Object.assign(msg, { texte: e.message, type: 'erreur' }); } finally { envoi.value = false; }
}
</script>
