<template>
    <form class="space-y-4 pb-24 md:pb-0" @submit.prevent="enregistrer">
        <h1 class="h1">{{ t('Nouvelle commande') }}</h1>
        <Message v-if="!etat.donnees" :texte="t('Mettre à jour les données')" type="info" />

        <!-- 1. Client -->
        <section class="card space-y-4">
            <div class="flex items-center gap-2">
                <span class="flex size-6 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">1</span>
                <h2 class="h2 flex-1">{{ t('Client') }}</h2>
            </div>

            <div v-if="clientChoisi" class="flex items-center gap-3 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200/70">
                <Avatar :nom="clientChoisi.nom" />
                <div class="min-w-0 flex-1">
                    <p class="truncate font-semibold text-slate-900">{{ clientChoisi.nom }}</p>
                    <p class="text-xs text-slate-500"><span class="font-mono">{{ clientChoisi.code }}</span><template v-if="clientChoisi.wilaya"> · {{ clientChoisi.wilaya }}</template></p>
                </div>
                <button type="button" class="btn-ghost btn-sm" @click="f.client_id = null">{{ t('Changer') }}</button>
            </div>
            <div v-else>
                <div class="relative">
                    <Icone nom="recherche" :size="18" class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-slate-400" />
                    <input v-model="rechercheClient" class="input ps-10" :placeholder="t('Nom, code ou téléphone')" />
                </div>
                <ul class="scroll-fin mt-2 max-h-64 divide-y divide-slate-100 overflow-y-auto rounded-xl ring-1 ring-slate-200">
                    <li v-for="c in clientsFiltres" :key="c.id">
                        <button type="button" class="flex w-full items-center gap-3 px-3 py-2.5 text-start hover:bg-slate-50 active:bg-slate-100" @click="f.client_id = c.id; rechercheClient = ''">
                            <Avatar :nom="c.nom" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-slate-900">{{ c.nom }}</span>
                                <span class="block text-xs text-slate-500"><span class="font-mono">{{ c.code }}</span><template v-if="c.wilaya"> · {{ c.wilaya }}</template></span>
                            </span>
                            <Icone nom="suivant" :size="18" class="text-slate-300 rtl:rotate-180" />
                        </button>
                    </li>
                    <li v-if="!clientsFiltres.length" class="px-3 py-6 text-center text-sm text-slate-400">{{ t('Aucun client') }}</li>
                </ul>
            </div>

            <div v-if="clientChoisi && clientChoisi.solde !== undefined" class="space-y-1.5">
                <div class="flex items-baseline justify-between text-sm">
                    <span class="text-slate-500">{{ t('Solde') }}</span>
                    <span><b class="tabular" :class="depassement ? 'text-red-700' : 'text-slate-900'">{{ fmt.da(clientChoisi.solde) }}</b>
                        <span v-if="Number(clientChoisi.plafond_credit)" class="text-slate-400"> / {{ fmt.da0(clientChoisi.plafond_credit) }}</span></span>
                </div>
                <div v-if="Number(clientChoisi.plafond_credit)" class="h-1.5 overflow-hidden rounded-full bg-slate-100">
                    <div class="h-full rounded-full" :class="depassement ? 'bg-red-500' : 'bg-emerald-500'" :style="{ width: Math.min(100, ((Number(clientChoisi.solde) + total) / Number(clientChoisi.plafond_credit)) * 100) + '%' }"></div>
                </div>
                <p v-if="depassement" class="flex items-center gap-1.5 text-sm font-medium text-amber-800"><Icone nom="alerte" :size="16" />{{ t('Plafond dépassé') }} : {{ t('En attente de validation') }}</p>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div class="onglets">
                    <button type="button" :class="f.mode_livraison === 'livraison' && 'actif'" @click="f.mode_livraison = 'livraison'"><Icone nom="tournee" :size="16" class="inline" /> {{ t('Livraison') }}</button>
                    <button type="button" :class="f.mode_livraison === 'enlevement' && 'actif'" @click="f.mode_livraison = 'enlevement'"><Icone nom="usine" :size="16" class="inline" /> {{ t('Enlèvement') }}</button>
                </div>
                <div class="onglets">
                    <button type="button" :class="!f.a_facturer && 'actif'" @click="f.a_facturer = false">{{ t('Sans facture') }}</button>
                    <button type="button" :class="f.a_facturer && 'actif'" @click="f.a_facturer = true"><Icone nom="facture" :size="16" class="inline" /> {{ t('À facturer') }}</button>
                </div>
            </div>
        </section>

        <!-- 2. Articles -->
        <section class="space-y-3">
            <div class="flex items-center gap-2 px-1">
                <span class="flex size-6 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">2</span>
                <h2 class="h2 flex-1">{{ t('Articles') }}</h2>
            </div>
            <div v-for="(l, i) in f.lignes" :key="i" class="card space-y-3">
                <div class="flex gap-2">
                    <select v-model="l.article_id" class="input flex-1" required @change="choisirArticle(l)">
                        <option :value="null" disabled>{{ t('Choisir un article') }}</option>
                        <option v-for="a in donnees.articles" :key="a.id" :value="a.id">{{ articleLibelle(a) }}<template v-if="voitStock"> · {{ stockArticle(a.id) > 0 ? stockArticle(a.id) + ' ' + t('en stock') : t('rupture') }}</template></option>
                    </select>
                    <button type="button" class="btn-icon size-11 flex-none" :disabled="f.lignes.length === 1" :aria-label="t('Supprimer')" @click="f.lignes.splice(i, 1)"><Icone nom="fermer" :size="18" /></button>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button v-for="x in formatsLigne(l)" :key="x.id" type="button" class="chip" :class="l.format_id === x.id && 'chip-actif'" @click="l.format_id = x.id; l.prix_saisi = null">{{ x.libelle }}<span v-if="voitStock && l.article_id" class="ms-1.5 tabular text-xs opacity-70">· {{ stockDe(l.article_id, x.id) }}</span></button>
                </div>
                <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <div v-if="estLibre(l)">
                        <label class="label">{{ t('Poids (kg)') }}</label>
                        <input v-model.number="l.poids_unitaire_kg" type="number" step="0.001" min="0.001" class="input" required />
                    </div>
                    <div>
                        <label class="label">{{ t('Quantité') }}</label>
                        <div class="flex h-11 items-center rounded-xl bg-white shadow-card ring-1 ring-slate-200 focus-within:ring-2 focus-within:ring-brand-500">
                            <button type="button" class="flex h-full w-11 flex-none items-center justify-center text-lg text-slate-500" @click="l.quantite = Math.max(1, (l.quantite || 1) - 1)">−</button>
                            <input v-model.number="l.quantite" type="number" min="1" inputmode="numeric" class="tabular h-full w-full min-w-0 border-0 bg-transparent text-center text-[15px] font-semibold focus:outline-none" required />
                            <button type="button" class="flex h-full w-11 flex-none items-center justify-center text-lg text-slate-500" @click="l.quantite = (l.quantite || 0) + 1">+</button>
                        </div>
                    </div>
                    <div>
                        <label class="label">{{ t('Prix unitaire') }} <span v-if="l.prix_saisi !== null && tarif(l) !== null" class="text-slate-400">({{ t('tarif') }} {{ fmt.n(tarif(l), 2) }})</span></label>
                        <input :value="l.prix_saisi ?? (tarif(l) ?? '')" type="number" step="0.01" min="0.01" inputmode="decimal" class="input tabular" :class="aValider(l) && 'ring-2 ring-amber-400'" :placeholder="t('Prix')" @input="changerPrix(l, $event.target.value)" />
                    </div>
                    <div>
                        <label class="label">{{ t('Remise %') }} <span class="text-slate-400">(max {{ auth.user.droits.remise_max_pct }})</span></label>
                        <input v-model.number="l.remise_pct" type="number" min="0" :max="auth.user.droits.remise_max_pct" step="0.5" class="input" placeholder="0" />
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3 text-sm">
                    <span v-if="stockDispo(l) !== null" class="badge" :class="stockDispo(l) < (l.quantite || 0) ? 'bg-red-50 text-red-700' : 'bg-slate-100 text-slate-600'">{{ t('Stock') }} : {{ stockDispo(l) }}</span>
                    <span v-if="colis(l)" class="badge bg-brand-50 text-brand-700"><Icone nom="colisage" :size="14" /> {{ colis(l) }}</span>
                    <span class="flex-1"></span>
                    <template v-if="pu(l) !== null"><span class="text-slate-500">{{ fmt.da(pu(l)) }} × {{ l.quantite || 0 }} =</span> <b class="tabular text-slate-900">{{ fmt.da(montant(l)) }}</b></template>
                    <span v-else-if="l.article_id && l.format_id" class="text-red-700">{{ t('Pas de prix pour ce format.') }}</span>
                    <span v-if="aValider(l)" class="basis-full text-xs text-amber-800">{{ tarif(l) === null ? t('Prix sans tarif : la commande sera validée par l\'administrateur.') : t('Prix sous le tarif au-delà de votre remise autorisée : la commande sera validée par l\'administrateur.') }}</span>
                </div>
            </div>
            <button type="button" class="btn-secondary w-full border-2 border-dashed border-slate-200 bg-transparent shadow-none ring-0 md:w-auto" @click="ajouter"><Icone nom="plus" :size="18" />{{ t('Ajouter une ligne') }}</button>
        </section>

        <div><label class="label">{{ t('Notes') }}</label><textarea v-model="f.notes" class="input" rows="2"></textarea></div>
        <Message :texte="msg.texte" :type="msg.type" />

        <!-- Total : collé en bas sur téléphone, au-dessus de la barre de navigation -->
        <div class="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-20 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur md:static md:rounded-2xl md:border-0 md:p-5 md:shadow-card md:ring-1 md:ring-slate-200/70">
            <div class="mx-auto flex max-w-7xl items-center gap-3">
                <div class="flex-1 leading-tight">
                    <p class="text-xs text-slate-500">{{ t('Total') }} TTC · {{ f.lignes.length }} {{ t('ligne(s)') }}</p>
                    <p class="tabular text-xl font-semibold text-slate-900">{{ fmt.da(total) }}</p>
                </div>
                <button class="btn-primary px-6" :disabled="envoi || !f.client_id">{{ t('Enregistrer') }}</button>
            </div>
        </div>
    </form>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { auth, get } from '../api';
