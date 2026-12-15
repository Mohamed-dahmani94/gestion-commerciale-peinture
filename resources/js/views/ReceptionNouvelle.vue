<template>
    <form class="space-y-4" @submit.prevent="enregistrer">
        <h1 class="h1">{{ t('Nouvelle réception') }}</h1>
        <div class="card grid gap-3 md:grid-cols-4">
            <div>
                <label class="label">{{ t('Fournisseur') }}</label>
                <select v-model="f.fournisseur_id" class="input" required>
                    <option v-for="x in ref.fournisseurs" :key="x.id" :value="x.id">{{ x.raison_sociale }}</option>
                </select>
            </div>
            <div>
                <label class="label">{{ t('Dépôt') }}</label>
                <select v-model="f.depot_id" class="input" required>
                    <option v-for="d in ref.depots" :key="d.id" :value="d.id">{{ d.code }} — {{ d.nom }}</option>
                </select>
            </div>
            <div><label class="label">{{ t('Date') }}</label><input v-model="f.date" type="date" class="input" required /></div>
            <div><label class="label">{{ t('Référence') }} (BL fournisseur)</label><input v-model="f.reference_fournisseur" class="input" /></div>
        </div>

        <div v-for="(l, i) in f.lignes" :key="i" class="card space-y-3">
            <div class="flex items-center gap-2">
                <select v-model="l.type" class="input w-auto">
                    <option value="vrac">{{ t('Vrac (kg ou L)') }}</option>
                    <option value="negoce">{{ t('Négoce : prêt à vendre') }}</option>
                    <option value="composant">{{ t('Emballages') }}</option>
                </select>
                <span class="flex-1"></span>
                <button type="button" class="btn-secondary btn-sm" @click="f.lignes.splice(i, 1)" :disabled="f.lignes.length === 1"><Icone nom="fermer" :size="16" /></button>
            </div>
            <div class="grid gap-3 md:grid-cols-4">
                <template v-if="l.type === 'vrac'">
                    <div class="md:col-span-2">
                        <label class="label">{{ t('Article') }}</label>
                        <select v-model="l.article_id" class="input" required @change="proposer(l)">
                            <optgroup :label="t('Matières premières')"><option v-for="a in articlesDe('matiere')" :key="a.id" :value="a.id">{{ articleLibelle(a) }} ({{ a.reference }})</option></optgroup>
                            <optgroup :label="t('Produits finis')"><option v-for="a in articlesDe('fini')" :key="a.id" :value="a.id">{{ articleLibelle(a) }} ({{ a.reference }})</option></optgroup>
                        </select>
                    </div>
                    <div><label class="label">{{ t('N° lot fournisseur') }}</label><input v-model="l.numero_lot_fournisseur" class="input" required /></div>
                    <div><label class="label">{{ t('DLU') }}</label><input v-model="l.dlu" type="date" class="input" /></div>
                    <div>
                        <label class="label">{{ t('Colisage') }}</label>
                        <input v-model="l.conditionnement_fournisseur" class="input" list="colisages" placeholder="Fût, Sac, Cuve..." />
                    </div>
                    <div><label class="label">{{ t('Nb colis') }}</label><input v-model.number="l.nb_colis" type="number" min="0" class="input" /></div>
                    <div class="flex gap-2">
                        <div class="flex-1"><label class="label">{{ t('Quantité') }}</label><input v-model.number="l.quantite" type="number" step="0.001" min="0.001" class="input" required /></div>
                        <div><label class="label">{{ t('Unité') }}</label><select v-model="l.unite" class="input"><option>kg</option><option>L</option></select></div>
                    </div>
                    <div><label class="label">{{ t('Prix') }} / {{ l.unite }}</label><input v-model.number="l.prix_unitaire" type="number" step="0.01" min="0" class="input" /></div>
                </template>
                <template v-else-if="l.type === 'negoce'">
                    <div class="md:col-span-2">
                        <label class="label">{{ t('Article') }}</label>
                        <select v-model="l.article_id" class="input" required @change="proposer(l)">
                            <optgroup :label="t('Négoce')"><option v-for="a in articlesDe('negoce')" :key="a.id" :value="a.id">{{ articleLibelle(a) }} ({{ a.reference }})</option></optgroup>
                            <optgroup :label="t('Produits finis')"><option v-for="a in articlesDe('fini')" :key="a.id" :value="a.id">{{ articleLibelle(a) }} ({{ a.reference }})</option></optgroup>
                        </select>
                    </div>
                    <div>
                        <label class="label">{{ t('Format') }}</label>
                        <select v-model="l.format_id" class="input" required @change="proposer(l)">
                            <option v-for="x in ref.formats" :key="x.id" :value="x.id">{{ x.libelle }}</option>
                        </select>
                    </div>
                    <div v-if="ref.formats.find((x) => x.id === l.format_id)?.poids_kg === null"><label class="label">{{ t('Poids unitaire (kg)') }}</label><input v-model.number="l.poids_unitaire_kg" type="number" step="0.001" min="0.001" class="input" required /></div>
                    <div><label class="label">{{ t('Quantité') }} ({{ t('unités') }})</label><input v-model.number="l.quantite" type="number" min="1" step="1" class="input" required /></div>
                    <div><label class="label">{{ t('Prix') }} / {{ t('unité') }}</label><input v-model.number="l.prix_unitaire" type="number" step="0.01" min="0" class="input" /></div>
                    <div><label class="label">{{ t('N° lot fournisseur') }} <span class="text-slate-400">({{ t('facultatif') }})</span></label><input v-model="l.numero_lot_fournisseur" class="input" /></div>
                    <div><label class="label">{{ t('DLU') }}</label><input v-model="l.dlu" type="date" class="input" /></div>
                </template>
                <template v-else>
                    <div class="md:col-span-2">
                        <label class="label">{{ t('Emballages') }}</label>
                        <select v-model="l.composant_id" class="input" required>
                            <option v-for="c in ref.composants" :key="c.id" :value="c.id">{{ c.nom }}</option>
                        </select>
                    </div>
                    <div><label class="label">{{ t('Quantité') }}</label><input v-model.number="l.quantite" type="number" min="1" class="input" required /></div>
                    <div><label class="label">{{ t('Prix') }}</label><input v-model.number="l.prix_unitaire" type="number" step="0.01" min="0" class="input" /></div>
                </template>
                <div>
                    <label class="label">{{ t('Emplacement') }}</label>
                    <select v-model="l.emplacement_id" class="input" required>
                        <option v-for="e in emplacements" :key="e.id" :value="e.id">{{ emplacementLibelle(e) }}</option>
                    </select>
                </div>
            </div>
        </div>
        <datalist id="colisages"><option>Fût</option><option>Sac</option><option>Cuve</option><option>Carton</option><option>Seau</option></datalist>

        <button type="button" class="btn-secondary w-full border-2 border-dashed border-slate-200 bg-transparent shadow-none ring-0 md:w-auto" @click="ajouter"><Icone nom="plus" :size="18" />{{ t('Ajouter une ligne') }}</button>

        <!-- Note 3 : aperçu du bon avant enregistrement -->
        <div v-if="apercu.length" class="card overflow-x-auto">
            <h2 class="h2 mb-2">{{ t('Aperçu du bon') }}</h2>
            <table class="table">
                <thead><tr><th>{{ t('Article') }}</th><th class="text-center">{{ t('Quantité') }}</th><th class="text-end">{{ t('Prix') }}</th><th class="text-end">{{ t('Montant') }}</th></tr></thead>
                <tbody>
                    <tr v-for="(a, i) in apercu" :key="i">
                        <td class="whitespace-normal">{{ a.libelle }}<span v-if="a.lot" class="font-mono text-xs text-slate-500"> · {{ a.lot }}</span></td>
                        <td class="text-center whitespace-nowrap">{{ a.quantite }}</td>
                        <td class="text-end whitespace-nowrap">{{ a.prix != null ? fmt.da(a.prix) : '—' }}</td>
                        <td class="text-end whitespace-nowrap tabular">{{ a.prix != null ? fmt.da(a.montant) : '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Valeur de l'achat : dette envers le fournisseur -->
        <div class="card flex flex-wrap items-end gap-4">
            <div class="flex-1">
                <p class="text-xs text-slate-500">{{ t('Valeur calculée (quantité × prix)') }}</p>
                <p class="tabular text-xl font-semibold text-slate-900">{{ fmt.da(calcule) }}</p>
            </div>
            <div class="w-full sm:w-60">
                <label class="label">{{ t('Montant de la facture TTC') }} <span class="text-slate-400">({{ t('si différent') }})</span></label>
                <input v-model.number="f.montant_ttc" type="number" step="0.01" min="0" class="input" :placeholder="fmtBrut.n(calcule, 2)" />
            </div>
            <button class="btn-primary w-full sm:w-auto" :disabled="envoi">{{ t('Enregistrer') }}</button>
        </div>
        <Message :texte="erreur" />
    </form>
</template>

<script setup>
import { computed, onMounted, reactive, ref as vref } from 'vue';
import { useRouter } from 'vue-router';
import { post } from '../api';
import { articleLibelle, fmt, fmtBrut, t } from '../i18n';
import { chargerRef, emplacementDefaut, emplacementLibelle, ref } from '../ref';
import Message from '../components/Message.vue';

const router = useRouter();
const erreur = vref('');
const envoi = vref(false);
const aujourdhui = new Date().toISOString().slice(0, 10);
const f = reactive({ fournisseur_id: null, depot_id: null, date: aujourdhui, reference_fournisseur: '', montant_ttc: null, lignes: [] });
const calcule = computed(() => f.lignes.reduce((s, l) => s + (Number(l.quantite) || 0) * (Number(l.prix_unitaire) || 0), 0));
const apercu = computed(() => f.lignes.filter((l) => l.quantite && (l.article_id || l.composant_id)).map((l) => {
    const article = ref.articles.find((a) => a.id === l.article_id);
    const format = ref.formats.find((x) => x.id === l.format_id);
    const libelle = l.type === 'composant'
        ? ref.composants?.find((c) => c.id === l.composant_id)?.nom ?? ''
        : articleLibelle(article) + (l.type === 'negoce' && format ? ` · ${format.libelle}` : '');
    const prix = l.prix_unitaire === '' || l.prix_unitaire == null ? null : Number(l.prix_unitaire);
    return {
        libelle, lot: l.numero_lot_fournisseur,
        quantite: l.type === 'vrac' ? `${fmt.n(l.quantite)} ${l.unite}` : fmt.n(l.quantite, 0),
        prix, montant: (Number(l.quantite) || 0) * (prix ?? 0),
    };
}));
const articlesDe = (nature) => ref.articles.filter((a) => (a.nature || 'fini') === nature);
const emplacements = computed(() => ref.emplacements.filter((e) => e.depot_id === f.depot_id && e.type === 'stockage'));

// Note 2 : emplacement fixe de l'article dans ce dépôt, proposé (on peut en choisir un autre)
function proposer(l) {
    const e = emplacementDefaut(l.article_id, l.type === 'negoce' ? l.format_id : null, f.depot_id);
    if (e) l.emplacement_id = e;
}

function ajouter() {
    const prec = f.lignes.at(-1);
    f.lignes.push({ type: prec?.type ?? 'vrac', article_id: null, composant_id: null, numero_lot_fournisseur: '', dlu: '', conditionnement_fournisseur: '', nb_colis: null, quantite: null, unite: 'kg', prix_unitaire: null, format_id: null, poids_unitaire_kg: null, emplacement_id: prec?.emplacement_id ?? null });
}

onMounted(async () => {
    await chargerRef();
    f.depot_id = ref.depots[0]?.id ?? null;
    if (router.currentRoute.value.query.fournisseur) f.fournisseur_id = Number(router.currentRoute.value.query.fournisseur);
    ajouter();
});

async function enregistrer() {
    erreur.value = '';
    envoi.value = true;
    try {
        const r = await post('receptions', { ...f, montant_ttc: f.montant_ttc === '' ? null : f.montant_ttc });
        alert(`${r.numero} — ${t('Enregistré')}\n` + r.lignes.filter((l) => l.lot).map((l) => l.lot.numero).join(', '));
        router.push(`/receptions/${r.id}`);
    } catch (e) { erreur.value = e.message; } finally { envoi.value = false; }
}
</script>
