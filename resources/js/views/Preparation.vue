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
                    <div class="flex flex-wrap gap-x-3 text-xs text-slate-500">
                        <span v-if="texteColis(l.quantite, l.colisage)"><Icone nom="colisage" :size="13" /> {{ texteColis(l.quantite, l.colisage, i18n.locale === 'ar') }}</span>
                        <span v-if="empFixe(l)"><Icone nom="lieu" :size="13" /> {{ t('Emplacement fixe') }} : {{ empFixe(l) }}</span>
                    </div>
                </div>
                <span class="badge" :class="servi(l) === l.quantite ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'">{{ servi(l) }} / {{ l.quantite }}</span>
            </div>
            <!-- Note 11 : le lot n'est plus imposé ; le lot conseillé (DLU la plus proche) n'est qu'une indication -->
            <p v-if="l.conseil && servi(l) < l.quantite" class="text-xs text-slate-500">
                {{ t('Lot conseillé') }} : <b class="font-mono">{{ l.conseil.numero }}</b> · {{ l.conseil.emplacement }}<span v-if="l.conseil.dlu"> · {{ t('DLU') }} {{ fmt.date(l.conseil.dlu) }}</span>
            </p>
            <p v-else-if="l.conseil === false" class="text-xs text-red-700">{{ t('Aucun lot disponible en stock pour cet article.') }}</p>
            <p v-if="!l.prises.length" class="rounded-lg border border-dashed border-slate-200 p-2 text-center text-xs text-slate-500">{{ t('Scannez les lots pris pour cette ligne.') }}</p>
            <div v-for="(p, i) in l.prises" :key="i" class="flex flex-wrap items-center gap-2 rounded bg-slate-50 p-2 text-sm">
                <b class="flex-1 font-mono">{{ p.numero }}</b><span>{{ p.emplacement }}</span><span v-if="p.dlu" class="text-xs" :class="p.alerteDlu ? 'font-semibold text-orange-700' : 'text-slate-500'">{{ t('DLU') }} {{ fmt.date(p.dlu) }}</span>
                <input v-model.number="p.quantite" type="number" min="1" :max="p.max" class="input w-20" />
                <button class="btn-secondary btn-sm" @click="l.prises.splice(i, 1)"><Icone nom="fermer" :size="16" /></button>
            </div>
        </div>

        <div class="card grid gap-3 md:grid-cols-2">
            <div v-if="c.mode_livraison === 'livraison'">
                <label class="label">{{ t('Livreur') }}</label>
                <select v-model="livreurId" class="input"><option :value="null">—</option><option v-for="u in livreurs" :key="u.id" :value="u.id">{{ u.name }}</option></select>
            </div>
            <div class="space-y-2">
                <label v-if="!complet" class="flex items-center gap-2 text-sm"><input v-model="partielle" type="checkbox" class="size-4" /> {{ t('Livraison partielle (le reste sera préparé plus tard)') }}</label>
                <button class="btn-primary w-full" :disabled="envoi || !total || (!complet && !partielle)" @click="valider"><Icone nom="ok" :size="16" /> {{ t('Valider') }} — BL ({{ total }} / {{ attendu }})</button>
                <p v-if="!complet && !partielle" class="text-xs text-slate-500">{{ t('Toutes les lignes doivent être scannées avant de valider.') }}</p>
            </div>
        </div>
        <Message :texte="erreur" />
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get, post } from '../api';
import { articleLibelle, fmt, i18n, t } from '../i18n';
import { texteColis } from '../colisage';
import { chargerRef, emplacementDefaut, emplacementLibelle, ref as refs } from '../ref';
import Message from '../components/Message.vue';
import ScanCamera from '../components/ScanCamera.vue';

const props = defineProps({ id: [String, Number] });
// Note 2 : où se trouve ce produit d'habitude
const empFixe = (l) => emplacementLibelle(refs.emplacements.find((e) => e.id === emplacementDefaut(l.article_id, l.format_id)));
chargerRef();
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
const attendu = computed(() => lignes.value.reduce((s, l) => s + l.quantite, 0));
const complet = computed(() => lignes.value.every((l) => servi(l) === l.quantite));
const partielle = ref(false);
const JOURS_URGENT = 30;

onMounted(async () => {
    c.value = await get(`commandes/${props.id}`);
    lignes.value = c.value.lignes.map((l) => reactive({ ...l, prises: [], conseil: null }));
    livreurs.value = await get('utilisateurs/role/livreur');
    // Note 11 : rien n'est pré-rempli. Le lot conseillé est affiché, l'ouvrier scanne ce qu'il prend.
    await Promise.all(lignes.value.map(conseiller));
});

async function conseiller(l) {
    try {
        const s = await get('stock/suggestions', { article_id: l.article_id, format_id: l.format_id, quantite: l.quantite, poids_unitaire_kg: l.format.poids_kg ? null : l.poids_unitaire_kg });
        l.conseil = s[0] ?? false;
    } catch { l.conseil = null; }
}

const articleTexte = (l) => `${articleLibelle(l.article)} ${l.format.libelle}`;

function ajouterPrise(l, x) {
    const p = l.prises.find((p) => p.lot_id === x.lot_id && p.emplacement_id === x.emplacement_id);
    if (p) p.quantite = Math.min(p.quantite + x.quantite, x.max ?? Infinity);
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
        if (lot.dlu && new Date(lot.dlu) < new Date(new Date().toDateString())) throw new Error(`⛔ ${lot.numero} : ${t('lot périmé')} (${t('DLU')} ${fmt.date(lot.dlu)}).`);
        // Note 12 : plusieurs lots par ligne ; chaque lot scanné s'ajoute jusqu'à la quantité commandée
        const reste = l.quantite - servi(l);
        if (reste <= 0) throw new Error(`${articleTexte(l)} : ${t('ligne déjà complète')} (${servi(l)} / ${l.quantite}).`);
        const jours = lot.dlu ? Math.floor((new Date(lot.dlu) - new Date(new Date().toDateString())) / 86400000) : null;
        const alerteDlu = jours !== null && jours <= JOURS_URGENT;
        ajouterPrise(l, { lot_id: lot.id, numero: lot.numero, dlu: lot.dlu, emplacement_id: emp.emplacement_id, emplacement: emp.emplacement, quantite: Math.min(reste, emp.quantite), max: emp.quantite, alerteDlu });
        Object.assign(msgScan, alerteDlu
            ? { texte: `⚠ ${lot.numero} → ${articleTexte(l)} : ${t('DLU proche')} (${fmt.date(lot.dlu)})`, type: 'info' }
            : { texte: `✓ ${lot.numero} → ${articleTexte(l)} (${servi(l)} / ${l.quantite})`, type: 'ok' });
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
