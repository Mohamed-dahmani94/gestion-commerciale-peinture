<template>
    <div class="space-y-4">
        <!-- Note 17 : relevé de compte d'un client ou d'un fournisseur -->
        <div class="no-print flex flex-wrap items-end gap-2">
            <router-link :to="type === 'client' ? `/clients/${id}` : `/fournisseurs/${id}`" class="btn-secondary h-10"><Icone nom="retour" :size="16" /> {{ t('Retour') }}</router-link>
            <div><label class="label">{{ t('Du') }}</label><input v-model="f.du" type="date" class="input h-10 w-auto" /></div>
            <div><label class="label">{{ t('Au') }}</label><input v-model="f.au" type="date" class="input h-10 w-auto" /></div>
            <div><label class="label">{{ t('Mouvements') }}</label>
                <select v-model="f.nature" class="input h-10 w-auto">
                    <option value="tout">{{ t('Marchandise et argent') }}</option>
                    <option value="marchandise">{{ t('Marchandise seulement') }}</option>
                    <option value="argent">{{ t('Argent seulement') }}</option>
                </select>
            </div>
            <button class="btn-primary h-10" @click="charger"><Icone nom="filtre" :size="16" />{{ t('Appliquer') }}</button>
            <span class="flex-1"></span>
            <button class="btn-secondary h-10" :disabled="!r" @click="exporter"><Icone nom="telecharger" :size="16" />CSV</button>
            <button class="btn-secondary h-10" :disabled="!r" @click="imprimer"><Icone nom="imprimer" :size="16" />{{ t('Imprimer') }}</button>
            <button class="btn-secondary btn-sm" @click="langueDoc = langueDoc === 'ar' ? 'fr' : 'ar'">{{ langueDoc === 'ar' ? 'FR' : 'عربي' }}</button>
        </div>
        <Message :texte="erreur" />

        <div v-if="r" class="card print:shadow-none print:ring-0" :dir="langueDoc === 'ar' ? 'rtl' : 'ltr'">
            <div class="flex flex-wrap justify-between gap-3 border-b pb-3">
                <EnteteSociete :langue="langueDoc" />
                <div class="text-end">
                    <div class="text-xl font-bold">{{ d('RELEVÉ DE COMPTE', 'كشف حساب') }}</div>
                    <div class="text-sm">{{ type === 'client' ? d('Client', 'الزبون') : d('Fournisseur', 'المورد') }}</div>
                    <div class="text-sm">{{ d('Période', 'الفترة') }} : {{ r.du ? fmt.date(r.du) : d('début', 'البداية') }} → {{ r.au ? fmt.date(r.au) : fmt.date(aujourdhui) }}</div>
                    <div v-if="r.nature !== 'tout'" class="text-xs">{{ r.nature === 'argent' ? d('Mouvements d\'argent seulement', 'الحركات المالية فقط') : d('Mouvements de marchandise seulement', 'حركات السلع فقط') }}</div>
                </div>
            </div>
            <div class="border-b py-3 text-sm">
                <div class="font-bold">{{ r.tiers.nom }} ({{ r.tiers.code }})</div>
                <div>{{ r.tiers.adresse }} {{ r.tiers.wilaya }} <bdi v-if="r.tiers.telephone">· {{ r.tiers.telephone }}</bdi></div>
            </div>
            <div class="overflow-x-auto">
            <table class="table mt-2">
                <thead><tr>
                    <th>{{ d('Date', 'التاريخ') }}</th><th>{{ d('Pièce', 'الوثيقة') }}</th><th>{{ d('Libellé', 'البيان') }}</th>
                    <th class="text-end">{{ colPlus }}</th><th class="text-end">{{ colMoins }}</th><th class="text-end">{{ d('Solde', 'الرصيد') }}</th>
                </tr></thead>
                <tbody>
                    <tr class="bg-slate-50 font-medium">
                        <td colspan="5">{{ d('Solde d\'ouverture', 'الرصيد الافتتاحي') }}</td>
                        <td class="text-end tabular whitespace-nowrap">{{ fmt.da(r.ouverture) }}</td>
                    </tr>
                    <tr v-for="l in r.lignes" :key="`${l.type}-${l.id}`">
                        <td class="whitespace-nowrap">{{ fmt.date(l.date) }}</td>
                        <td class="whitespace-nowrap">
                            <router-link v-if="lien(l)" :to="lien(l)" class="lien font-mono text-xs">{{ l.numero }}</router-link>
                            <span v-else class="font-mono text-xs">{{ l.numero }}</span>
                        </td>
                        <td class="min-w-40 whitespace-normal">{{ libelle(l) }}</td>
                        <td class="text-end tabular whitespace-nowrap">{{ l.debit ? fmt.da(l.debit) : '' }}</td>
                        <td class="text-end tabular whitespace-nowrap">{{ l.credit ? fmt.da(l.credit) : '' }}</td>
                        <td class="text-end tabular whitespace-nowrap">{{ fmt.da(l.solde) }}</td>
                    </tr>
                    <tr v-if="!r.lignes.length"><td colspan="6" class="py-6 text-center text-slate-400">{{ d('Aucun mouvement sur la période', 'لا توجد حركات في هذه الفترة') }}</td></tr>
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td colspan="3">{{ d('Totaux de la période', 'مجاميع الفترة') }}</td>
                        <td class="text-end tabular whitespace-nowrap">{{ fmt.da(r.totaux.debit) }}</td>
                        <td class="text-end tabular whitespace-nowrap">{{ fmt.da(r.totaux.credit) }}</td>
                        <td></td>
                    </tr>
                    <tr class="text-base font-bold">
                        <td colspan="5">{{ d('Solde de clôture', 'الرصيد الختامي') }}</td>
                        <td class="text-end tabular whitespace-nowrap">{{ fmt.da(r.cloture) }}</td>
                    </tr>
                </tfoot>
            </table>
            </div>
            <p class="mt-2 text-xs text-slate-500">{{ sensSolde }}</p>
            <PiedSociete />
        </div>
        <p v-else-if="!erreur">{{ t('Chargement...') }}</p>
    </div>
