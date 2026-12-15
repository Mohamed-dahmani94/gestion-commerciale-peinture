<template>
    <!-- Résultat -->
    <div v-if="resultat" class="mx-auto max-w-2xl space-y-4">
        <div class="card text-center">
            <span class="mx-auto mb-3 flex size-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700"><Icone nom="ok" :size="28" /></span>
            <h1 class="h1">{{ resultat.numero }}</h1>
            <p class="muted">{{ articleLibelle(resultat.article) }}</p>
            <div class="mt-4 grid grid-cols-3 gap-2 text-sm">
                <div class="rounded-xl bg-slate-50 p-3"><div class="text-xs text-slate-500">{{ t('Matières utilisées') }}</div><div class="tabular font-semibold">{{ fmt.n(resultat.quantite_consommee_kg) }} kg</div></div>
                <div class="rounded-xl bg-slate-50 p-3"><div class="text-xs text-slate-500">{{ t('Obtenu') }}</div><div class="tabular font-semibold">{{ fmt.n(resultat.quantite_produite_kg) }} kg</div></div>
                <div class="rounded-xl bg-slate-50 p-3"><div class="text-xs text-slate-500">{{ t('Lot créé') }}</div><div class="font-mono font-semibold">{{ resultat.lot?.numero }}</div></div>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <router-link :to="`/conditionnements/nouveau?article=${resultat.article_id}`" class="btn-primary flex-1"><Icone nom="conditionnement" :size="18" />{{ t('Mettre en bidons') }}</router-link>
            <router-link :to="`/lots/${resultat.lot?.id}`" class="btn-secondary flex-1">{{ t('Voir le lot') }}</router-link>
            <button class="btn-secondary flex-1" @click="reinitialiser">+ {{ t('Nouvelle fabrication') }}</button>
        </div>
    </div>

    <form v-else class="space-y-4" @submit.prevent="enregistrer">
        <h1 class="h1">{{ t('Nouvelle fabrication') }}</h1>
        <p v-if="plan" class="rounded-xl bg-brand-50 px-3 py-2 text-sm text-brand-800"><Icone nom="planning" :size="16" /> {{ t('Fabrication programmée : elle sera marquée terminée à l\'enregistrement.') }}</p>

        <!-- 1. Quoi fabriquer -->
        <div class="card space-y-3">
            <h2 class="h2">1. {{ t('Produit à fabriquer') }}</h2>
            <div v-if="recettes.length" class="flex flex-wrap gap-2">
                <button v-for="r in recettes" :key="r.id" type="button" class="chip" :class="f.recette_id === r.id && 'chip-actif'" @click="choisirRecette(r)">
                    <span class="size-3 rounded-sm ring-1 ring-black/10" :style="{ background: r.article?.couleur?.hex || '#e2e8f0' }"></span>{{ r.nom }}
                </button>
                <button type="button" class="chip" :class="f.recette_id === null && sansRecette && 'chip-actif'" @click="choisirSansRecette">{{ t('Sans recette') }}</button>
            </div>
            <p v-else class="text-sm text-slate-500">{{ t('Aucune recette : saisissez les matières à la main.') }}
                <router-link v-if="aRole()" to="/fabrications?onglet=recettes" class="lien">{{ t('Créer une recette') }}</router-link></p>

            <div class="grid gap-3 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <label class="label">{{ t('Produit fini') }}</label>
                    <select v-model="f.article_id" class="input" required :disabled="!!f.recette_id">
                        <option v-for="a in finis" :key="a.id" :value="a.id">{{ articleLibelle(a) }} ({{ a.reference }})</option>
                    </select>
                </div>
                <div><label class="label">{{ t('Date') }}</label><input v-model="f.date" type="date" class="input" required /></div>
            </div>
            <div v-if="f.recette_id" class="flex flex-wrap items-end gap-3">
                <div class="w-44">
                    <label class="label">{{ t('Quantité à produire (kg)') }}</label>
                    <input v-model.number="f.quantite_prevue_kg" type="number" step="0.001" min="0.001" class="input" required @change="calculerBesoins" />
                </div>
                <div class="flex gap-1.5 pb-0.5">
                    <button v-for="q in [100, 250, 500, 1000]" :key="q" type="button" class="chip" :class="f.quantite_prevue_kg === q && 'chip-actif'" @click="f.quantite_prevue_kg = q; calculerBesoins()">{{ q }}</button>
                </div>
            </div>
        </div>

        <!-- 2. Matières -->
        <div v-if="matieresUtilisees.length || sansRecette" class="card space-y-4">
            <div class="flex items-center gap-2">
                <h2 class="h2 flex-1">2. {{ t('Matières premières utilisées') }}</h2>
                <span class="text-sm text-slate-500">{{ t('Total') }} <b class="tabular text-slate-900">{{ fmt.n(totalConsomme) }} kg</b></span>
            </div>
            <div v-for="(m, i) in matieresUtilisees" :key="m.article_id" class="rounded-xl border border-slate-200 p-3">
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <span class="flex-1 font-medium">{{ articleLibelle(m.article) }}</span>
                    <span v-if="m.quantite_kg" class="text-sm text-slate-500">{{ t('Prévu') }} : <b class="tabular">{{ fmt.n(m.quantite_kg) }} kg</b></span>
                    <span class="badge" :class="ecart(m) > 0.0005 ? 'bg-amber-50 text-amber-800' : (ecart(m) < -0.0005 ? 'bg-sky-50 text-sky-800' : 'bg-emerald-50 text-emerald-700')">
                        {{ t('Pris') }} {{ fmt.n(pris(m)) }} kg
                    </span>
                    <button v-if="!f.recette_id" type="button" class="btn-icon" @click="matieresUtilisees.splice(i, 1)"><Icone nom="fermer" :size="16" /></button>
                </div>
                <p v-if="m.manque_kg > 0" class="mb-2 text-sm text-red-700"><Icone nom="alerte" :size="14" /> {{ t('Stock insuffisant') }} : {{ t('il manque') }} {{ fmt.n(m.manque_kg) }} kg</p>
                <p v-if="!m.lots.length" class="text-sm text-slate-500">{{ t('Aucun lot disponible en stock.') }}</p>
                <div v-for="l in m.lots" :key="l.lot_id + '-' + l.emplacement_id" class="flex flex-wrap items-center gap-2 border-t border-slate-100 py-2 first:border-0">
                    <div class="min-w-40 flex-1 text-sm">
                        <router-link :to="`/lots/${l.lot_id}`" class="lien font-mono">{{ l.lot }}</router-link>
                        <span v-if="l.numero_lot_fournisseur" class="text-slate-500"> · {{ l.numero_lot_fournisseur }}</span>
                        <div class="text-xs text-slate-500">{{ l.emplacement }} · {{ t('DLU') }} {{ fmt.date(l.dlu) || '—' }} · {{ t('Stock') }} {{ fmt.n(l.stock) }} kg</div>
                    </div>
                    <input v-model.number="l.pris" type="number" step="0.001" min="0" :max="l.stock" class="input w-28 text-end" placeholder="kg" />
                </div>
            </div>
            <div v-if="!f.recette_id" class="flex gap-2">
                <select v-model="ajoutMatiere" class="input flex-1">
                    <option :value="null">{{ t('Ajouter une matière') }}...</option>
                    <option v-for="a in matieresRestantes" :key="a.id" :value="a.id">{{ articleLibelle(a) }}</option>
                </select>
                <button type="button" class="btn-secondary" :disabled="!ajoutMatiere" @click="ajouterMatiere">{{ t('Ajouter') }}</button>
            </div>
        </div>

        <!-- 3. Résultat -->
        <div v-if="f.article_id && (matieresUtilisees.length || sansRecette)" class="card space-y-3">
            <h2 class="h2">3. {{ t('Produit obtenu') }}</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <div><label class="label">{{ t('Quantité obtenue (kg)') }}</label><input v-model.number="f.quantite_produite_kg" type="number" step="0.001" min="0.001" class="input" required /></div>
                <div>
                    <label class="label">{{ t('Emplacement') }}</label>
                    <select v-model="f.emplacement_id" class="input" required>
                        <option v-for="e in emplacementsStockage" :key="e.id" :value="e.id">{{ emplacementLibelle(e) }}</option>
                    </select>
                </div>
                <div><label class="label">{{ t('DLU') }} <span class="text-slate-400">({{ t('sinon la plus proche des matières') }})</span></label><input v-model="f.dlu" type="date" class="input" /></div>
            </div>
            <p v-if="totalConsomme > 0 && f.quantite_produite_kg" class="text-sm" :class="rendement < 97 ? 'text-amber-700' : 'text-slate-600'">
                {{ t('Rendement') }} : <b class="tabular">{{ fmtBrut.n(rendement, 1) }} %</b>
                <template v-if="rendement < 100"> · {{ t('Perte') }} {{ fmt.n(totalConsomme - f.quantite_produite_kg) }} kg</template>
                <template v-else-if="rendement > 100"> · {{ t('Plus que les matières pesées (eau, solvant non suivis ?)') }}</template>
            </p>
            <div><label class="label">{{ t('Notes') }}</label><textarea v-model="f.notes" class="input" rows="2"></textarea></div>
            <Message :texte="erreur" />
            <button class="btn-primary w-full sm:w-auto" :disabled="envoi || totalConsomme <= 0">{{ t('Valider la fabrication') }}</button>
        </div>
    </form>
