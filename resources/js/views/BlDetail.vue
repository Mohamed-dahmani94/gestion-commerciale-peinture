<template>
    <div v-if="bl" class="space-y-4">
        <div class="no-print flex flex-wrap gap-2">
            <button class="btn-secondary" @click="imprimer"><Icone nom="imprimer" :size="16" /> {{ t('Imprimer le BL') }}</button>
            <button v-if="peutLivrer" class="btn-success" @click="livraison = true"><Icone nom="ok" :size="16" /> {{ bl.mode_livraison === 'enlevement' ? t('Enlèvement à l\'usine') : t('Confirmer la livraison') }}</button>
            <button v-if="aRole('ouvrier') && bl.statut === 'prepare'" class="btn-danger" @click="annuler">{{ t('Annuler') }}</button>
        </div>
        <Message :texte="erreur" />

        <!-- Document imprimable -->
        <div class="card print:shadow-none print:ring-0" :dir="langueDoc === 'ar' ? 'rtl' : 'ltr'">
            <div class="flex flex-wrap justify-between gap-3 border-b pb-3">
                <EnteteSociete :langue="langueDoc" />
                <div class="text-end">
                    <div class="text-xl font-bold">{{ d('BON DE LIVRAISON', 'وصل تسليم') }}</div>
                    <div class="text-lg font-semibold">{{ bl.numero }}</div>
                    <div class="text-sm">{{ d('Date', 'التاريخ') }} : {{ fmt.date(bl.date) }}</div>
                    <div v-if="bl.commande" class="text-xs">{{ d('Commande', 'طلبية') }} {{ bl.commande.numero }}</div>
                    <div v-if="bl.facture" class="text-xs">{{ d('Facture', 'فاتورة') }}
                        <router-link v-if="aRole()" :to="`/factures/${bl.facture.id}`" class="lien">{{ bl.facture.numero }}</router-link><span v-else>{{ bl.facture.numero }}</span></div>
                    <div class="no-print mt-1"><StatutBadge :statut="bl.statut" /></div>
                </div>
            </div>
            <div class="border-b py-3 text-sm">
                <div class="font-bold">{{ d('Client', 'الزبون') }} : {{ bl.client.nom }} ({{ bl.client.code }})</div>
                <div>{{ bl.client.adresse }} {{ bl.client.wilaya }} · {{ bl.client.telephone }}</div>
                <div class="text-xs"><span v-if="bl.client.rc">RC {{ bl.client.rc }} · </span><span v-if="bl.client.nif">NIF {{ bl.client.nif }}</span></div>
            </div>
            <!-- Sur téléphone : lot et prix unitaire passent sous la désignation, pour tenir dans l'écran -->
            <table class="table mt-2">
                <thead><tr><th>{{ d('Désignation', 'التعيين') }}</th><th class="hidden sm:table-cell print:table-cell">{{ d('Lot', 'اللوط') }}</th><th class="text-center">{{ d('Qté', 'الكمية') }}</th><th class="hidden sm:table-cell print:table-cell">{{ d('P.U. TTC', 'السعر') }}</th><th class="text-end">{{ d('Montant', 'المبلغ') }}</th></tr></thead>
                <tbody>
                    <tr v-for="l in bl.lignes" :key="l.id">
                        <td class="whitespace-normal">{{ designation(l) }}
                            <div class="font-mono text-xs text-slate-500 sm:hidden print:hidden">{{ l.lot.numero }}<span v-if="l.lot.dlu"> · DLU {{ fmt.date(l.lot.dlu) }}</span></div>
                            <div class="text-xs text-slate-500 sm:hidden print:hidden">{{ fmt.da(l.prix_unitaire_ttc) }}<span v-if="Number(l.remise_pct)"> −{{ Number(l.remise_pct) }}%</span></div></td>
                        <td class="hidden font-mono text-xs sm:table-cell print:table-cell">{{ l.lot.numero }}<div v-if="l.lot.dlu" class="text-slate-500">DLU {{ fmt.date(l.lot.dlu) }}</div></td>
                        <td class="text-center">{{ l.quantite }}<div v-if="texteColis(l.quantite, l.colisage)" class="text-xs whitespace-nowrap text-slate-500">{{ texteColis(l.quantite, l.colisage, langueDoc === 'ar') }}</div></td>
                        <td class="hidden sm:table-cell print:table-cell">{{ fmt.da(l.prix_unitaire_ttc) }}<span v-if="Number(l.remise_pct)" class="text-xs"> −{{ Number(l.remise_pct) }}%</span></td>
                        <td class="text-end whitespace-nowrap">{{ fmt.da(l.montant_ttc) }}</td>
                    </tr>
                </tbody>
            </table>
            <!-- Note 12 : un produit servi par plusieurs lots → son total -->
            <div v-if="parProduit.length" class="border-t px-3 py-2 text-xs text-slate-600">
                <span class="font-semibold">{{ d('Total par produit', 'المجموع حسب المنتج') }} :</span>
                <span v-for="(p, i) in parProduit" :key="p.cle">{{ i ? ' · ' : ' ' }}{{ p.libelle }} = {{ p.quantite }} ({{ p.lots }} {{ d('lots', 'لوطات') }})</span>
            </div>
            <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1 border-t px-3 py-3">
                <span class="flex-1 text-xs text-slate-600">
                    <template v-if="totalBidons">{{ totalBidons }} {{ d('bidons', 'بيدون') }} · {{ fmt.n(totalKg) }} kg</template>
                    <template v-if="totalBidons && totalUnites"> · </template>
                    <template v-if="totalUnites">{{ totalUnites }} {{ d('unités', 'وحدة') }}</template>
                </span>
                <b>{{ d('Total TTC', 'المجموع') }}</b>
                <b class="tabular">{{ fmt.da(bl.total_ttc) }}</b>
            </div>
            <div class="mt-6 grid grid-cols-2 gap-4 text-sm">
                <div>{{ d('Livreur', 'الموزع') }} : {{ bl.livreur?.name }}</div>
                <div class="min-h-20 border-t pt-1">{{ d('Signature et cachet du client', 'توقيع وختم الزبون') }}
                    <img v-if="bl.signature_data" :src="bl.signature_data" :alt="d('Signature du client', 'توقيع الزبون')" class="mt-1 h-20 max-w-full object-contain" />
                    <div v-if="bl.statut === 'livre'" class="text-xs text-emerald-700"><Icone nom="ok" :size="16" /> {{ d('Livré le', 'سُلّم في') }} {{ new Date(bl.livre_le).toLocaleString('fr-FR') }}</div>
                </div>
            </div>
            <PiedSociete />
        </div>
        <div class="no-print text-sm">
            {{ t('Langue') }} :
            <button class="btn-secondary btn-sm" @click="langueDoc = 'fr'">FR</button>
            <button class="btn-secondary btn-sm" @click="langueDoc = 'ar'">عربي</button>
        </div>

        <!-- Confirmation de livraison -->
        <div v-if="livraison" class="fixed inset-0 z-30 flex items-end justify-center bg-black/40 p-3 md:items-center" @click.self="livraison = false">
            <div class="card w-full max-w-md space-y-3">
                <h2 class="h2"><Icone nom="ok" :size="16" /> {{ t('Confirmer la livraison') }} — {{ bl.numero }}</h2>
                <div><label class="label">{{ t('Signature du client') }}</label><SignaturePad v-model="signature" /></div>
                <div v-if="etat.enLigne"><label class="label">{{ t('Photo') }}</label><input type="file" accept="image/*" capture="environment" class="input" @change="photo = $event.target.files[0]" /></div>
                <div class="flex gap-2"><button class="btn-success flex-1" :disabled="envoi" @click="confirmer">{{ t('Valider') }}</button><button class="btn-secondary" @click="livraison = false">{{ t('Annuler') }}</button></div>
            </div>
        </div>
    </div>
    <p v-else>{{ erreur || t('Chargement...') }}</p>
