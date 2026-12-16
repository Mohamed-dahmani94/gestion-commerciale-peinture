<template>
    <div v-if="r" class="space-y-4">
        <div class="no-print flex flex-wrap items-center gap-2">
            <router-link to="/receptions" class="btn-secondary"><Icone nom="retour" :size="16" /> {{ t('Réceptions') }}</router-link>
            <button class="btn-secondary" @click="imprimer"><Icone nom="imprimer" :size="16" /> {{ t('Imprimer le bon de réception') }}</button>
            <span class="flex-1"></span>
            {{ t('Langue') }} :
            <button class="btn-secondary btn-sm" @click="langueDoc = 'fr'">FR</button>
            <button class="btn-secondary btn-sm" @click="langueDoc = 'ar'">عربي</button>
        </div>

        <!-- Document imprimable (note 6) -->
        <div class="card print:shadow-none print:ring-0" :dir="langueDoc === 'ar' ? 'rtl' : 'ltr'">
            <div class="flex flex-wrap justify-between gap-3 border-b pb-3">
                <EnteteSociete :langue="langueDoc" />
                <div class="text-end">
                    <div class="text-xl font-bold">{{ d('BON DE RÉCEPTION', 'وصل استلام') }}</div>
                    <div class="text-lg font-semibold">{{ r.numero }}</div>
                    <div class="text-sm">{{ d('Date', 'التاريخ') }} : {{ fmt.date(r.date) }}</div>
                    <div v-if="r.reference_fournisseur" class="text-xs">{{ d('Réf. fournisseur', 'مرجع المورد') }} : {{ r.reference_fournisseur }}</div>
                    <div class="text-xs">{{ d('Dépôt', 'المخزن') }} : {{ r.depot?.code }} {{ r.depot?.nom }}</div>
                </div>
            </div>
            <div class="border-b py-3 text-sm">
                <div class="font-bold">{{ d('Fournisseur', 'المورد') }} : {{ r.fournisseur?.raison_sociale }}<span v-if="r.fournisseur?.code"> ({{ r.fournisseur.code }})</span></div>
                <div>{{ r.fournisseur?.adresse }} <bdi v-if="r.fournisseur?.telephone">· {{ r.fournisseur.telephone }}</bdi></div>
                <div class="text-xs"><span v-if="r.fournisseur?.rc">RC {{ r.fournisseur.rc }} · </span><span v-if="r.fournisseur?.nif">NIF {{ r.fournisseur.nif }}</span></div>
            </div>
            <table class="table mt-2">
                <thead><tr>
                    <th>{{ d('Désignation', 'التعيين') }}</th>
                    <th class="hidden sm:table-cell print:table-cell">{{ d('Lot', 'اللوط') }}</th>
                    <th class="text-center">{{ d('Qté', 'الكمية') }}</th>
                    <th class="hidden sm:table-cell print:table-cell">{{ d('P.U.', 'السعر') }}</th>
                    <th class="text-end">{{ d('Montant', 'المبلغ') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="l in r.lignes" :key="l.id">
                        <td class="whitespace-normal">{{ designation(l) }}
                            <div v-if="l.conditionnement_fournisseur || l.nb_colis" class="text-xs text-slate-500">{{ l.conditionnement_fournisseur }}<span v-if="l.nb_colis"> × {{ l.nb_colis }}</span></div>
                            <div v-if="l.lot" class="font-mono text-xs text-slate-500 sm:hidden print:hidden">{{ l.lot.numero }}</div>
                        </td>
                        <td class="hidden font-mono text-xs sm:table-cell print:table-cell">
                            <template v-if="l.lot">
                                <router-link :to="`/lots/${l.lot_id}`" class="lien">{{ l.lot.numero }}</router-link>
                                <div v-if="l.lot.numero_lot_fournisseur" class="text-slate-500">{{ d('Fourn.', 'المورد') }} {{ l.lot.numero_lot_fournisseur }}</div>
                                <div v-if="l.lot.dlu" class="text-slate-500">DLU {{ fmt.date(l.lot.dlu) }}</div>
                            </template>
                        </td>
                        <td class="text-center whitespace-nowrap">{{ quantite(l) }}</td>
                        <td class="hidden whitespace-nowrap sm:table-cell print:table-cell">{{ l.prix_unitaire != null ? fmt.da(l.prix_unitaire) : '—' }}</td>
                        <td class="text-end whitespace-nowrap">{{ l.prix_unitaire != null ? fmt.da(montant(l)) : '—' }}</td>
                    </tr>
                </tbody>
            </table>
            <div class="border-t px-3 py-3 text-sm">
                <div v-if="ecart" class="flex justify-end gap-4 text-slate-500"><span>{{ d('Valeur calculée', 'القيمة المحسوبة') }}</span><span class="tabular">{{ fmt.da(calcule) }}</span></div>
                <div class="flex justify-end gap-4 text-base"><b>{{ d('Total TTC', 'المجموع') }}</b><b class="tabular">{{ fmt.da(r.montant_ttc) }}</b></div>
            </div>
            <p v-if="r.notes" class="text-sm text-slate-600">{{ r.notes }}</p>
            <div class="mt-6 grid grid-cols-2 gap-4 text-sm">
                <div class="min-h-20 border-t pt-1">{{ d('Réceptionné par', 'استلمه') }} : {{ r.user?.name }}</div>
                <div class="min-h-20 border-t pt-1">{{ d('Visa du livreur / fournisseur', 'توقيع الناقل / المورد') }}</div>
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
import EnteteSociete from '../components/EnteteSociete.vue';
import PiedSociete from '../components/PiedSociete.vue';
import { majSociete } from '../societe';

const props = defineProps({ id: [String, Number] });
const r = ref(null);
const erreur = ref('');
const langueDoc = ref(i18n.locale);
const d = (fr, ar) => langueDoc.value === 'ar' ? ar : fr;
const nomDe = (o) => o ? (langueDoc.value === 'ar' ? (o.nom_ar || o.nom_fr) : o.nom_fr) : null;

function designation(l) {
    if (l.type === 'composant') return l.composant?.nom ?? '';
    const texte = [nomDe(l.article?.produit), nomDe(l.article?.couleur)].filter(Boolean).join(' — ');
    return l.type === 'negoce' && l.format ? `${texte} · ${l.format.libelle}` : texte;
}
function quantite(l) {
    if (l.type === 'vrac') return `${fmt.n(l.quantite_saisie)} ${l.unite}`;
    return `${fmt.n(l.quantite_saisie ?? l.quantite, 0)} ${d('u', 'و')}`;
}
// Montant de la ligne : même calcul que le serveur (quantité saisie × prix)
const montant = (l) => Number(l.quantite_saisie) * Number(l.prix_unitaire || 0);
const calcule = computed(() => r.value.lignes.reduce((s, l) => s + montant(l), 0));
const ecart = computed(() => Math.abs(calcule.value - Number(r.value.montant_ttc)) >= 0.01 && calcule.value > 0);

onMounted(async () => {
    try {
        r.value = await get(`receptions/${props.id}`);
        majSociete(r.value.societe);
    } catch (e) { erreur.value = e.message; }
});
function imprimer() { imprimerPage(); }
</script>
