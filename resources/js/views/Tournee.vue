<template>
    <div class="space-y-3">
        <div class="flex items-center gap-2">
            <h1 class="h1 flex-1">{{ t('Mes livraisons') }}</h1>
            <button class="btn-secondary btn-sm" :disabled="!etat.enLigne" @click="synchroniser"><Icone nom="sync" :size="16" /> </button>
        </div>
        <p class="text-xs text-slate-500">{{ t('Dernière mise à jour') }} : {{ etat.derniereMaj ? new Date(etat.derniereMaj).toLocaleString('fr-FR') : '—' }}</p>

        <div v-for="b in aLivrer" :key="b.id" class="card space-y-2">
            <div class="flex items-start gap-2">
                <div class="flex-1">
                    <div class="font-bold">{{ b.numero }} — {{ client(b.client_id)?.nom }}</div>
                    <div class="text-sm">{{ client(b.client_id)?.adresse }} {{ client(b.client_id)?.wilaya }}</div>
                    <a v-if="client(b.client_id)?.telephone" :href="`tel:${client(b.client_id).telephone}`" class="lien text-sm"><Icone nom="telephone" :size="16" /> {{ client(b.client_id).telephone }}</a>
                </div>
                <div class="text-end text-sm font-semibold">{{ fmt.da(b.total_ttc) }}</div>
            </div>
            <ul class="text-sm">
                <li v-for="l in b.lignes" :key="l.id">{{ l.quantite }} × {{ articleLibelle(article(l.article_id)) }} {{ fmt.n(l.poids_unitaire_kg) }} kg <span class="font-mono text-xs text-slate-500">{{ l.lot?.numero }}</span></li>
            </ul>
            <div v-if="enCours === b.id" class="space-y-2">
                <label class="label">{{ t('Signature du client') }}</label>
                <SignaturePad v-model="signature" />
                <div class="flex gap-2">
                    <button class="btn-success flex-1" @click="confirmer(b)"><Icone nom="ok" :size="16" /> {{ t('Valider') }}</button>
                    <button class="btn-secondary" @click="enCours = null">{{ t('Annuler') }}</button>
                </div>
            </div>
            <div v-else class="flex gap-2">
                <button class="btn-success flex-1" @click="enCours = b.id; signature = null"><Icone nom="ok" :size="16" /> {{ t('Confirmer la livraison') }}</button>
                <router-link :to="`/encaissement?client=${b.client_id}`" class="btn-secondary"><Icone nom="encaissement" :size="16" /> </router-link>
                <router-link :to="`/retours/nouveau?client=${b.client_id}`" class="btn-secondary">↩️</router-link>
            </div>
        </div>
        <p v-if="!aLivrer.length" class="card text-sm text-slate-500">{{ t('Aucun résultat') }}</p>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { t } from '../i18n';
import { chargerCache, etat, operation, synchroniser } from '../offline';
import { client, donnees } from '../terrain';
import SignaturePad from '../components/SignaturePad.vue';

const enCours = ref(null);
const signature = ref(null);
const livresIci = ref(JSON.parse(localStorage.getItem('livres_ici') || '[]'));
const article = (id) => donnees.value.articles.find((a) => a.id === id);
// Un BL confirmé hors-ligne disparaît de la liste tout de suite
const aLivrer = computed(() => donnees.value.bons_livraison.filter((b) => !livresIci.value.includes(b.id)));

onMounted(async () => { await chargerCache(); if (etat.enLigne) synchroniser(); });

async function confirmer(b) {
    try {
        const r = await operation('livraison', { bon_livraison_id: b.id, signature: signature.value, livre_le: new Date().toISOString() });
        livresIci.value.push(b.id);
        localStorage.setItem('livres_ici', JSON.stringify(livresIci.value.slice(-200)));
        enCours.value = null;
        if (r.horsLigne) alert(t('Enregistré hors ligne : sera envoyé au retour du réseau.'));
    } catch (e) { alert(e.message); }
}
</script>
