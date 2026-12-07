<template>
    <div v-if="c" class="space-y-4">
        <div class="card">
            <h1 class="h1">{{ t('Préparation') }} {{ c.numero }}</h1>
            <p class="text-sm"><b>{{ c.client.nom }}</b> · {{ c.mode_livraison === 'enlevement' ? t('Enlèvement à l\'usine') : t('Livraison') }}</p>
        </div>

        <div class="card">
            <h2 class="h2 mb-2"><Icone nom="scan" :size="16" /> {{ t('Scanner un lot') }}</h2>
            <ScanCamera @code="scanne" />
            <Message :texte="msgScan.texte" :type="msgScan.type" />
        </div>

        <div v-for="l in lignes" :key="l.id" class="card space-y-2">
            <div class="flex flex-wrap items-center gap-2">
                <div class="flex-1">
                    <b>{{ articleLibelle(l.article) }}</b> · {{ l.format.libelle }}
                    <span v-if="!l.format.poids_kg">({{ fmt.n(l.poids_unitaire_kg) }} kg)</span>
                </div>
                <span class="badge" :class="servi(l) === l.quantite ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'">{{ servi(l) }} / {{ l.quantite }}</span>
                <button class="btn-secondary btn-sm" @click="suggerer(l)">{{ t('Lots suggérés') }}</button>
            </div>
            <div v-for="(p, i) in l.prises" :key="i" class="flex flex-wrap items-center gap-2 rounded bg-slate-50 p-2 text-sm">
                <b class="flex-1">{{ p.numero }}</b><span>{{ p.emplacement }}</span><span class="text-xs text-slate-500">{{ t('DLU') }} {{ fmt.date(p.dlu) }}</span>
                <input v-model.number="p.quantite" type="number" min="1" class="input w-20" />
                <button class="btn-secondary btn-sm" @click="l.prises.splice(i, 1)"><Icone nom="fermer" :size="16" /></button>
            </div>
        </div>

        <div class="card grid gap-3 md:grid-cols-2">
            <div v-if="c.mode_livraison === 'livraison'">
                <label class="label">{{ t('Livreur') }}</label>
                <select v-model="livreurId" class="input"><option :value="null">—</option><option v-for="u in livreurs" :key="u.id" :value="u.id">{{ u.name }}</option></select>
            </div>
            <div class="flex items-end"><button class="btn-primary w-full" :disabled="envoi || !total" @click="valider"><Icone nom="ok" :size="16" /> {{ t('Valider') }} — BL ({{ total }} {{ t('bidons') }})</button></div>
        </div>
        <Message :texte="erreur" />
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get, post } from '../api';
import { t } from '../i18n';
import Message from '../components/Message.vue';
import ScanCamera from '../components/ScanCamera.vue';

const props = defineProps({ id: [String, Number] });
const router = useRouter();
const c = ref(null);
const lignes = ref([]);
const livreurs = ref([]);
const livreurId = ref(null);
const erreur = ref('');
const envoi = ref(false);
const msgScan = reactive({ texte: '', type: 'ok' });

const servi = (l) => l.prises.reduce((s, p) => s + Number(p.quantite || 0), 0);
const total = computed(() => lignes.value.reduce((s, l) => s + servi(l), 0));

onMounted(async () => {
    c.value = await get(`commandes/${props.id}`);
    lignes.value = c.value.lignes.map((l) => reactive({ ...l, prises: [] }));
    livreurs.value = await get('utilisateurs/role/livreur');
    // Pré-remplir avec les lots proposés (DLU la plus proche) ; l'ouvrier peut corriger en scannant.
    for (const l of lignes.value) await suggerer(l);
});

async function suggerer(l) {
    const reste = l.quantite - servi(l);
    if (reste <= 0) return;
    const s = await get('stock/suggestions', { article_id: l.article_id, format_id: l.format_id, quantite: reste, poids_unitaire_kg: l.format.poids_kg ? null : l.poids_unitaire_kg });
    for (const x of s) ajouterPrise(l, x);
    if (servi(l) < l.quantite) Object.assign(msgScan, { texte: `Stock insuffisant : ${articleTexte(l)} — ${servi(l)} / ${l.quantite}`, type: 'info' });
}

const articleTexte = (l) => `${l.article.produit.nom_fr} ${l.article.couleur.nom_fr} ${l.format.libelle}`;

function ajouterPrise(l, x) {
    const p = l.prises.find((p) => p.lot_id === x.lot_id && p.emplacement_id === x.emplacement_id);
    if (p) p.quantite += x.quantite;
    else l.prises.push({ ...x });
}

async function scanne(code) {
    try {
        const lot = await get(`lots/scan/${encodeURIComponent(code)}`);
        if (lot.statut === 'bloque') throw new Error(`⛔ ${lot.numero} : ${t('Bloqué')} — ${lot.motif_blocage}`);
        const l = lignes.value.find((l) => l.article_id === lot.article_id && l.format_id === lot.format_id
            && Math.abs(Number(l.poids_unitaire_kg) - Number(lot.poids_unitaire_kg)) < 0.001);
        if (!l) throw new Error(`${lot.numero} : ce lot ne correspond à aucune ligne de la commande.`);
        const emp = lot.emplacements.find((e) => e.type === 'stockage' && e.quantite > 0);
        if (!emp) throw new Error(`${lot.numero} : plus de stock disponible.`);
        // Le lot scanné remplace les suggestions de cette ligne
        if (!l.prises.some((p) => p.lot_id === lot.id)) l.prises = [];
        const reste = l.quantite - servi(l);
        ajouterPrise(l, { lot_id: lot.id, numero: lot.numero, dlu: lot.dlu, emplacement_id: emp.emplacement_id, emplacement: emp.emplacement, quantite: Math.max(0, Math.min(reste, emp.quantite)) });
        Object.assign(msgScan, { texte: `✓ ${lot.numero} → ${articleTexte(l)}`, type: 'ok' });
    } catch (e) { Object.assign(msgScan, { texte: e.message, type: 'erreur' }); }
}

async function valider() {
    erreur.value = '';
    envoi.value = true;
    try {
        const bl = await post(`commandes/${props.id}/preparer`, {
            livreur_id: livreurId.value,
            lignes: lignes.value.flatMap((l) => l.prises.filter((p) => p.quantite > 0).map((p) => ({ commande_ligne_id: l.id, lot_id: p.lot_id, emplacement_id: p.emplacement_id, quantite: p.quantite }))),
        });
        router.push(`/bl/${bl.id}`);
    } catch (e) { erreur.value = e.message; } finally { envoi.value = false; }
}
</script>
