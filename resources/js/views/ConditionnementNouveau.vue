<template>
    <div v-if="resultat" class="space-y-4">
        <div class="card">
            <h1 class="h1">{{ resultat.numero }}</h1>
            <p class="text-sm">{{ t('Total pris') }} {{ fmt.n(resultat.quantite_consommee_kg) }} kg · {{ t('Total conditionné') }} {{ fmt.n(resultat.quantite_conditionnee_kg) }} kg · {{ t('Perte') }} <b>{{ fmt.n(resultat.perte_kg) }} kg</b></p>
        </div>
        <div class="card">
            <table class="table">
                <thead><tr><th>{{ t('Lot') }}</th><th>{{ t('Format') }}</th><th>{{ t('Bidons') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="l in resultat.lots" :key="l.id">
                        <td class="font-semibold">{{ l.numero }}</td><td>{{ l.format?.libelle }} ({{ fmt.n(l.poids_unitaire_kg) }} kg)</td><td>{{ fmt.n(l.quantite_initiale, 0) }}</td>
                        <td><router-link :to="`/lots/${l.id}/etiquettes`" class="btn-primary btn-sm"><Icone nom="lots" :size="16" /> {{ t('Imprimer les étiquettes') }}</router-link></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <button class="btn-secondary" @click="reinitialiser">+ {{ t('Nouveau conditionnement') }}</button>
    </div>

    <form v-else class="space-y-4" @submit.prevent="enregistrer">
        <h1 class="h1">{{ t('Nouveau conditionnement') }}</h1>
        <div class="card grid gap-3 md:grid-cols-3">
            <div class="md:col-span-2">
                <label class="label">{{ t('Article') }}</label>
                <select v-model="f.article_id" class="input" required @change="chargerVrac">
                    <option v-for="a in ref.articles.filter((x) => x.nature !== 'matiere')" :key="a.id" :value="a.id">{{ articleLibelle(a) }} ({{ a.reference }})</option>
                </select>
            </div>
            <div><label class="label">{{ t('Date') }}</label><input v-model="f.date" type="date" class="input" required /></div>
        </div>

        <div v-if="f.article_id" class="card space-y-2">
            <h2 class="h2">1. {{ t('Sources (vrac)') }}</h2>
            <p v-if="!vrac.length" class="text-sm text-amber-800">Aucun vrac disponible pour cet article.</p>
            <div v-for="s in vrac" :key="s.lot_id + '-' + s.emplacement_id" class="flex flex-wrap items-center gap-2 rounded-lg p-2" :class="s.statut === 'bloque' ? 'bg-red-50' : 'bg-slate-50'">
                <div class="min-w-48 flex-1 text-sm">
                    <b>{{ s.lot }}</b> <span v-if="s.type_lot === 'fabrication'" class="badge">{{ t('Fabriqué') }}</span><template v-if="s.numero_lot_fournisseur"> · {{ s.numero_lot_fournisseur }}</template> · {{ s.depot }}/{{ s.emplacement }}
                    <div class="text-xs text-slate-500">{{ t('DLU') }} {{ fmt.date(s.dlu) || '—' }} · {{ t('Stock') }} {{ fmt.n(s.quantite) }} kg <StatutBadge v-if="s.statut === 'bloque'" statut="bloque" /></div>
                </div>
                <button type="button" class="btn-secondary btn-sm" :disabled="s.statut === 'bloque'" @click="s.pris = Number(s.quantite)">Tout</button>
                <input v-model.number="s.pris" type="number" step="0.001" min="0" :max="s.quantite" class="input w-32" :placeholder="t('Prise (kg)')" :disabled="s.statut === 'bloque'" />
            </div>
            <p class="text-sm font-semibold">{{ t('Total pris') }} : {{ fmt.n(totalPris) }} kg</p>
        </div>

        <div v-if="f.article_id" class="card space-y-2">
            <h2 class="h2">2. {{ t('Bidons produits') }}</h2>
            <div v-for="(o, i) in f.sorties" :key="i" class="grid grid-cols-2 gap-2 md:grid-cols-5">
                <select v-model="o.format_id" class="input" required @change="proposer(o)">
                    <option v-for="x in formatsProduit" :key="x.id" :value="x.id">{{ x.libelle }}</option>
                </select>
                <input v-if="estLibre(o)" v-model.number="o.poids_unitaire_kg" type="number" step="0.001" min="0.001" class="input" :placeholder="t('Format libre : poids')" required />
                <span v-else class="self-center text-sm text-slate-500">{{ fmt.n(poids(o)) }} kg</span>
                <input v-model.number="o.quantite" type="number" min="1" class="input" :placeholder="t('Bidons')" required />
                <select v-model="o.emplacement_id" class="input" required>
                    <option v-for="e in emplacementsStockage" :key="e.id" :value="e.id">{{ emplacementLibelle(e) }}</option>
                </select>
                <div class="flex items-center gap-2">
                    <span class="text-sm font-semibold">{{ fmt.n(poids(o) * (o.quantite || 0)) }} kg</span>
                    <button type="button" class="btn-secondary btn-sm" :disabled="f.sorties.length === 1" @click="f.sorties.splice(i, 1)"><Icone nom="fermer" :size="16" /></button>
                </div>
            </div>
            <button type="button" class="btn-secondary btn-sm" @click="ajouterSortie">+ {{ t('Format') }}</button>
            <p class="text-sm font-semibold">{{ t('Total conditionné') }} : {{ fmt.n(totalProduit) }} kg ·
                <span :class="perte < 0 ? 'text-red-700' : ''">{{ t('Perte') }} : {{ fmt.n(perte) }} kg</span></p>
        </div>

        <div v-if="f.article_id"><label class="label">{{ t('Notes') }}</label><textarea v-model="f.notes" class="input" rows="2"></textarea></div>
        <Message :texte="erreur" />
        <button v-if="f.article_id" class="btn-primary w-full md:w-auto" :disabled="envoi || perte < 0 || !totalPris">{{ t('Valider') }}</button>
    </form>
</template>

<script setup>
import { computed, onMounted, reactive, ref as vref } from 'vue';
import { get, post } from '../api';
import { chargerRef, emplacementDefaut, emplacementLibelle, ref } from '../ref';
import { formatsPour } from '../colisage';
import Message from '../components/Message.vue';
import StatutBadge from '../components/StatutBadge.vue';

const aujourdhui = () => new Date().toISOString().slice(0, 10);
const f = reactive({ article_id: null, date: aujourdhui(), notes: '', sorties: [] });
const vrac = vref([]);
const erreur = vref('');
const envoi = vref(false);
const resultat = vref(null);

const emplacementsStockage = computed(() => ref.emplacements.filter((e) => e.type === 'stockage'));
const formatDe = (o) => ref.formats.find((x) => x.id === o.format_id);
const estLibre = (o) => formatDe(o) && formatDe(o).poids_kg === null;
const poids = (o) => estLibre(o) ? Number(o.poids_unitaire_kg || 0) : Number(formatDe(o)?.poids_kg || 0);
const totalPris = computed(() => vrac.value.reduce((s, x) => s + Number(x.pris || 0), 0));
const totalProduit = computed(() => f.sorties.reduce((s, o) => s + poids(o) * Number(o.quantite || 0), 0));
const perte = computed(() => Math.round((totalPris.value - totalProduit.value) * 1000) / 1000);

// Note 9 : formats prévus pour ce produit ; note 2 : emplacement fixe proposé pour chaque format
const formatsProduit = computed(() => formatsPour(ref.articles.find((a) => a.id === f.article_id)?.produit_id, ref.formats));
function proposer(o) {
    const e = emplacementDefaut(f.article_id, o.format_id);
    if (e) o.emplacement_id = e;
}

function ajouterSortie() {
    const fs = formatsProduit.value;
    const o = { format_id: fs.find((x) => x.code === '25KG')?.id ?? fs[0]?.id, quantite: null, poids_unitaire_kg: null, emplacement_id: f.sorties.at(-1)?.emplacement_id ?? emplacementsStockage.value[0]?.id };
    proposer(o);
    f.sorties.push(o);
}

async function chargerVrac() {
    for (const o of f.sorties) {
        if (!formatsProduit.value.some((x) => x.id === o.format_id)) o.format_id = formatsProduit.value[0]?.id ?? null;
        proposer(o);
    }
    const rows = await get('stock', { type: 'fournisseur', article_id: f.article_id });
    // FEFO : la DLU la plus proche en premier
    vrac.value = rows.filter((r) => r.type_emplacement === 'stockage')
        .sort((a, b) => (a.dlu || '9999').localeCompare(b.dlu || '9999'))
        .map((r) => ({ ...r, pris: null }));
}

function reinitialiser() {
    resultat.value = null;
    Object.assign(f, { article_id: null, date: aujourdhui(), notes: '', sorties: [] });
    vrac.value = [];
    ajouterSortie();
}

onMounted(async () => {
    await chargerRef();
    ajouterSortie();
    const article = Number(new URLSearchParams(location.search).get('article'));
    if (article) { f.article_id = article; chargerVrac(); }
});

async function enregistrer() {
    erreur.value = '';
    envoi.value = true;
    try {
        resultat.value = await post('conditionnements', {
            ...f,
            sources: vrac.value.filter((s) => Number(s.pris) > 0).map((s) => ({ lot_id: s.lot_id, emplacement_id: s.emplacement_id, quantite_kg: s.pris })),
            sorties: f.sorties.map((o) => ({ ...o, poids_unitaire_kg: estLibre(o) ? o.poids_unitaire_kg : null })),
        });
    } catch (e) { erreur.value = e.message; } finally { envoi.value = false; }
}
</script>
