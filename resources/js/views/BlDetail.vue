<template>
    <div v-if="bl" class="space-y-4">
        <div class="no-print flex flex-wrap gap-2">
            <button class="btn-secondary" @click="imprimer">🖨 {{ t('Imprimer le BL') }}</button>
            <button v-if="peutLivrer" class="btn-success" @click="livraison = true">✓ {{ bl.mode_livraison === 'enlevement' ? t('Enlèvement à l\'usine') : t('Confirmer la livraison') }}</button>
            <button v-if="aRole('ouvrier') && bl.statut === 'prepare'" class="btn-danger" @click="annuler">{{ t('Annuler') }}</button>
        </div>
        <Message :texte="erreur" />

        <!-- Document imprimable -->
        <div class="card print:shadow-none print:ring-0" :dir="langueDoc === 'ar' ? 'rtl' : 'ltr'">
            <div class="flex flex-wrap justify-between gap-3 border-b pb-3">
                <div class="text-sm">
                    <div class="text-lg font-bold">{{ bl.societe.nom }}</div>
                    <div>{{ bl.societe.activite }}</div>
                    <div>{{ bl.societe.adresse }}</div>
                    <div>{{ bl.societe.telephone }}</div>
                    <div class="text-xs">
                        <span v-if="bl.societe.rc">RC {{ bl.societe.rc }} · </span><span v-if="bl.societe.nif">NIF {{ bl.societe.nif }} · </span>
                        <span v-if="bl.societe.nis">NIS {{ bl.societe.nis }} · </span><span v-if="bl.societe.ai">AI {{ bl.societe.ai }}</span>
                    </div>
                </div>
                <div class="text-end">
                    <div class="text-xl font-bold">{{ d('BON DE LIVRAISON', 'وصل تسليم') }}</div>
                    <div class="text-lg font-semibold">{{ bl.numero }}</div>
                    <div class="text-sm">{{ d('Date', 'التاريخ') }} : {{ fmt.date(bl.date) }}</div>
                    <div v-if="bl.commande" class="text-xs">{{ d('Commande', 'طلبية') }} {{ bl.commande.numero }}</div>
                    <div class="no-print mt-1"><StatutBadge :statut="bl.statut" /></div>
                </div>
            </div>
            <div class="border-b py-3 text-sm">
                <div class="font-bold">{{ d('Client', 'الزبون') }} : {{ bl.client.nom }} ({{ bl.client.code }})</div>
                <div>{{ bl.client.adresse }} {{ bl.client.wilaya }} · {{ bl.client.telephone }}</div>
                <div class="text-xs"><span v-if="bl.client.rc">RC {{ bl.client.rc }} · </span><span v-if="bl.client.nif">NIF {{ bl.client.nif }}</span></div>
            </div>
            <table class="table mt-2">
                <thead><tr><th>{{ d('Désignation', 'التعيين') }}</th><th>{{ d('Lot', 'اللوط') }}</th><th>{{ d('Qté', 'الكمية') }}</th><th>{{ d('P.U. TTC', 'السعر') }}</th><th class="text-end">{{ d('Montant', 'المبلغ') }}</th></tr></thead>
                <tbody>
                    <tr v-for="l in bl.lignes" :key="l.id">
                        <td>{{ langueDoc === 'ar' ? (l.article.produit.nom_ar || l.article.produit.nom_fr) : l.article.produit.nom_fr }} —
                            {{ langueDoc === 'ar' ? (l.article.couleur.nom_ar || l.article.couleur.nom_fr) : l.article.couleur.nom_fr }} · {{ fmt.n(l.poids_unitaire_kg) }} kg</td>
                        <td class="font-mono text-xs">{{ l.lot.numero }}<div v-if="l.lot.dlu" class="text-slate-500">DLU {{ fmt.date(l.lot.dlu) }}</div></td>
                        <td>{{ l.quantite }}</td>
                        <td>{{ fmt.da(l.prix_unitaire_ttc) }}<span v-if="Number(l.remise_pct)" class="text-xs"> −{{ Number(l.remise_pct) }}%</span></td>
                        <td class="text-end">{{ fmt.da(l.montant_ttc) }}</td>
                    </tr>
                    <tr><td colspan="2" class="text-xs">{{ totalBidons }} {{ d('bidons', 'بيدون') }} · {{ fmt.n(totalKg) }} kg</td><td colspan="2" class="text-end font-bold">{{ d('Total TTC', 'المجموع') }}</td><td class="text-end font-bold">{{ fmt.da(bl.total_ttc) }}</td></tr>
                </tbody>
            </table>
            <div class="mt-6 grid grid-cols-2 gap-4 text-sm">
                <div>{{ d('Livreur', 'الموزع') }} : {{ bl.livreur?.name }}</div>
                <div class="h-20 border-t pt-1">{{ d('Signature et cachet du client', 'توقيع وختم الزبون') }}
                    <div v-if="bl.statut === 'livre'" class="text-xs text-emerald-700">✓ {{ d('Livré le', 'سُلّم في') }} {{ new Date(bl.livre_le).toLocaleString('fr-FR') }}</div>
                </div>
            </div>
        </div>
        <div class="no-print text-sm">
            {{ t('Langue') }} :
            <button class="btn-secondary btn-sm" @click="langueDoc = 'fr'">FR</button>
            <button class="btn-secondary btn-sm" @click="langueDoc = 'ar'">عربي</button>
        </div>

        <!-- Confirmation de livraison -->
        <div v-if="livraison" class="fixed inset-0 z-30 flex items-end justify-center bg-black/40 p-3 md:items-center" @click.self="livraison = false">
            <div class="card w-full max-w-md space-y-3">
                <h2 class="h2">✓ {{ t('Confirmer la livraison') }} — {{ bl.numero }}</h2>
                <div><label class="label">{{ t('Signature du client') }}</label><SignaturePad v-model="signature" /></div>
                <div v-if="etat.enLigne"><label class="label">{{ t('Photo') }}</label><input type="file" accept="image/*" capture="environment" class="input" @change="photo = $event.target.files[0]" /></div>
                <div class="flex gap-2"><button class="btn-success flex-1" :disabled="envoi" @click="confirmer">{{ t('Valider') }}</button><button class="btn-secondary" @click="livraison = false">{{ t('Annuler') }}</button></div>
            </div>
        </div>
    </div>
    <p v-else>{{ erreur || t('Chargement...') }}</p>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { aRole, api, auth, get, post } from '../api';