</template>

<script setup>
import { imprimer as imprimerPage } from '../impression';
import { computed, onMounted, reactive, ref } from 'vue';
import { get } from '../api';
import { fmt, i18n, t } from '../i18n';
import { telechargerCsv } from '../csv';
import Message from '../components/Message.vue';
import EnteteSociete from '../components/EnteteSociete.vue';
import PiedSociete from '../components/PiedSociete.vue';
import { majSociete } from '../societe';

const props = defineProps({ id: [String, Number], type: { type: String, default: 'client' } });
const r = ref(null);
const erreur = ref('');
const langueDoc = ref(i18n.locale);
const d = (fr, ar) => langueDoc.value === 'ar' ? ar : fr;
const aujourdhui = new Date().toISOString().slice(0, 10);
const debutAnnee = `${aujourdhui.slice(0, 4)}-01-01`;
const f = reactive({ du: debutAnnee, au: aujourdhui, nature: 'tout' });

// Client : débit = il nous doit plus (livraison) ; crédit = il a payé ou rendu. Fournisseur : achats / paiements.
const colPlus = computed(() => props.type === 'client' ? d('Débit', 'مدين') : d('Achats', 'المشتريات'));
const colMoins = computed(() => props.type === 'client' ? d('Crédit', 'دائن') : d('Payé', 'المدفوع'));
const sensSolde = computed(() => props.type === 'client'
    ? d('Solde positif : montant dû par le client. Négatif : avance du client.', 'رصيد موجب: مبلغ مستحق على الزبون. سالب: تسبيق من الزبون.')
    : d('Solde positif : montant dû au fournisseur. Négatif : avance versée.', 'رصيد موجب: مبلغ مستحق للمورد. سالب: تسبيق مدفوع.'));

const LIB_AR = { bl: 'تسليم', retour: 'إرجاع (أفوار)', reglement: 'تسديد', reception: 'استلام', paiement: 'دفع' };
const libelle = (l) => langueDoc.value === 'ar' ? LIB_AR[l.type] ?? l.libelle : l.libelle;
const LIENS = { bl: '/bl/', retour: '/retours/', reglement: '/reglements/', reception: '/receptions/' };
const lien = (l) => LIENS[l.type] ? LIENS[l.type] + l.id : null;

async function charger() {
    erreur.value = '';
    try {
        const url = props.type === 'client' ? `clients/${props.id}/releve` : `fournisseurs/${props.id}/releve`;
        r.value = await get(url, { du: f.du || undefined, au: f.au || undefined, nature: f.nature });
        majSociete(r.value.societe);
    } catch (e) { erreur.value = e.message; }
}
function exporter() {
    const lignes = [[r.value.du ?? '', '', t('Solde d\'ouverture'), '', '', r.value.ouverture],
        ...r.value.lignes.map((l) => [l.date, l.numero, l.libelle, l.debit || '', l.credit || '', l.solde]),
        [r.value.au ?? aujourdhui, '', t('Solde de clôture'), r.value.totaux.debit, r.value.totaux.credit, r.value.cloture]];
    telechargerCsv(`releve-${r.value.tiers.code}`, [t('Date'), t('Pièce'), t('Libellé'), colPlus.value, colMoins.value, t('Solde')], lignes);
}
const imprimer = () => imprimerPage();
onMounted(charger);
</script>
