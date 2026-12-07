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
                    <option value="vrac">{{ t('Vrac') }} ({{ t('Peinture') }})</option>
                    <option value="composant">{{ t('Emballages') }}</option>
                </select>
                <span class="flex-1"></span>
                <button type="button" class="btn-secondary btn-sm" @click="f.lignes.splice(i, 1)" :disabled="f.lignes.length === 1"><Icone nom="fermer" :size="16" /></button>
            </div>
            <div class="grid gap-3 md:grid-cols-4">
                <template v-if="l.type === 'vrac'">
                    <div class="md:col-span-2">
                        <label class="label">{{ t('Article') }}</label>
                        <select v-model="l.article_id" class="input" required>
                            <option v-for="a in ref.articles" :key="a.id" :value="a.id">{{ articleLibelle(a) }} ({{ a.reference }})</option>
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

        <div class="flex flex-wrap gap-2">
            <button type="button" class="btn-secondary" @click="ajouter">+ {{ t('Ajouter une ligne') }}</button>
            <span class="flex-1"></span>
            <button class="btn-primary" :disabled="envoi">{{ t('Enregistrer') }}</button>
        </div>
        <Message :texte="erreur" />
    </form>
</template>

<script setup>
import { computed, onMounted, reactive, ref as vref } from 'vue';
import { useRouter } from 'vue-router';
import { post } from '../api';
import { t } from '../i18n';
import { chargerRef, emplacementLibelle, ref } from '../ref';
import Message from '../components/Message.vue';

const router = useRouter();
const erreur = vref('');
const envoi = vref(false);
const aujourdhui = new Date().toISOString().slice(0, 10);
const f = reactive({ fournisseur_id: null, depot_id: null, date: aujourdhui, reference_fournisseur: '', lignes: [] });
const emplacements = computed(() => ref.emplacements.filter((e) => e.depot_id === f.depot_id && e.type === 'stockage'));

function ajouter() {
    const prec = f.lignes.at(-1);
    f.lignes.push({ type: prec?.type ?? 'vrac', article_id: null, composant_id: null, numero_lot_fournisseur: '', dlu: '', conditionnement_fournisseur: '', nb_colis: null, quantite: null, unite: 'kg', prix_unitaire: null, emplacement_id: prec?.emplacement_id ?? null });
}

onMounted(async () => {
    await chargerRef();
    f.depot_id = ref.depots[0]?.id ?? null;
    ajouter();
});

async function enregistrer() {
    erreur.value = '';
    envoi.value = true;
    try {
        const r = await post('receptions', f);
        alert(`${r.numero} — ${t('Enregistré')}\n` + r.lignes.filter((l) => l.lot).map((l) => l.lot.numero).join(', '));
        router.push('/receptions');
    } catch (e) { erreur.value = e.message; } finally { envoi.value = false; }
}
</script>