import { i18n, t } from '../i18n';
import { etat, operation } from '../offline';
import Message from '../components/Message.vue';
import SignaturePad from '../components/SignaturePad.vue';
import StatutBadge from '../components/StatutBadge.vue';

const props = defineProps({ id: [String, Number] });
const bl = ref(null);
const erreur = ref('');
const livraison = ref(false);
const signature = ref(null);
const photo = ref(null);
const envoi = ref(false);
const langueDoc = ref(i18n.locale);
const d = (fr, ar) => langueDoc.value === 'ar' ? ar : fr;
const totalBidons = computed(() => bl.value.lignes.reduce((s, l) => s + l.quantite, 0));
const totalKg = computed(() => bl.value.lignes.reduce((s, l) => s + l.quantite * l.poids_unitaire_kg, 0));
const peutLivrer = computed(() => bl.value?.statut === 'prepare' && (aRole('ouvrier') || (auth.user.role === 'livreur' && bl.value.livreur_id === auth.user.id)));

async function charger() {
    try { bl.value = await get(`bons-livraison/${props.id}`); } catch (e) { erreur.value = e.message; }
}
onMounted(charger);

function imprimer() { window.print(); }

async function confirmer() {
    envoi.value = true;
    erreur.value = '';
    try {
        if (photo.value && etat.enLigne) {
            const fd = new FormData();
            fd.append('photo', photo.value);
            if (signature.value) fd.append('signature', signature.value);
            await api('POST', `bons-livraison/${bl.value.id}/livrer`, fd);
        } else {
            const r = await operation('livraison', { bon_livraison_id: bl.value.id, signature: signature.value, livre_le: new Date().toISOString() });
            if (r.horsLigne) alert(t('Enregistré hors ligne : sera envoyé au retour du réseau.'));
        }
        livraison.value = false;
        charger();
    } catch (e) { erreur.value = e.message; } finally { envoi.value = false; }
}

async function annuler() {
    if (!confirm(t('Annuler') + ' ' + bl.value.numero + ' ?')) return;
    try { await post(`bons-livraison/${bl.value.id}/annuler`); charger(); } catch (e) { erreur.value = e.message; }
}
</script>
