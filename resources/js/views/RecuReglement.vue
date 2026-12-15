<template>
    <div v-if="r" class="space-y-4">
        <div class="no-print flex flex-wrap items-center gap-2">
            <router-link :to="`/clients/${r.client_id}`" class="btn-secondary"><Icone nom="retour" :size="16" /> {{ r.client?.nom }}</router-link>
            <button class="btn-secondary" @click="imprimer"><Icone nom="imprimer" :size="16" /> {{ t('Imprimer le reçu') }}</button>
            <span class="flex-1"></span>
            {{ t('Langue') }} :
            <button class="btn-secondary btn-sm" @click="langueDoc = 'fr'">FR</button>
            <button class="btn-secondary btn-sm" @click="langueDoc = 'ar'">عربي</button>
        </div>

        <!-- Note 16 : reçu d'encaissement imprimable -->
        <div class="card mx-auto max-w-2xl print:max-w-none print:shadow-none print:ring-0" :dir="langueDoc === 'ar' ? 'rtl' : 'ltr'">
            <div class="flex flex-wrap justify-between gap-3 border-b pb-3">
                <EnteteSociete :langue="langueDoc" />
                <div class="text-end">
                    <div class="text-xl font-bold">{{ rembourse ? d('REÇU DE REMBOURSEMENT', 'وصل تسديد للزبون') : d('REÇU D\'ENCAISSEMENT', 'وصل استلام مبلغ') }}</div>
                    <div class="text-lg font-semibold">{{ r.numero }}</div>
                    <div class="text-sm">{{ d('Date', 'التاريخ') }} : {{ fmt.date(r.date) }}</div>
                </div>
            </div>

            <div class="space-y-3 py-4 text-sm">
                <p>{{ rembourse ? d('Remboursé à', 'سُدّد إلى') : d('Reçu de', 'استلمنا من') }} : <b>{{ r.client?.nom }}</b> ({{ r.client?.code }})
                    <span v-if="r.client?.adresse || r.client?.wilaya" class="text-slate-600"> — {{ r.client?.adresse }} {{ r.client?.wilaya }}</span></p>
                <div class="rounded-xl border-2 border-slate-300 p-3 text-center">
                    <div class="tabular text-2xl font-bold">{{ fmt.da(Math.abs(r.montant)) }}</div>
                    <div v-if="langueDoc === 'fr'" class="mt-1 italic">{{ montantEnLettres(r.montant) }}</div>
                </div>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                    <dt class="text-slate-500">{{ d('Mode', 'طريقة الدفع') }}</dt><dd>{{ d(MODES[r.mode]?.[0] ?? r.mode, MODES[r.mode]?.[1] ?? r.mode) }}</dd>
                    <template v-if="r.mode === 'cheque'">
                        <dt class="text-slate-500">{{ d('Chèque n°', 'رقم الصك') }}</dt><dd><bdi>{{ r.cheque_numero }}</bdi></dd>
                        <template v-if="r.cheque_banque"><dt class="text-slate-500">{{ d('Banque', 'البنك') }}</dt><dd>{{ r.cheque_banque }}</dd></template>
                        <template v-if="r.cheque_echeance"><dt class="text-slate-500">{{ d('Échéance', 'تاريخ الاستحقاق') }}</dt><dd>{{ fmt.date(r.cheque_echeance) }}</dd></template>
                    </template>
                    <template v-if="r.mouvement?.compte"><dt class="text-slate-500">{{ d('Versé en', 'أودع في') }}</dt><dd>{{ langueDoc === 'ar' ? (r.mouvement.compte.nom_ar || r.mouvement.compte.nom) : r.mouvement.compte.nom }}</dd></template>
                    <dt class="text-slate-500">{{ d('Encaissé par', 'استلمه') }}</dt><dd>{{ r.user?.name }}</dd>
                    <template v-if="r.notes"><dt class="text-slate-500">{{ d('Note', 'ملاحظة') }}</dt><dd>{{ r.notes }}</dd></template>
                    <template v-if="r.solde_apres !== null && r.solde_apres !== undefined">
                        <dt class="text-slate-500">{{ d('Solde restant dû', 'الرصيد المتبقي') }}</dt>
                        <dd class="font-semibold">{{ r.solde_apres < 0 ? `${fmt.da(-r.solde_apres)} (${d('avance', 'تسبيق')})` : fmt.da(r.solde_apres) }}</dd>
                    </template>
                </dl>
                <p v-if="r.saisie_hors_ligne" class="text-xs text-slate-500">{{ d('Saisi hors ligne', 'سُجّل دون اتصال') }}</p>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-4 text-sm">
                <div class="min-h-20 border-t pt-1">{{ d('Signature du client', 'توقيع الزبون') }}</div>
                <div class="min-h-20 border-t pt-1">{{ d('Signature et cachet', 'التوقيع والختم') }}</div>
            </div>
            <PiedSociete />
        </div>
    </div>
    <p v-else>{{ erreur || t('Chargement...') }}</p>
</template>

<script setup>
import { imprimer as imprimerPage } from '../impression';
import { computed, onMounted, ref } from 'vue';
import { get } from '../api';
import { fmt, i18n, t } from '../i18n';
import { montantEnLettres } from '../lettres';
import EnteteSociete from '../components/EnteteSociete.vue';
import PiedSociete from '../components/PiedSociete.vue';
import { majSociete } from '../societe';

const props = defineProps({ id: [String, Number] });
const r = ref(null);
const erreur = ref('');
const langueDoc = ref(i18n.locale);
const d = (fr, ar) => langueDoc.value === 'ar' ? ar : fr;
const MODES = { especes: ['Espèces', 'نقدا'], cheque: ['Chèque', 'صك'], virement: ['Virement', 'تحويل'] };
const rembourse = computed(() => Number(r.value?.montant) < 0);

onMounted(async () => {
    try {
        r.value = await get(`reglements/${props.id}`);
        majSociete(r.value.societe);
    } catch (e) { erreur.value = e.message; }
});
function imprimer() { imprimerPage(); }
</script>
