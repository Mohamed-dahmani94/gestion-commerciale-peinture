<template>
    <div v-if="c" class="space-y-4">
        <div class="card">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="h1 flex-1">{{ c.numero }} <StatutBadge :statut="c.statut" /></h1>
                <button v-if="aRole() && c.statut === 'en_attente_validation'" class="btn-success btn-sm" @click="action('valider')"><Icone nom="ok" :size="16" /> {{ t('Valider') }}</button>
                <router-link v-if="aRole('ouvrier') && c.statut === 'validee'" :to="`/commandes/${c.id}/preparer`" class="btn-primary btn-sm">{{ t('Préparer') }}</router-link>
                <button v-if="aRole('commercial') && peutSolder" class="btn-secondary btn-sm" :title="t('Le reste de la commande ne sera pas livré.')" @click="action('solder')">{{ t('Solder') }}</button>
                <button v-if="aRole('commercial') && ['validee', 'en_attente_validation'].includes(c.statut) && !peutSolder" class="btn-danger btn-sm" @click="action('annuler')">{{ t('Annuler') }}</button>
            </div>
            <p class="text-sm"><b>{{ c.client.nom }}</b> · {{ c.client.telephone }} · {{ fmt.date(c.date) }} · {{ c.commercial?.name }}</p>
            <p class="text-sm">{{ c.mode_livraison === 'enlevement' ? t('Enlèvement à l\'usine') : t('Livraison') }} · {{ c.a_facturer ? t('À facturer') : t('Sans facture') }}
                <span v-if="c.saisie_hors_ligne" class="badge bg-slate-100"><Icone nom="horsligne" :size="16" /> {{ t('Hors ligne') }}</span></p>
            <p v-if="c.motif_attente" class="text-sm font-semibold text-amber-800"><Icone nom="alerte" :size="16" /> {{ c.motif_attente }}</p>
            <p v-if="c.notes" class="text-sm text-slate-600">{{ c.notes }}</p>
            <Message :texte="erreur" />
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ t('Article') }}</th><th>{{ t('Format') }}</th><th>{{ t('Quantité') }}</th><th>{{ t('Prix') }}</th><th>{{ t('Remise %') }}</th><th class="text-end">{{ t('Total') }}</th></tr></thead>
                <tbody>
                    <tr v-for="l in c.lignes" :key="l.id">
                        <td>{{ articleLibelle(l.article) }}</td><td>{{ l.format.libelle }} <span v-if="!l.format.poids_kg">({{ fmt.n(l.poids_unitaire_kg) }} kg)</span></td>
                        <td>{{ l.quantite }}<div v-if="texteColis(l.quantite, l.colisage)" class="text-xs text-slate-500">{{ texteColis(l.quantite, l.colisage, i18n.locale === 'ar') }}</div></td><td>{{ fmt.da(l.prix_unitaire_ttc) }}<div v-if="l.prix_tarif_ttc != null && Number(l.prix_tarif_ttc) !== Number(l.prix_unitaire_ttc)" class="text-xs text-amber-700">{{ t('tarif') }} {{ fmt.da(l.prix_tarif_ttc) }}</div></td><td>{{ Number(l.remise_pct) || '' }}</td><td class="text-end">{{ fmt.da(l.montant_ttc) }}</td>
                    </tr>
                    <tr><td colspan="5" class="text-end font-bold">{{ t('Total') }} TTC</td><td class="text-end font-bold">{{ fmt.da(c.total_ttc) }}</td></tr>
                </tbody>
            </table>
        </div>
        <p v-if="peutSolder" class="text-sm text-slate-600"><Icone nom="alerte" :size="16" /> {{ t('Commande servie en partie : soldez-la si le reste ne sera pas livré.') }}</p>
        <div v-if="c.bons_livraison.length" class="card">
            <h2 class="h2 mb-2">{{ t('Bons de livraison') }}</h2>
            <div v-for="b in c.bons_livraison" :key="b.id" class="text-sm">
                <router-link :to="`/bl/${b.id}`" class="lien">{{ b.numero }}</router-link> · {{ fmt.date(b.date) }} <StatutBadge :statut="b.statut" />
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { aRole, get, post } from '../api';
import { i18n, t } from '../i18n';
import { texteColis } from '../colisage';
import Message from '../components/Message.vue';
import StatutBadge from '../components/StatutBadge.vue';

const props = defineProps({ id: [String, Number] });
const c = ref(null);
const erreur = ref('');
async function charger() { c.value = await get(`commandes/${props.id}`); }
const peutSolder = computed(() => c.value?.statut === 'validee' && c.value.bons_livraison.some((b) => b.statut !== 'annule'));
const libAction = { valider: 'Valider', annuler: 'Annuler', solder: 'Solder' };
async function action(a) {
    if (!confirm(t(libAction[a]) + ' ?')) return;
    try { await post(`commandes/${props.id}/${a}`); charger(); } catch (e) { erreur.value = e.message; }
}
onMounted(charger);
</script>