import { i18n, t } from '../i18n';
import { colisagePour, formatsPour, texteColis } from '../colisage';
import { chargerCache, etat, operation, telecharger } from '../offline';
import { donnees, prix } from '../terrain';
import Message from '../components/Message.vue';
import Avatar from '../components/Avatar.vue';

const router = useRouter();
const f = reactive({ client_id: null, mode_livraison: 'livraison', a_facturer: false, notes: '', lignes: [] });
const rechercheClient = ref('');
const envoi = ref(false);
const msg = reactive({ texte: '', type: 'ok' });

const clientsFiltres = computed(() => {
    const q = rechercheClient.value.toLowerCase();
    return donnees.value.clients.filter((c) => !q || c.nom.toLowerCase().includes(q) || (c.code || '').toLowerCase().includes(q) || (c.telephone || '').includes(q));
});
const clientChoisi = computed(() => donnees.value.clients.find((c) => c.id === f.client_id));
const formatDe = (l) => donnees.value.formats.find((x) => x.id === l.format_id);
// Note 8 : équivalence en colis (on vend toujours à l'unité)
const colis = (l) => (l.article_id && l.format_id ? texteColis(l.quantite, colisagePour(articleDe(l)?.produit_id, l.format_id), i18n.locale === 'ar') : '');
const estLibre = (l) => formatDe(l)?.poids_kg === null;
// Note 10 : le prix du tarif pré-remplit la case « Prix unitaire », que l'on peut modifier.
const tarif = (l) => (l.article_id && formatDe(l) && f.client_id) ? prix(f.client_id, l.article_id, formatDe(l), l.poids_unitaire_kg) : null;
const pu = (l) => (l.prix_saisi !== null && l.prix_saisi !== '' && l.prix_saisi !== undefined) ? Number(l.prix_saisi) : tarif(l);
const remiseMax = computed(() => Number(auth.user.droits?.remise_max_pct ?? 0));
// Baisse totale par rapport au tarif (prix modifié + remise), en %
function baisse(l) {
    const tr = tarif(l);
    if (!tr || pu(l) === null) return 0;
    return (1 - (pu(l) * (1 - (l.remise_pct || 0) / 100)) / tr) * 100;
}
const aValider = (l) => auth.user.role !== 'admin' && pu(l) !== null && (tarif(l) === null || baisse(l) > remiseMax.value + 0.001);
function changerPrix(l, v) { l.prix_saisi = v === '' || v === null ? null : v; }
const montant = (l) => Math.round((pu(l) ?? 0) * (l.quantite || 0) * (1 - (l.remise_pct || 0) / 100) * 100) / 100;
const total = computed(() => f.lignes.reduce((s, l) => s + montant(l), 0));
const depassement = computed(() => {
    const c = clientChoisi.value;
    return c && Number(c.plafond_credit) > 0 && c.solde !== undefined && Number(c.solde) + total.value > Number(c.plafond_credit) && !auth.user.droits.peut_depasser_plafond;
});
// Stock « prêt à vendre » par article et par format (unités : bidons ou pièces).
const stockFrais = ref(null);
const lignesStock = computed(() => stockFrais.value ?? donnees.value.stock ?? null);
const voitStock = computed(() => lignesStock.value !== null);
const parFormat = computed(() => {
    const m = new Map();
    for (const x of lignesStock.value ?? []) {
        const k = `${Number(x.article_id)}-${Number(x.format_id)}`;
        m.set(k, (m.get(k) ?? 0) + Number(x.quantite || 0));
    }
    return m;
});
const parArticle = computed(() => {
    const m = new Map();
    for (const x of lignesStock.value ?? []) m.set(Number(x.article_id), (m.get(Number(x.article_id)) ?? 0) + Number(x.quantite || 0));
    return m;
});
const stockDe = (articleId, formatId) => parFormat.value.get(`${Number(articleId)}-${Number(formatId)}`) ?? 0;
const stockArticle = (articleId) => parArticle.value.get(Number(articleId)) ?? 0;
function stockDispo(l) {
    if (!voitStock.value || !l.article_id || !l.format_id) return null;
    return stockDe(l.article_id, l.format_id);
}
// Un article de négoce se vend à l'unité : on ne propose que le format « Unité » ; une peinture, tous les autres.
const articleDe = (l) => donnees.value.articles.find((a) => a.id === l.article_id);
function formatsLigne(l) {
    const negoce = articleDe(l)?.nature === 'negoce';
    // Note 9 : seulement les formats prévus pour ce produit (tous s'il n'a pas de liste)
    return formatsPour(articleDe(l)?.produit_id, donnees.value.formats).filter((x) => (x.code === 'U') === negoce || stockDe(l.article_id, x.id) > 0);
}
// À la sélection d'un article : si le format choisi n'a pas de stock, prendre celui qui en a le plus.
function choisirArticle(l) {
    l.prix_saisi = null;
    const formats = formatsLigne(l);
    if (!formats.some((x) => x.id === l.format_id)) l.format_id = formats[0]?.id ?? null;
    if (!voitStock.value || stockDe(l.article_id, l.format_id) > 0) return;
    const meilleur = formats.reduce((b, x) => (stockDe(l.article_id, x.id) > stockDe(l.article_id, b?.id) ? x : b), null);
    if (meilleur && stockDe(l.article_id, meilleur.id) > 0) l.format_id = meilleur.id;
}

