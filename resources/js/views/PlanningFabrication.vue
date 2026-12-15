<template>
    <div class="space-y-4">
        <!-- Note 7 : programme de fabrication de la semaine ou du mois -->
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="h1 flex-1">{{ t('Programme de fabrication') }}</h1>
            <button class="btn-secondary btn-sm no-print" @click="imprimer"><Icone nom="imprimer" :size="16" />{{ t('Imprimer') }}</button>
            <button class="btn-primary no-print" @click="nouveau()"><Icone nom="plus" :size="18" />{{ t('Programmer') }}</button>
        </div>

        <div class="no-print flex flex-wrap items-center gap-2">
            <div class="onglets">
                <button :class="vue === 'semaine' && 'actif'" @click="vue = 'semaine'; charger()">{{ t('Semaine') }}</button>
                <button :class="vue === 'mois' && 'actif'" @click="vue = 'mois'; charger()">{{ t('Mois') }}</button>
            </div>
            <button class="btn-icon" :title="t('Précédent')" @click="deplacer(-1)"><Icone nom="precedent" :size="18" class="rtl:rotate-180" /></button>
            <button class="btn-secondary btn-sm" @click="reference = new Date(); charger()">{{ t('Aujourd\'hui') }}</button>
            <button class="btn-icon" :title="t('Suivant')" @click="deplacer(1)"><Icone nom="suivant" :size="18" class="rtl:rotate-180" /></button>
            <span class="text-sm font-medium text-slate-700">{{ titrePeriode }}</span>
        </div>
        <Message :texte="erreur" />

        <!-- Semaine : une colonne par jour (une liste sur téléphone) -->
        <div v-if="vue === 'semaine'" class="grid gap-2 md:grid-cols-7">
            <div v-for="j in jours" :key="j.iso" class="card min-h-28 p-2 md:p-2" :class="j.iso === aujourdhui && 'ring-2 ring-brand-400'">
                <div class="mb-1 text-xs font-semibold text-slate-500">{{ j.libelle }}</div>
                <button v-for="p in parJour[j.iso] ?? []" :key="p.id" class="mb-1.5 block w-full rounded-lg p-2 text-start text-xs ring-1" :class="TEINTE[p.statut]" @click="ouvrir(p)">
                    <span class="block font-semibold">{{ articleLibelle(p.article) }}</span>
                    <span class="tabular">{{ fmt.n(p.quantite_kg, 0) }} kg</span> · {{ t(STATUTS[p.statut]) }}
                    <span v-if="p.manques?.length" class="mt-0.5 block font-semibold text-red-700"><Icone nom="alerte" :size="12" /> {{ t('Matière manquante') }}</span>
                </button>
            </div>
        </div>

        <!-- Mois : calendrier -->
        <div v-else class="card overflow-x-auto p-2 md:p-3">
            <div class="grid min-w-[42rem] grid-cols-7 gap-1 text-xs">
                <div v-for="n in NOMS_JOURS" :key="n" class="px-1 pb-1 font-semibold text-slate-500">{{ t(n) }}</div>
                <div v-for="j in jours" :key="j.iso" class="min-h-20 rounded-lg p-1 ring-1 ring-slate-100" :class="[j.horsMois && 'bg-slate-50 text-slate-400', j.iso === aujourdhui && 'ring-2 ring-brand-400']">
                    <div class="mb-0.5 text-end">{{ j.jour }}</div>
                    <button v-for="p in parJour[j.iso] ?? []" :key="p.id" class="mb-0.5 block w-full truncate rounded px-1 py-0.5 text-start ring-1" :class="TEINTE[p.statut]" @click="ouvrir(p)">
                        <Icone v-if="p.manques?.length" nom="alerte" :size="11" class="text-red-700" /> {{ articleLibelle(p.article) }} · {{ fmt.n(p.quantite_kg, 0) }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Besoins en matières des fabrications à faire, comparés au stock -->
        <section class="card overflow-x-auto">
            <h2 class="h2 mb-1">{{ t('Besoins en matières') }}</h2>
            <p class="muted mb-3">{{ t('Fabrications prévues ou en cours jusqu\'à la fin de la période, retards compris.') }}</p>
            <p v-if="!besoins.length" class="text-sm text-slate-400">{{ t('Aucun besoin : pas de fabrication programmée avec recette.') }}</p>
            <table v-else class="table">
                <thead><tr><th>{{ t('Matière') }}</th><th class="text-end">{{ t('Besoin') }}</th><th class="text-end">{{ t('En stock') }}</th><th class="text-end">{{ t('Manque') }}</th></tr></thead>
                <tbody>
                    <tr v-for="b in besoins" :key="b.article?.id" :class="b.manque_kg > 0 && 'bg-red-50'">
                        <td>{{ articleLibelle(b.article) }}</td>
                        <td class="text-end tabular">{{ fmt.n(b.besoin_kg, 1) }} kg</td>
                        <td class="text-end tabular">{{ fmt.n(b.disponible_kg, 1) }} kg</td>
                        <td class="text-end tabular font-semibold" :class="b.manque_kg > 0 ? 'text-red-700' : 'text-emerald-700'">{{ b.manque_kg > 0 ? fmt.n(b.manque_kg, 1) + ' kg' : t('OK') }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <Fenetre :ouvert="!!edition" :titre="edition?.id ? `${edition.numero} — ${t(STATUTS[edition.statut])}` : t('Programmer une fabrication')" @fermer="edition = null">
            <form v-if="edition" class="space-y-3" @submit.prevent="enregistrer">
                <div>
                    <label class="label">{{ t('Produit fini') }}</label>
                    <select v-model="edition.article_id" class="input" required :disabled="figee" @change="edition.recette_id = recettesDe(edition.article_id)[0]?.id ?? null">
                        <option v-for="a in finis" :key="a.id" :value="a.id">{{ articleLibelle(a) }} ({{ a.reference }})</option>
                    </select>
                </div>
                <div>
                    <label class="label">{{ t('Recette') }}</label>
                    <select v-model="edition.recette_id" class="input" :disabled="figee">
                        <option :value="null">{{ t('Sans recette') }}</option>
                        <option v-for="r in recettesDe(edition.article_id)" :key="r.id" :value="r.id">{{ r.nom }}</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label">{{ t('Date prévue') }}</label><input v-model="edition.date_prevue" type="date" class="input" required :disabled="figee" /></div>
                    <div><label class="label">{{ t('Quantité (kg)') }}</label><input v-model.number="edition.quantite_kg" type="number" min="0.001" step="0.001" class="input" required :disabled="figee" /></div>
                </div>
                <div><label class="label">{{ t('Notes') }}</label><textarea v-model="edition.notes" class="input" rows="2" :disabled="figee"></textarea></div>

                <div v-if="edition.manques?.length" class="rounded-xl bg-red-50 p-3 text-sm text-red-800">
                    <b><Icone nom="alerte" :size="14" /> {{ t('Matières manquantes à cette date') }}</b>
                    <div v-for="m in edition.manques" :key="m.article_id">{{ articleLibelle(m.article) }} : {{ fmt.n(m.manque_kg, 1) }} kg</div>
                </div>
                <p v-if="edition.fabrication" class="text-sm">{{ t('Fabrication') }} :
                    <router-link to="/fabrications" class="lien font-mono">{{ edition.fabrication.numero }}</router-link>
                    ({{ fmt.n(edition.fabrication.quantite_produite_kg, 0) }} kg)</p>
                <Message :texte="erreurEdition" />

                <div v-if="!figee" class="flex flex-wrap gap-2">
                    <button class="btn-primary flex-1" :disabled="envoi">{{ t('Enregistrer') }}</button>
                    <template v-if="edition.id">
                        <button v-if="edition.statut === 'prevue'" type="button" class="btn-secondary" :disabled="envoi" @click="changerStatut('en_cours')">{{ t('Démarrer') }}</button>
                        <button type="button" class="btn-danger" :disabled="envoi" @click="changerStatut('annulee')">{{ t('Annuler') }}</button>
                    </template>
                </div>
                <button v-if="edition.id && !figee" type="button" class="btn-success w-full" @click="lancer(edition)"><Icone nom="fabrication" :size="18" />{{ t('Lancer la fabrication') }}</button>
            </form>
        </Fenetre>
    </div>
</template>

<script setup>
import { imprimer as imprimerPage } from '../impression';
import { computed, onMounted, ref as vref } from 'vue';
import { useRouter } from 'vue-router';
import { get, post, put } from '../api';
import { articleLibelle, fmt, i18n, t } from '../i18n';
import { chargerRef, ref } from '../ref';
import Message from '../components/Message.vue';
import Fenetre from '../components/Fenetre.vue';

const router = useRouter();
const STATUTS = { prevue: 'Prévue', en_cours: 'En cours', terminee: 'Terminée', annulee: 'Annulée' };
const TEINTE = {
    prevue: 'bg-sky-50 ring-sky-200 text-sky-900', en_cours: 'bg-amber-50 ring-amber-200 text-amber-900',
    terminee: 'bg-emerald-50 ring-emerald-200 text-emerald-900', annulee: 'bg-slate-50 ring-slate-200 text-slate-400 line-through',
};
const NOMS_JOURS = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];

const vue = vref(window.innerWidth < 768 ? 'semaine' : 'mois');
const reference = vref(new Date());
const plans = vref([]);
const besoins = vref([]);
const recettes = vref([]);
const erreur = vref('');
const edition = vref(null);
const erreurEdition = vref('');
const envoi = vref(false);

const iso = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const aujourdhui = iso(new Date());
const lundi = (d) => { const x = new Date(d); x.setHours(12, 0, 0, 0); x.setDate(x.getDate() - ((x.getDay() + 6) % 7)); return x; };
const locale = computed(() => (i18n.locale === 'ar' ? 'ar-DZ' : 'fr-FR'));

const jours = computed(() => {
    const r = reference.value;
    let debut; let n;
    if (vue.value === 'semaine') { debut = lundi(r); n = 7; } else {
        debut = lundi(new Date(r.getFullYear(), r.getMonth(), 1));
        const fin = new Date(r.getFullYear(), r.getMonth() + 1, 0);
        n = Math.ceil(((fin - debut) / 86400000 + 1) / 7) * 7;
    }
    return Array.from({ length: n }, (_, i) => {
        const d = new Date(debut); d.setDate(debut.getDate() + i);
        return { iso: iso(d), jour: d.getDate(), horsMois: d.getMonth() !== r.getMonth(), libelle: d.toLocaleDateString(locale.value, { weekday: 'short', day: 'numeric', month: 'short' }) };
    });
});
const titrePeriode = computed(() => (vue.value === 'mois'
    ? reference.value.toLocaleDateString(locale.value, { month: 'long', year: 'numeric' })
    : `${fmt.date(jours.value[0].iso)} → ${fmt.date(jours.value[6].iso)}`));
const parJour = computed(() => plans.value.reduce((m, p) => { const k = String(p.date_prevue).slice(0, 10); (m[k] ??= []).push(p); return m; }, {}));
const finis = computed(() => ref.articles.filter((a) => (a.nature || 'fini') === 'fini'));
const recettesDe = (articleId) => recettes.value.filter((r) => r.article_id === articleId);
const figee = computed(() => ['terminee', 'annulee'].includes(edition.value?.statut));

function deplacer(sens) {
    const d = new Date(reference.value);
    if (vue.value === 'semaine') d.setDate(d.getDate() + 7 * sens); else { d.setDate(1); d.setMonth(d.getMonth() + sens); }
    reference.value = d;
    charger();
}

async function charger() {
    erreur.value = '';
    try {
        const r = await get('plans-fabrication', { du: jours.value[0].iso, au: jours.value.at(-1).iso });
        plans.value = r.plans; besoins.value = r.besoins;
    } catch (e) { erreur.value = e.message; }
}

function nouveau() {
    erreurEdition.value = '';
    const article = finis.value[0]?.id ?? null;
    edition.value = { article_id: article, recette_id: recettesDe(article)[0]?.id ?? null, date_prevue: aujourdhui, quantite_kg: 100, notes: '', statut: 'prevue' };
}
function ouvrir(p) {
    erreurEdition.value = '';
    edition.value = { ...p, date_prevue: String(p.date_prevue).slice(0, 10), quantite_kg: Number(p.quantite_kg) };
}
async function enregistrer() {
    envoi.value = true; erreurEdition.value = '';
    const e = edition.value;
    const data = { article_id: e.article_id, recette_id: e.recette_id, date_prevue: e.date_prevue, quantite_kg: e.quantite_kg, notes: e.notes || null };
    try {
        if (e.id) await put(`plans-fabrication/${e.id}`, data); else await post('plans-fabrication', data);
        edition.value = null;
        charger();
    } catch (x) { erreurEdition.value = x.message; } finally { envoi.value = false; }
}
async function changerStatut(statut) {
    if (statut === 'annulee' && !confirm(t('Annuler cette fabrication programmée ?'))) return;
    envoi.value = true; erreurEdition.value = '';
    try { await put(`plans-fabrication/${edition.value.id}`, { statut }); edition.value = null; charger(); } catch (x) { erreurEdition.value = x.message; } finally { envoi.value = false; }
}
function lancer(p) {
    router.push({ path: '/fabrications/nouvelle', query: { plan: p.id, quantite: p.quantite_kg, ...(p.recette_id ? { recette: p.recette_id } : { article: p.article_id }) } });
}
const imprimer = () => imprimerPage();

onMounted(async () => {
    await chargerRef();
    recettes.value = await get('recettes').catch(() => []);
    charger();
});
</script>
