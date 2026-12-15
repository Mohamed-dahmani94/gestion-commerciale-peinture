<template>
    <div v-if="c" class="space-y-4">
        <div class="card">
            <h1 class="h1">{{ c.nom }} <span class="text-sm text-slate-500">{{ c.code }}</span></h1>
            <p class="text-sm"><a v-if="c.telephone" :href="`tel:${c.telephone}`" class="lien"><Icone nom="telephone" :size="16" /> {{ c.telephone }}</a> · {{ c.adresse }} {{ c.wilaya }}</p>
            <ChoixCategorie v-if="c.categorie || estAdmin" class="mt-2" type="client" :tiers="c" @change="(m) => { Object.assign(c, m); telecharger().catch(() => {}); }" />
            <div class="mt-3 flex flex-wrap gap-2">
                <router-link v-if="aRole('commercial')" :to="`/commandes/nouvelle?client=${c.id}`" class="btn-primary btn-sm"><Icone nom="commandes" :size="16" /> {{ t('Nouvelle commande') }}</router-link>
                <router-link :to="`/encaissement?client=${c.id}`" class="btn-secondary btn-sm"><Icone nom="encaissement" :size="16" /> {{ t('Encaisser') }}</router-link>
                <router-link :to="`/retours/nouveau?client=${c.id}`" class="btn-secondary btn-sm">↩️ {{ t('Retour') }}</router-link>
                <router-link v-if="aRole('commercial') && compte" :to="`/clients/${c.id}/releve`" class="btn-secondary btn-sm"><Icone nom="facture" :size="16" /> {{ t('Relevé de compte') }}</router-link>
                <button v-if="aRole('commercial') && etat.enLigne" class="btn-secondary btn-sm" @click="ouvrirEdition"><Icone nom="modifier" :size="16" /> {{ t('Modifier') }}</button>
            </div>
        </div>

        <!-- Note 14 : modifier le client depuis sa fiche. Plafond et commercial : administrateur seulement. -->
        <Fenetre :ouvert="!!edition" :titre="t('Modifier le client')" @fermer="edition = null">
            <form v-if="edition" class="space-y-3" @submit.prevent="enregistrer">
                <div><label class="label">{{ t('Nom') }}</label><input v-model="edition.nom" class="input" required /></div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label">{{ t('Téléphone') }}</label><input v-model="edition.telephone" class="input" type="tel" /></div>
                    <div><label class="label">{{ t('Wilaya') }}</label><input v-model="edition.wilaya" class="input" /></div>
                </div>
                <div><label class="label">{{ t('Adresse') }}</label><input v-model="edition.adresse" class="input" /></div>
                <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <div><label class="label">RC</label><input v-model="edition.rc" class="input" /></div>
                    <div><label class="label">NIF</label><input v-model="edition.nif" class="input" /></div>
                    <div><label class="label">NIS</label><input v-model="edition.nis" class="input" /></div>
                    <div><label class="label">AI</label><input v-model="edition.ai" class="input" /></div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label">{{ t('Plafond de crédit') }} (DA)</label>
                        <input v-model.number="edition.plafond_credit" type="number" min="0" step="100" class="input" :disabled="!estAdmin" />
                        <p v-if="!estAdmin" class="mt-1 text-xs text-slate-500">{{ t('Modifiable par l\'administrateur seulement.') }}</p>
                    </div>
                    <div>
                        <label class="label">{{ t('Commercial') }}</label>
                        <select v-model="edition.commercial_id" class="input" :disabled="!estAdmin">
                            <option :value="null">—</option>
                            <option v-for="u in commerciaux" :key="u.id" :value="u.id">{{ u.name }}</option>
                        </select>
                    </div>
                </div>
                <Message :texte="erreurEdition" />
                <button class="btn-primary w-full" :disabled="envoi">{{ t('Enregistrer') }}</button>
            </form>
        </Fenetre>

        <div v-if="compte" class="card">
            <h2 class="h2 mb-2">{{ t('Situation client') }}</h2>
            <div class="grid grid-cols-2 gap-2 text-sm md:grid-cols-3">
                <div>{{ t('À facturer') }} : <b>{{ fmt.da(compte.resume.total_bl_factures) }}</b></div>
                <div>{{ t('Sans facture') }} : <b>{{ fmt.da(compte.resume.total_bl_non_factures) }}</b></div>
                <div>{{ t('Règlements') }} : <b>{{ fmt.da(compte.resume.total_reglements) }}</b></div>
                <div>{{ t('Avoirs') }} : <b>{{ fmt.da(compte.resume.total_avoirs) }}</b></div>
                <div class="text-base">{{ t('Solde') }} : <b :class="compte.resume.solde > 0 ? 'text-red-700' : 'text-emerald-700'">{{ fmt.da(compte.resume.solde) }}</b></div>
                <div v-if="compte.resume.plafond_credit">{{ t('Plafond') }} : {{ fmt.da(compte.resume.plafond_credit) }}</div>
            </div>
        </div>
        <div v-if="compte" class="grid gap-4 md:grid-cols-2">
            <div class="card">
                <h2 class="h2 mb-2">{{ t('Bons de livraison') }}</h2>
                <div v-for="b in compte.bons_livraison" :key="b.id" class="flex justify-between border-b py-1 text-sm">
                    <router-link :to="`/bl/${b.id}`" class="lien">{{ b.numero }}</router-link><span>{{ fmt.date(b.date) }}</span>
                    <span>{{ b.a_facturer ? 'F' : '' }}</span><span>{{ fmt.da(b.total_ttc) }}</span>
                </div>
            </div>
            <!-- Note 16 : règlements détaillés, chacun avec son reçu imprimable -->
            <div class="card">
                <h2 class="h2 mb-2">{{ t('Règlements') }}</h2>
                <p v-if="!compte.reglements.length" class="text-sm text-slate-400">{{ t('Aucun règlement') }}</p>
                <router-link v-for="r in compte.reglements" :key="r.id" :to="`/reglements/${r.id}`" class="flex items-start gap-3 border-b py-2 text-sm hover:bg-slate-50">
                    <span class="min-w-0 flex-1">
                        <span class="block"><span class="font-mono text-xs">{{ r.numero }}</span> · {{ fmt.date(r.date) }} · {{ t(MODES[r.mode] ?? r.mode) }}</span>
                        <span class="block truncate text-xs text-slate-500">
                            <template v-if="r.mode === 'cheque'">{{ t('Chèque n°') }} <bdi>{{ r.cheque_numero }}</bdi><template v-if="r.cheque_banque"> — {{ r.cheque_banque }}</template><template v-if="r.cheque_echeance"> · {{ t('échéance') }} {{ fmt.date(r.cheque_echeance) }}</template> · </template>
                            {{ t('par') }} {{ r.user?.name }}<template v-if="r.mouvement?.compte"> · {{ r.mouvement.compte.nom }}</template>
                        </span>
                    </span>
                    <span class="tabular whitespace-nowrap font-medium" :class="r.montant < 0 ? 'text-red-700' : ''">{{ fmt.da(r.montant) }}</span>
                    <Icone nom="imprimer" :size="16" class="mt-0.5 text-slate-400" />
                </router-link>
            </div>
        </div>
        <p v-else-if="!etat.enLigne" class="text-sm text-slate-500">{{ t('Hors ligne') }} — {{ t('Solde') }} : {{ c.solde !== undefined ? fmt.da(c.solde) : '—' }}</p>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { aRole, auth, get, put } from '../api';