</template>

<script setup>
import { imprimer as imprimerPage } from '../impression';
import { computed, onMounted, ref } from 'vue';
import { aRole, api, auth, get, post } from '../api';
import { fmt, i18n, t } from '../i18n';
import { etat, operation } from '../offline';
import Message from '../components/Message.vue';
import SignaturePad from '../components/SignaturePad.vue';
import StatutBadge from '../components/StatutBadge.vue';
import EnteteSociete from '../components/EnteteSociete.vue';
import PiedSociete from '../components/PiedSociete.vue';
import { majSociete } from '../societe';
import { texteColis } from '../colisage';

const props = defineProps({ id: [String, Number] });
const bl = ref(null);
const erreur = ref('');
const livraison = ref(false);
const signature = ref(null);
const photo = ref(null);
const envoi = ref(false);
const langueDoc = ref(i18n.locale);
const d = (fr, ar) => langueDoc.value === 'ar' ? ar : fr;
// Un article de négoce (rouleau, pinceau…) n'a ni couleur ni poids : il se compte à l'unité.
const estNegoce = (l) => l.article?.nature === 'negoce';
const nomDe = (o) => o ? (langueDoc.value === 'ar' ? (o.nom_ar || o.nom_fr) : o.nom_fr) : null;
function designation(l) {
    const texte = [nomDe(l.article?.produit), nomDe(l.article?.couleur)].filter(Boolean).join(' — ');
    return estNegoce(l) ? texte : `${texte} · ${fmt.n(l.poids_unitaire_kg)} kg`;
}
const parProduit = computed(() => {
    const m = new Map();
    for (const l of bl.value.lignes) {
        const cle = `${l.article_id}-${l.format_id}-${l.poids_unitaire_kg}`;
        const p = m.get(cle) ?? { cle, libelle: designation(l), quantite: 0, lots: 0 };
        p.quantite += l.quantite; p.lots += 1;
        m.set(cle, p);
    }
    return [...m.values()].filter((p) => p.lots > 1);
});
const totalBidons = computed(() => bl.value.lignes.filter((l) => !estNegoce(l)).reduce((s, l) => s + l.quantite, 0));
const totalUnites = computed(() => bl.value.lignes.filter(estNegoce).reduce((s, l) => s + l.quantite, 0));
const totalKg = computed(() => bl.value.lignes.filter((l) => !estNegoce(l)).reduce((s, l) => s + l.quantite * l.poids_unitaire_kg, 0));
const peutLivrer = computed(() => bl.value?.statut === 'prepare' && (aRole('ouvrier') || (auth.user.role === 'livreur' && bl.value.livreur_id === auth.user.id)));

async function charger() {
    try {
        bl.value = await get(`bons-livraison/${props.id}`);
        majSociete(bl.value.societe);
    } catch (e) { erreur.value = e.message; }
}
onMounted(charger);

function imprimer() { imprimerPage(); }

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
