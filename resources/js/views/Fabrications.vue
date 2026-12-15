<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <div class="min-w-0 flex-1">
                <h1 class="h1">{{ t('Fabrication') }}</h1>
                <p class="muted">{{ t('Transformer les matières premières en produit fini') }}</p>
            </div>
            <button v-if="aRole() && onglet === 'recettes'" class="btn-secondary" @click="editer(null)"><Icone nom="plus" :size="18" />{{ t('Nouvelle recette') }}</button>
            <router-link to="/fabrications/planning" class="btn-secondary"><Icone nom="planning" :size="18" />{{ t('Programme') }}</router-link>
            <router-link to="/fabrications/nouvelle" class="btn-primary"><Icone nom="fabrication" :size="18" />{{ t('Nouvelle fabrication') }}</router-link>
        </div>

        <div class="onglets max-w-md">
            <button type="button" :class="onglet === 'of' && 'actif'" @click="onglet = 'of'">{{ t('Ordres de fabrication') }}</button>
            <button type="button" :class="onglet === 'recettes' && 'actif'" @click="onglet = 'recettes'">{{ t('Recettes') }} <span class="text-slate-400">{{ recettes.length }}</span></button>
        </div>

        <!-- Ordres de fabrication -->
        <div v-if="onglet === 'of'" class="card p-0">
            <p v-if="!page.data.length" class="p-5 text-sm text-slate-500">{{ t('Aucune fabrication pour le moment.') }}</p>
            <ul class="divide-y divide-slate-100">
                <li v-for="f in page.data" :key="f.id" class="flex flex-wrap items-center gap-3 px-4 py-3 md:px-5">
                    <span class="size-9 flex-none rounded-xl ring-1 ring-slate-200" :style="{ background: f.article?.couleur?.hex || '#e2e8f0' }"></span>
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ articleLibelle(f.article) }}</div>
                        <div class="text-xs text-slate-500">
                            <span class="font-mono">{{ f.numero }}</span> · {{ fmt.date(f.date) }}
                            <template v-if="f.recette"> · {{ f.recette.nom }}</template>
                            <template v-if="f.user"> · {{ f.user.name }}</template>
                        </div>
                    </div>
                    <router-link v-if="f.lot" :to="`/lots/${f.lot.id}`" class="chip font-mono text-xs">{{ f.lot.numero }}</router-link>
                    <div class="w-36 text-end">
                        <div class="tabular font-semibold">{{ fmt.n(f.quantite_produite_kg, 1) }} kg</div>
                        <div class="text-xs" :class="rendement(f) < 97 ? 'text-amber-700' : 'text-slate-500'">{{ t('Rendement') }} {{ fmtBrut.n(rendement(f), 1) }} %</div>
                    </div>
                </li>
            </ul>
            <div class="px-4 pb-3"><Pagination :page="page" @page="chargerOf" /></div>
        </div>

        <!-- Recettes -->
        <div v-else class="grid gap-3 md:grid-cols-2">
            <p v-if="!recettes.length" class="card text-sm text-slate-500 md:col-span-2">
                {{ t('Aucune recette.') }} <template v-if="aRole()">{{ t('Créez une recette : les matières premières et leurs quantités pour une quantité de produit fini.') }}</template>
            </p>
            <div v-for="r in recettes" :key="r.id" class="card space-y-3">
                <div class="flex items-start gap-3">
                    <span class="size-10 flex-none rounded-xl ring-1 ring-slate-200" :style="{ background: r.article?.couleur?.hex || '#e2e8f0' }"></span>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ r.nom }}</div>
                        <div class="text-xs text-slate-500">{{ articleLibelle(r.article) }} · {{ t('pour') }} {{ fmt.n(r.quantite_base_kg) }} kg <span v-if="!r.actif" class="badge ms-1">{{ t('Inactive') }}</span></div>
                    </div>
                    <button v-if="aRole()" class="btn-ghost btn-sm" @click="editer(r)">{{ t('Modifier') }}</button>
                </div>
                <div class="space-y-1.5">
                    <div v-for="l in r.lignes" :key="l.id" class="text-sm">
                        <div class="flex justify-between gap-2"><span class="truncate">{{ articleLibelle(l.article) }}</span><span class="tabular text-slate-600">{{ fmt.n(l.quantite_kg) }} kg</span></div>
                        <div class="mt-0.5 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-brand-500" :style="{ width: Math.min(100, 100 * l.quantite_kg / totalRecette(r)) + '%' }"></div></div>
                    </div>
                </div>
                <router-link v-if="r.actif" :to="`/fabrications/nouvelle?recette=${r.id}`" class="btn-secondary btn-sm w-full"><Icone nom="fabrication" :size="16" />{{ t('Fabriquer') }}</router-link>
            </div>
        </div>

        <!-- Édition d'une recette (administrateur) -->
        <Fenetre :ouvert="!!edition" :titre="edition?.id ? t('Modifier la recette') : t('Nouvelle recette')" large @fermer="edition = null">
            <form v-if="edition" class="space-y-3" @submit.prevent="enregistrer">
                <div><label class="label">{{ t('Nom de la recette') }}</label><input v-model="edition.nom" class="input" required :placeholder="t('ex. Vinylique blanc standard')" /></div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <label class="label">{{ t('Produit fini obtenu') }}</label>
                        <select v-model="edition.article_id" class="input" required>
                            <option v-for="a in finis" :key="a.id" :value="a.id">{{ articleLibelle(a) }} ({{ a.reference }})</option>
                        </select>
                    </div>
                    <div><label class="label">{{ t('Pour (kg)') }}</label><input v-model.number="edition.quantite_base_kg" type="number" step="0.001" min="0.001" class="input" required /></div>
                </div>
                <div>
                    <label class="label">{{ t('Matières premières') }}</label>
                    <div class="space-y-2">
                        <div v-for="(l, i) in edition.lignes" :key="i" class="flex gap-2">
                            <select v-model="l.article_id" class="input flex-1" required>
                                <option v-for="a in matieres" :key="a.id" :value="a.id">{{ articleLibelle(a) }}</option>
                            </select>
                            <input v-model.number="l.quantite_kg" type="number" step="0.001" min="0.001" class="input w-28" placeholder="kg" required />
                            <button type="button" class="btn-icon" :disabled="edition.lignes.length === 1" @click="edition.lignes.splice(i, 1)"><Icone nom="fermer" :size="18" /></button>
                        </div>
                    </div>
                    <button type="button" class="btn-ghost btn-sm mt-2" @click="edition.lignes.push({ article_id: null, quantite_kg: null })"><Icone nom="plus" :size="16" />{{ t('Ajouter une matière') }}</button>
                    <p class="mt-1 text-xs text-slate-500">{{ t('Total des matières') }} : <b class="tabular">{{ fmt.n(totalRecette(edition)) }} kg</b>
                        <template v-if="matieres.length === 0"> · <span class="text-amber-700">{{ t('Aucune matière première : créez des articles de nature « Matière première » dans Paramètres → Articles.') }}</span></template>
                    </p>
                </div>
                <div><label class="label">{{ t('Notes') }}</label><textarea v-model="edition.notes" class="input" rows="2" :placeholder="t('Ordre d\'ajout, temps de mélange...')"></textarea></div>
                <label class="flex items-center gap-2 text-sm"><input v-model="edition.actif" type="checkbox" /> {{ t('Active') }}</label>
                <Message :texte="erreur" />
                <button class="btn-primary w-full" :disabled="envoi">{{ t('Enregistrer') }}</button>
            </form>
        </Fenetre>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { aRole, get, post, put } from '../api';