import { t } from '../i18n';
import { etat, telecharger } from '../offline';
import { client } from '../terrain';
import Fenetre from '../components/Fenetre.vue';
import Message from '../components/Message.vue';
import ChoixCategorie from '../components/ChoixCategorie.vue';

const props = defineProps({ id: [String, Number] });
const c = computed(() => client(props.id));
const compte = ref(null);
const MODES = { especes: 'Espèces', cheque: 'Chèque', virement: 'Virement' };
const estAdmin = computed(() => auth.user.role === 'admin');
const edition = ref(null);
const erreurEdition = ref('');
const envoi = ref(false);
const commerciaux = ref([]);

async function ouvrirEdition() {
    erreurEdition.value = '';
    const champs = ['nom', 'telephone', 'adresse', 'wilaya', 'rc', 'nif', 'nis', 'ai', 'plafond_credit', 'commercial_id'];
    edition.value = Object.fromEntries(champs.map((k) => [k, c.value[k] ?? null]));
    edition.value.plafond_credit = Number(c.value.plafond_credit ?? 0);
    if (!commerciaux.value.length) {
        try { commerciaux.value = await get('utilisateurs/role/commercial'); } catch { /* liste facultative */ }
    }
}

async function enregistrer() {
    erreurEdition.value = '';
    envoi.value = true;
    try {
        const d = { ...edition.value };
        if (!estAdmin.value) { delete d.plafond_credit; delete d.commercial_id; }
        const maj = await put(`clients/${props.id}`, d);
        Object.assign(c.value, maj); // la fiche affichée se met à jour tout de suite
        edition.value = null;
        telecharger().catch(() => {}); // et la copie hors-ligne
    } catch (e) { erreurEdition.value = e.message; } finally { envoi.value = false; }
}

onMounted(async () => {
    if (etat.enLigne && auth.user.droits.voit_credit) {
        try { compte.value = await get(`clients/${props.id}/compte`); } catch (e) { /* hors-ligne */ }
    }
});
</script>
