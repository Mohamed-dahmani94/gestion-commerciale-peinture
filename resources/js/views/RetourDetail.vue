<template>
    <div v-if="r" class="space-y-4">
        <div class="card">
            <h1 class="h1">{{ r.numero }} <StatutBadge :statut="r.statut" /></h1>
            <p class="text-sm"><b>{{ r.client.nom }}</b> · {{ fmt.date(r.date) }} · {{ fmt.da(r.montant_ttc) }}
                <span v-if="r.mode_remboursement"> · {{ t(libMode[r.mode_remboursement]) }}</span>
                <span v-if="r.rembourse > 0"> · {{ t('Rendu en espèces') }} : {{ fmt.da(r.rembourse) }}</span></p>
            <p v-if="r.motif" class="text-sm text-slate-600">{{ t('Motif') }} : {{ r.motif }}</p>
        </div>

        <div v-if="aRole('ouvrier') && r.statut === 'declare'" class="card space-y-3">
            <h2 class="h2">{{ t('Réceptionner') }} ({{ t('Quarantaine') }})</h2>
            <p class="text-sm text-slate-600">{{ t('Le retour passe en avoir sur le compte du client. Un remboursement en espèces se fait ensuite, à part.') }}</p>
            <div class="grid gap-3 md:grid-cols-3">
                <select v-model="quarantaine" class="input"><option v-for="e in quarantaines" :key="e.id" :value="e.id">{{ emplacementLibelle(e) }}</option></select>
                <button class="btn-primary" :disabled="!quarantaine" @click="receptionner">{{ t('Réceptionner') }}</button>
            </div>
        </div>

        <div v-if="r.remboursable > 0" class="card space-y-3">
            <h2 class="h2">{{ t('Rembourser en espèces') }}</h2>
            <p class="text-sm text-slate-600">{{ t('L\'argent sort de votre caisse.') }} {{ t('Au plus') }} {{ fmt.da(r.remboursable) }}.</p>
            <div class="grid gap-3 md:grid-cols-3">
                <input v-model.number="montantRembourse" type="number" step="0.01" min="0" :max="r.remboursable" class="input" />
                <button class="btn-primary" :disabled="!(montantRembourse > 0)" @click="rembourser">{{ t('Rembourser') }}</button>
            </div>
        </div>

        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ t('Lot') }}</th><th>{{ t('Article') }}</th><th>{{ t('Quantité') }}</th><th>{{ t('Montant') }}</th><th>{{ t('Statut') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="l in r.lignes" :key="l.id">
                        <td><router-link :to="`/lots/${l.lot.id}`" class="lien">{{ l.lot.numero }}</router-link></td>
                        <td>{{ articleLibelle(l.lot.article) }} {{ l.lot.format?.libelle }}
                            <span v-if="perime(l.lot)" class="badge bg-red-100 text-red-800">{{ t('Périmé') }}</span></td>
                        <td>{{ l.quantite }}</td><td>{{ fmt.da(l.montant_ttc) }}</td><td><StatutBadge :statut="l.decision" /></td>
                        <td>
                            <div v-if="aRole('ouvrier') && r.statut !== 'declare' && l.decision === 'en_attente'" class="flex flex-wrap gap-1">
                                <select v-model="destination[l.id]" class="input w-40"><option v-for="e in stockages" :key="e.id" :value="e.id">{{ emplacementLibelle(e) }}</option></select>
                                <button v-if="!perime(l.lot)" class="btn-success btn-sm" :disabled="!destination[l.id]" @click="decider(l, 'remis_en_stock')">{{ t('Remettre en stock') }}</button>
                                <button class="btn-danger btn-sm" @click="decider(l, 'rebut')">{{ t('Rebut') }}</button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Message :texte="erreur" />
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref as vref } from 'vue';
import { aRole, get, post } from '../api';
import { t } from '../i18n';
import { chargerRef, emplacementLibelle, ref } from '../ref';
import Message from '../components/Message.vue';
import StatutBadge from '../components/StatutBadge.vue';

const props = defineProps({ id: [String, Number] });
const r = vref(null);
const erreur = vref('');
const quarantaine = vref(null);
const montantRembourse = vref(null);
const destination = reactive({});
const perime = (lot) => !!lot?.dlu && lot.dlu.slice(0, 10) < new Date().toISOString().slice(0, 10);
const libMode = { avoir: 'Avoir', especes: 'Remboursé en espèces', mixte: 'Avoir + espèces' };
const quarantaines = computed(() => ref.emplacements.filter((e) => e.type === 'quarantaine'));
const stockages = computed(() => ref.emplacements.filter((e) => e.type === 'stockage'));

async function charger() { r.value = await get(`retours/${props.id}`); montantRembourse.value = r.value.remboursable || null; }
onMounted(async () => { await chargerRef(); quarantaine.value = quarantaines.value[0]?.id; charger(); });

async function receptionner() {
    erreur.value = '';
    try { await post(`retours/${props.id}/receptionner`, { emplacement_id: quarantaine.value }); charger(); } catch (e) { erreur.value = e.message; }
}
async function rembourser() {
    if (!confirm(`${t('Rembourser')} ${fmt.da(montantRembourse.value)} ?`)) return;
    erreur.value = '';
    try { await post(`retours/${props.id}/rembourser`, { montant: montantRembourse.value }); charger(); } catch (e) { erreur.value = e.message; }
}
async function decider(l, decision) {
    if (decision === 'rebut' && !confirm(t('Rebut') + ' ?')) return;
    erreur.value = '';
    try { await post(`retour-lignes/${l.id}/decision`, { decision, emplacement_id: destination[l.id] }); charger(); } catch (e) { erreur.value = e.message; }
}
</script>
