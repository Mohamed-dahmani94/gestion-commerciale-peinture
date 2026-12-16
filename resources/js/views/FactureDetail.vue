<template>
    <div v-if="f" class="space-y-4">
        <div class="no-print flex flex-wrap gap-2">
            <button class="btn-secondary" @click="imprimer"><Icone nom="imprimer" :size="16" /> {{ t('Imprimer la facture') }}</button>
        </div>

        <!-- Document imprimable -->
        <div class="card print:shadow-none print:ring-0" :dir="langueDoc === 'ar' ? 'rtl' : 'ltr'">
            <div class="flex flex-wrap justify-between gap-3 border-b pb-3">
                <EnteteSociete :langue="langueDoc" />
                <div class="text-end">
                    <div class="text-xl font-bold">{{ d('FACTURE', 'فاتورة') }}</div>
                    <div class="text-lg font-semibold">{{ f.numero }}</div>
                    <div class="text-sm">{{ d('Date', 'التاريخ') }} : {{ fmt.date(f.date) }}</div>
                </div>
            </div>
            <div class="border-b py-3 text-sm">
                <div class="font-bold">{{ d('Client', 'الزبون') }} : {{ f.client.nom }} ({{ f.client.code }})</div>
                <div>{{ f.client.adresse }} {{ f.client.wilaya }} · {{ f.client.telephone }}</div>
                <div class="text-xs"><span v-if="f.client.rc">RC {{ f.client.rc }} · </span><span v-if="f.client.nif">NIF {{ f.client.nif }} · </span><span v-if="f.client.nis">NIS {{ f.client.nis }} · </span><span v-if="f.client.ai">AI {{ f.client.ai }}</span></div>
            </div>
            <table class="table mt-2">
                <thead><tr><th>{{ d('Désignation', 'التعيين') }}</th><th class="text-center">{{ d('Qté', 'الكمية') }}</th><th class="hidden sm:table-cell print:table-cell">{{ d('P.U. TTC', 'السعر') }}</th><th class="text-end">{{ d('Montant HT', 'المبلغ دون رسوم') }}</th></tr></thead>
                <tbody>
                    <template v-for="b in f.bons_livraison" :key="b.id">
                        <tr><td colspan="4" class="bg-slate-50 text-xs font-semibold">{{ d('BL', 'وصل') }} {{ b.numero }} · {{ fmt.date(b.date) }}<template v-if="b.commande"> · {{ d('Commande', 'طلبية') }} {{ b.commande.numero }}</template></td></tr>
                        <tr v-for="l in b.lignes" :key="l.id">
                            <td class="whitespace-normal">{{ designation(l) }}<div class="font-mono text-xs text-slate-500">{{ l.lot?.numero }}</div></td>
                            <td class="text-center">{{ l.quantite }}</td>
                            <td class="hidden sm:table-cell print:table-cell">{{ fmt.da(l.prix_unitaire_ttc) }}<span v-if="Number(l.remise_pct)" class="text-xs"> −{{ Number(l.remise_pct) }}%</span></td>
                            <td class="text-end whitespace-nowrap">{{ fmt.da(l.montant_ht) }}</td>
                        </tr>
                    </template>
                </tbody>
            </table>
            <div class="ms-auto mt-3 max-w-xs space-y-1 border-t px-3 py-3 text-sm">
                <div class="flex justify-between"><span>{{ d('Total HT', 'المجموع دون رسوم') }}</span><span class="tabular">{{ fmt.da(f.total_ht) }}</span></div>
                <div class="flex justify-between"><span>{{ d('TVA', 'الرسم على القيمة المضافة') }} {{ Math.round(Number(f.taux_tva) * 100) }} %</span><span class="tabular">{{ fmt.da(f.total_tva) }}</span></div>
                <div class="flex justify-between text-base font-bold"><span>{{ d('Total TTC', 'المجموع') }}</span><span class="tabular">{{ fmt.da(f.total_ttc) }}</span></div>
            </div>
            <p v-if="f.notes" class="text-sm text-slate-600">{{ f.notes }}</p>
            <PiedSociete />
        </div>
        <div class="no-print text-sm">
            {{ t('Langue') }} :
            <button class="btn-secondary btn-sm" @click="langueDoc = 'fr'">FR</button>
            <button class="btn-secondary btn-sm" @click="langueDoc = 'ar'">عربي</button>
        </div>
    </div>
    <p v-else>{{ erreur || t('Chargement...') }}</p>
</template>

<script setup>
import { imprimer as imprimerPage } from '../impression';
import { onMounted, ref } from 'vue';
import { get } from '../api';
import { fmt, i18n, t } from '../i18n';
import EnteteSociete from '../components/EnteteSociete.vue';
import PiedSociete from '../components/PiedSociete.vue';
import { majSociete } from '../societe';

const props = defineProps({ id: [String, Number] });
const f = ref(null);
const erreur = ref('');
const langueDoc = ref(i18n.locale);
const d = (fr, ar) => langueDoc.value === 'ar' ? ar : fr;
const estNegoce = (l) => l.article?.nature === 'negoce';
const nomDe = (o) => o ? (langueDoc.value === 'ar' ? (o.nom_ar || o.nom_fr) : o.nom_fr) : null;
function designation(l) {
    const texte = [nomDe(l.article?.produit), nomDe(l.article?.couleur)].filter(Boolean).join(' — ');
    return estNegoce(l) ? texte : `${texte} · ${fmt.n(l.poids_unitaire_kg)} kg`;
}
async function charger() {
    try {
        f.value = await get(`factures/${props.id}`);
        majSociete(f.value.societe);
    } catch (e) { erreur.value = e.message; }
}
function imprimer() { imprimerPage(f.value?.numero || 'facture'); }
onMounted(charger);
</script>
