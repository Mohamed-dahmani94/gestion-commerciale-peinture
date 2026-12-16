<template>
    <div class="space-y-3">
        <div class="flex items-center gap-2">
            <h1 class="h1 flex-1">{{ t('Factures') }}</h1>
            <button class="btn-primary" @click="nouvelle = !nouvelle">+ {{ t('Nouvelle facture') }}</button>
        </div>

        <!-- Nouvelle facture : BL livrés « à facturer » du client, pas encore facturés -->
        <div v-if="nouvelle" class="card space-y-3">
            <div class="grid gap-3 md:grid-cols-3">
                <div class="md:col-span-2">
                    <label class="label">{{ t('Client') }}</label>
                    <select v-model="clientId" class="input" @change="chargerBl">
                        <option :value="null" disabled>{{ t('Choisir') }}</option>
                        <option v-for="c in clients" :key="c.id" :value="c.id">{{ c.nom }} ({{ c.code }})</option>
                    </select>
                </div>
                <div>
                    <label class="label">{{ t('Date') }}</label>
                    <input v-model="date" type="date" class="input" />
                </div>
            </div>
            <p v-if="clientId && !bls.length" class="text-sm text-slate-500">{{ t('Aucun BL livré à facturer pour ce client.') }}</p>
            <table v-if="bls.length" class="table">
                <thead><tr><th><input type="checkbox" :checked="choisis.length === bls.length" @change="toutCocher($event.target.checked)" /></th><th>{{ t('BL') }}</th><th>{{ t('Date') }}</th><th>{{ t('Commande') }}</th><th class="text-end">{{ t('Total') }} TTC</th></tr></thead>
                <tbody>
                    <tr v-for="b in bls" :key="b.id">
                        <td><input v-model="choisis" type="checkbox" :value="b.id" /></td>
                        <td><router-link :to="`/bl/${b.id}`" class="lien">{{ b.numero }}</router-link></td>
                        <td>{{ fmt.date(b.livre_le || b.date) }}</td><td>{{ b.commande?.numero }}</td>
                        <td class="text-end">{{ fmt.da(b.total_ttc) }}</td>
                    </tr>
                    <tr><td colspan="4" class="text-end font-bold">{{ t('Total') }} TTC</td><td class="text-end font-bold">{{ fmt.da(total) }}</td></tr>
                </tbody>
            </table>
            <Message :texte="erreur" />
            <button v-if="bls.length" class="btn-primary" :disabled="!choisis.length || envoi" @click="creer">{{ t('Créer la facture') }}</button>
        </div>

        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>N°</th><th>{{ t('Date') }}</th><th>{{ t('Client') }}</th><th class="text-end">HT</th><th class="text-end">TVA</th><th class="text-end">TTC</th></tr></thead>
                <tbody>
                    <tr v-for="f in page.data" :key="f.id">
                        <td><router-link :to="`/factures/${f.id}`" class="lien font-semibold">{{ f.numero }}</router-link></td>
                        <td>{{ fmt.date(f.date) }}</td><td>{{ f.client?.nom }}</td>
                        <td class="text-end">{{ fmt.da(f.total_ht) }}</td><td class="text-end">{{ fmt.da(f.total_tva) }}</td><td class="text-end font-semibold">{{ fmt.da(f.total_ttc) }}</td>
                    </tr>
                    <tr v-if="!page.data.length"><td colspan="6" class="py-6 text-center text-sm text-slate-400">{{ t('Aucune facture') }}</td></tr>
                </tbody>
            </table>
            <Pagination :page="page" @page="charger" />
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get, post } from '../api';
import { t } from '../i18n';
import Message from '../components/Message.vue';
import Pagination from '../components/Pagination.vue';

const router = useRouter();
const page = ref({ data: [] });
const nouvelle = ref(false);
const clients = ref([]);
const clientId = ref(null);
const bls = ref([]);
const choisis = ref([]);
const date = ref(new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10));
const erreur = ref('');
const envoi = ref(false);
const total = computed(() => bls.value.filter((b) => choisis.value.includes(b.id)).reduce((s, b) => s + Number(b.total_ttc), 0));

async function charger(p = 1) { page.value = await get('factures', { page: p }); }
async function chargerBl() {
    erreur.value = '';
    bls.value = await get('factures/a-facturer', { client_id: clientId.value });
    choisis.value = bls.value.map((b) => b.id);
}
function toutCocher(oui) { choisis.value = oui ? bls.value.map((b) => b.id) : []; }
async function creer() {
    if (!confirm(`${t('Créer la facture')} : ${choisis.value.length} BL ?`)) return;
    envoi.value = true;
    erreur.value = '';
    try {
        const f = await post('factures', { client_id: clientId.value, bon_livraison_ids: choisis.value, date: date.value });
        router.push(`/factures/${f.id}`);
    } catch (e) { erreur.value = e.message; } finally { envoi.value = false; }
}
onMounted(async () => { charger(); clients.value = await get('clients'); });
</script>