</template>

<script setup>
import { computed, onMounted, reactive, ref as vref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { aRole, get, post } from '../api';
import { articleLibelle, fmtBrut, t } from '../i18n';
import { chargerRef, emplacementDefaut, emplacementLibelle, ref } from '../ref';
import Message from '../components/Message.vue';

const route = useRoute();
const aujourdhui = () => new Date().toISOString().slice(0, 10);
const f = reactive({ recette_id: null, article_id: null, date: aujourdhui(), quantite_prevue_kg: 100, quantite_produite_kg: null, emplacement_id: null, dlu: '', notes: '' });
const recettes = vref([]);
const sansRecette = vref(false);
const matieresUtilisees = vref([]);
const ajoutMatiere = vref(null);
const erreur = vref('');
const envoi = vref(false);
const resultat = vref(null);
const plan = vref(null);

const finis = computed(() => ref.articles.filter((a) => a.nature === 'fini'));
const matieresRestantes = computed(() => ref.articles.filter((a) => a.nature === 'matiere' && !matieresUtilisees.value.some((m) => m.article_id === a.id)));
const emplacementsStockage = computed(() => ref.emplacements.filter((e) => e.type === 'stockage'));
const pris = (m) => m.lots.reduce((s, l) => s + Number(l.pris || 0), 0);
const ecart = (m) => m.quantite_kg ? m.quantite_kg - pris(m) : 0;
const totalConsomme = computed(() => Math.round(matieresUtilisees.value.reduce((s, m) => s + pris(m), 0) * 1000) / 1000);
const rendement = computed(() => totalConsomme.value > 0 ? 100 * Number(f.quantite_produite_kg || 0) / totalConsomme.value : 0);

// Note 2 : le produit fabriqué va à son emplacement fixe (proposé, modifiable)
watch(() => f.article_id, (id) => { const e = emplacementDefaut(id, null); if (e) f.emplacement_id = e; });

function choisirRecette(r) {
    sansRecette.value = false;
    f.recette_id = r.id;
    f.article_id = r.article_id;
    calculerBesoins();
}

function choisirSansRecette() {
    sansRecette.value = true;
    f.recette_id = null;
    matieresUtilisees.value = [];
}

async function calculerBesoins() {
    if (!f.recette_id || !(f.quantite_prevue_kg > 0)) return;
    const b = await get('fabrications/besoins', { recette_id: f.recette_id, quantite_kg: f.quantite_prevue_kg });
    matieresUtilisees.value = b.lignes.map((l) => ({ ...l, lots: l.lots.map((x) => ({ ...x, pris: x.propose || null })) }));
    f.quantite_produite_kg = f.quantite_prevue_kg;
}

async function ajouterMatiere() {
    const a = ref.articles.find((x) => x.id === ajoutMatiere.value);
    const lots = await get('fabrications/lots-matiere', { article_id: a.id });
    matieresUtilisees.value.push({
        article_id: a.id, article: a, quantite_kg: null, manque_kg: 0,
        lots: lots.map((s) => ({ lot_id: s.lot_id, lot: s.numero, numero_lot_fournisseur: s.numero_lot_fournisseur, dlu: s.dlu, emplacement_id: s.emplacement_id, emplacement: `${s.depot_code}/${s.emp_code}`, stock: Number(s.quantite), pris: null })),
    });
    ajoutMatiere.value = null;
}

function reinitialiser() {
    resultat.value = null;
    plan.value = null;
    Object.assign(f, { recette_id: null, article_id: null, date: aujourdhui(), quantite_prevue_kg: 100, quantite_produite_kg: null, dlu: '', notes: '' });
    matieresUtilisees.value = [];
    sansRecette.value = !recettes.value.length;
}

async function enregistrer() {
    erreur.value = '';
    envoi.value = true;
    try {
        resultat.value = await post('fabrications', {
            ...f,
            dlu: f.dlu || null,
            plan_id: plan.value || null,
            quantite_prevue_kg: f.recette_id ? f.quantite_prevue_kg : null,
            consommations: matieresUtilisees.value.flatMap((m) => m.lots.filter((l) => Number(l.pris) > 0).map((l) => ({ lot_id: l.lot_id, emplacement_id: l.emplacement_id, quantite_kg: l.pris }))),
        });
    } catch (e) { erreur.value = e.message; } finally { envoi.value = false; }
}

onMounted(async () => {
    await chargerRef();
    recettes.value = await get('recettes');
    f.emplacement_id = emplacementsStockage.value.find((e) => e.code === 'VRAC')?.id ?? emplacementsStockage.value[0]?.id ?? null;
    // Note 7 : lancée depuis le programme de fabrication
    plan.value = Number(route.query.plan) || null;
    if (Number(route.query.quantite) > 0) f.quantite_prevue_kg = Number(route.query.quantite);
    const r = recettes.value.find((x) => x.id === Number(route.query.recette));
    if (r) choisirRecette(r);
    else if (route.query.article) { choisirSansRecette(); f.article_id = Number(route.query.article); }
    else if (!recettes.value.length) sansRecette.value = true;
});
</script>