import { articleLibelle, fmtBrut, t } from '../i18n';
import { chargerRef, ref as refs } from '../ref';
import Fenetre from '../components/Fenetre.vue';
import Message from '../components/Message.vue';
import Pagination from '../components/Pagination.vue';

const onglet = ref('of');
const page = ref({ data: [] });
const recettes = ref([]);
const edition = ref(null);
const erreur = ref('');
const envoi = ref(false);

const finis = computed(() => refs.articles.filter((a) => a.nature === 'fini'));
const matieres = computed(() => refs.articles.filter((a) => a.nature === 'matiere'));
const totalRecette = (r) => (r.lignes || []).reduce((s, l) => s + Number(l.quantite_kg || 0), 0) || 1;
const rendement = (f) => Number(f.quantite_consommee_kg) > 0 ? 100 * Number(f.quantite_produite_kg) / Number(f.quantite_consommee_kg) : 100;

async function chargerOf(p = 1) { page.value = await get('fabrications', { page: p }); }
async function chargerRecettes() { recettes.value = await get('recettes', { tous: 1 }); }

function editer(r) {
    erreur.value = '';
    edition.value = r
        ? { id: r.id, nom: r.nom, article_id: r.article_id, quantite_base_kg: Number(r.quantite_base_kg), notes: r.notes, actif: r.actif, lignes: r.lignes.map((l) => ({ article_id: l.article_id, quantite_kg: Number(l.quantite_kg) })) }
        : { nom: '', article_id: null, quantite_base_kg: 100, notes: '', actif: true, lignes: [{ article_id: null, quantite_kg: null }] };
    // Liste des articles relue à l'ouverture : les matières créées depuis apparaissent
    chargerRef(true);
}

async function enregistrer() {
    erreur.value = '';
    envoi.value = true;
    try {
        const { id, ...d } = edition.value;
        id ? await put(`recettes/${id}`, d) : await post('recettes', d);
        edition.value = null;
        await chargerRecettes();
    } catch (e) { erreur.value = e.message; } finally { envoi.value = false; }
}

onMounted(async () => {
    if (new URLSearchParams(location.search).get('onglet') === 'recettes') onglet.value = 'recettes';
    await Promise.all([chargerRef(), chargerOf(), chargerRecettes()]);
});
</script>
