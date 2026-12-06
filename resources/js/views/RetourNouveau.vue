<template>
    <form class="mx-auto max-w-2xl space-y-3" @submit.prevent="enregistrer">
        <h1 class="h1">↩️ {{ t('Nouveau retour') }}</h1>
        <div class="card space-y-3">
            <div>
                <label class="label">{{ t('Client') }}</label>
                <select v-model="clientId" class="input" required><option v-for="c in donnees.clients" :key="c.id" :value="c.id">{{ c.nom }} ({{ c.code }})</option></select>
            </div>
            <div v-if="clientId">
                <label class="label">{{ t('Scanner un lot') }}</label>
                <ScanCamera @code="scanne" />
            </div>
        </div>

        <div v-if="clientId" class="card space-y-2">
            <h2 class="h2">{{ t('Lots') }} — {{ t('Livraisons') }}</h2>
            <p v-if="!lots.length" class="text-sm text-slate-500">{{ t('Aucun résultat') }}</p>
            <div v-for="l in lots" :key="l.lot_id" class="flex flex-wrap items-center gap-2 rounded p-2" :class="l.qte ? 'bg-amber-50 ring-1 ring-amber-300' : 'bg-slate-50'">
                <div class="flex-1 text-sm">
                    <b>{{ l.lot }}</b> · {{ articleLibelle(article(l.article_id)) }} {{ format(l.format_id)?.libelle }}
                    <div class="text-xs text-slate-500">{{ l.bls.join(', ') }} · {{ t('Livré') }} {{ l.livre }}</div>
                </div>
                <input v-model.number="l.qte" type="number" min="0" :max="l.livre" class="input w-24" :placeholder="t('Quantité')" />
            </div>
        </div>

        <div v-if="clientId"><label class="label">{{ t('Motif') }}</label><textarea v-model="motif" class="input" rows="2" required></textarea></div>
        <Message :texte="msg.texte" :type="msg.type" />
        <button v-if="clientId" class="btn-primary w-full" :disabled="envoi || !lots.some((l) => l.qte > 0)">{{ t('Enregistrer') }}</button>
    </form>
</template>

<script setup>
import { onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from '../i18n';
import { chargerCache, operation } from '../offline';
import { donnees } from '../terrain';
import Message from '../components/Message.vue';
import ScanCamera from '../components/ScanCamera.vue';

const route = useRoute();
const router = useRouter();
const clientId = ref(route.query.client ? Number(route.query.client) : null);
const motif = ref('');
const lots = ref([]);
const envoi = ref(false);
const msg = reactive({ texte: '', type: 'ok' });
const article = (id) => donnees.value.articles.find((a) => a.id === id);
const format = (id) => donnees.value.formats.find((f) => f.id === id);

function construire() {
    const parLot = {};
    for (const r of donnees.value.lots_livres.filter((x) => x.client_id === clientId.value)) {
        parLot[r.lot_id] ??= { lot_id: r.lot_id, lot: r.lot, article_id: r.article_id, format_id: r.format_id, livre: 0, bls: [], qte: null };
        parLot[r.lot_id].livre += r.quantite;
        if (!parLot[r.lot_id].bls.includes(r.bl_numero)) parLot[r.lot_id].bls.push(r.bl_numero);
    }
    lots.value = Object.values(parLot);
}
watch(clientId, construire);
onMounted(async () => { await chargerCache(); construire(); });

function scanne(code) {
    const l = lots.value.find((x) => x.lot === code);
    if (!l) { Object.assign(msg, { texte: `${code} : ce lot n'a pas été livré à ce client (6 derniers mois).`, type: 'erreur' }); return; }
    l.qte = Math.min((l.qte || 0) + 1, l.livre);
    Object.assign(msg, { texte: `✓ ${code}`, type: 'ok' });
}

async function enregistrer() {
    envoi.value = true;
    msg.texte = '';
    try {
        const r = await operation('retour', {
            client_id: clientId.value, motif: motif.value, date: new Date().toISOString().slice(0, 10),
            lignes: lots.value.filter((l) => l.qte > 0).map((l) => ({ lot_id: l.lot_id, quantite: l.qte })),
        });
        if (r.horsLigne) { alert(t('Enregistré hors ligne : sera envoyé au retour du réseau.')); router.push('/'); } else router.push(`/retours/${r.resultat.id}`);
    } catch (e) { Object.assign(msg, { texte: e.message, type: 'erreur' }); } finally { envoi.value = false; }
}
</script>