function ajouter() {
    f.lignes.push({ article_id: null, format_id: donnees.value.formats.find((x) => x.code === '25KG')?.id ?? null, quantite: 1, poids_unitaire_kg: null, remise_pct: null, prix_saisi: null });
}

onMounted(async () => {
    await chargerCache();
    if (!etat.donnees && etat.enLigne) await telecharger();
    // Le cache peut dater de la dernière synchro : en ligne, on relit le stock du moment.
    if (etat.enLigne && etat.donnees?.stock) {
        try { stockFrais.value = await get('stock/synthese'); } catch { /* hors ligne ou refus : on garde le cache */ }
    }
    if (router.currentRoute.value.query.client) f.client_id = Number(router.currentRoute.value.query.client);
    ajouter();
});

async function enregistrer() {
    msg.texte = '';
    if (f.lignes.some((l) => pu(l) === null || pu(l) <= 0)) { Object.assign(msg, { texte: t('Une ligne n\'a pas de prix.'), type: 'erreur' }); return; }
    envoi.value = true;
    try {
        const data = { ...f, date: new Date().toISOString().slice(0, 10), lignes: f.lignes.map(({ prix_saisi, ...l }) => ({ ...l, poids_unitaire_kg: estLibre(l) ? l.poids_unitaire_kg : null, remise_pct: l.remise_pct || 0, prix_unitaire_ttc: prix_saisi !== null && prix_saisi !== '' && prix_saisi !== undefined ? Number(prix_saisi) : null })) };
        const r = await operation('commande', data);
        if (r.horsLigne) {
            alert(t('Enregistré hors ligne : sera envoyé au retour du réseau.'));
            router.push('/');
        } else {
            if (r.resultat.statut === 'en_attente_validation') alert(`${r.resultat.numero} : ${t('En attente de validation')}`);
            router.push(`/commandes/${r.resultat.id}`);
        }
    } catch (e) { Object.assign(msg, { texte: e.message, type: 'erreur' }); } finally { envoi.value = false; }
}
</script>
