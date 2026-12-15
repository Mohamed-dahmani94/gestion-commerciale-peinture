<template>
    <div class="space-y-5 md:space-y-6">
        <!-- En-tête + choix de la période -->
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex-1">
                <h1 class="h1">{{ t('Statistiques') }}</h1>
                <p v-if="s" class="muted mt-1">
                    {{ fmt.date(s.periode.du) }} → {{ fmt.date(s.periode.au) }}
                    <span class="text-slate-400">· {{ t('comparé à') }} {{ fmt.date(s.precedente.du) }} → {{ fmt.date(s.precedente.au) }}</span>
                </p>
            </div>
            <button class="btn-secondary btn-sm no-print" @click="print()"><Icone nom="imprimer" :size="16" />{{ t('Imprimer') }}</button>
        </div>

        <div class="no-print flex flex-wrap items-center gap-2">
            <div class="scroll-fin -mx-3 flex gap-2 overflow-x-auto px-3 pb-1 md:mx-0 md:px-0">
                <button v-for="p in PERIODES" :key="p.k" class="chip flex-none" :class="periode === p.k && 'chip-actif'" @click="choisir(p.k)">{{ t(p.l) }}</button>
            </div>
            <div class="flex items-center gap-2">
                <input v-model="du" type="date" class="input h-9 w-auto text-[13px]" @change="periode = 'perso'; charger()" />
                <span class="text-slate-400">→</span>
                <input v-model="au" type="date" class="input h-9 w-auto text-[13px]" @change="periode = 'perso'; charger()" />
            </div>
        </div>

        <Message :texte="erreur" />

        <div v-if="!s" class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div v-for="i in 4" :key="i" class="card h-32 animate-pulse bg-slate-100/60"></div>
        </div>

        <template v-else>
            <!-- Indicateurs clés -->
            <div class="grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4" :class="charge && 'opacity-60'">
                <StatTuile :label="t('Chiffre d\'affaires TTC')" :valeur="fmt.da0(k.ca_ttc)" icone="argent" :actuel="k.ca_ttc" :precedent="p.ca_ttc" :sous="`${k.nb_bl} BL · ${k.nb_clients} ${t('clients')}`" />
                <StatTuile :label="t('Encaissements')" :valeur="fmt.da0(k.encaissements)" icone="encaissement" teinte="bg-emerald-50 text-emerald-600" :actuel="k.encaissements" :precedent="p.encaissements" />
                <StatTuile :label="t('Quantité vendue')" :valeur="fmt.n(k.kg_vendus, 0)" unite="kg" icone="poids" teinte="bg-sky-50 text-sky-600" :actuel="k.kg_vendus" :precedent="p.kg_vendus" />
                <StatTuile :label="t('Créances clients')" :valeur="fmt.da0(s.creances.total)" icone="clients" teinte="bg-amber-50 text-amber-600" :sous="`${s.creances.nb_clients} ${t('clients doivent de l\'argent')}`" />
            </div>

            <!-- Ventes dans le temps -->
            <div class="grid gap-4 xl:grid-cols-3">
                <section class="card xl:col-span-2">
                    <div class="mb-4 flex items-start gap-3">
                        <div class="flex-1">
                            <h2 class="h2">{{ t('Ventes') }} {{ s.periode.pas === 'mois' ? t('par mois') : t('par jour') }}</h2>
                            <p class="muted">{{ t('Montant TTC des BL, avec et sans facture') }}</p>
                        </div>
                    </div>
                    <GraphColonnes :points="pointsVentes" :series="SERIES_VENTES" :format="fmt.da0" />
                </section>

                <section class="card space-y-5">
                    <div>
                        <h2 class="h2">{{ t('Avec ou sans facture') }}</h2>
                        <p class="muted">{{ t('Part du chiffre d\'affaires') }}</p>
                    </div>
                    <!-- barre 100 % à deux segments, écart de 2px -->
                    <div class="flex h-3 gap-0.5 overflow-hidden rounded-full bg-slate-100">
                        <div v-if="k.ca_facture" class="h-full" :style="{ width: partFacture + '%', background: SERIES_VENTES[0].couleur }"></div>
                        <div v-if="k.ca_non_facture" class="h-full flex-1" :style="{ background: SERIES_VENTES[1].couleur }"></div>
                    </div>
                    <dl class="space-y-3 text-sm">
                        <div v-for="(sv, i) in SERIES_VENTES" :key="sv.cle" class="flex items-center gap-2">
                            <span class="size-2.5 rounded-sm" :style="{ background: sv.couleur }"></span>
                            <dt class="flex-1 text-slate-600">{{ sv.nom }}</dt>
                            <dd class="tabular font-semibold text-slate-900">{{ fmt.da0(i === 0 ? k.ca_facture : k.ca_non_facture) }}</dd>
                            <dd class="tabular w-12 text-end text-slate-500">{{ i === 0 ? partFacture : 100 - partFacture }}%</dd>
                        </div>
                    </dl>
                    <div class="grid grid-cols-2 gap-3 border-t border-slate-100 pt-4">
                        <div>
                            <p class="text-xs text-slate-500">{{ t('Retours') }}</p>
                            <p class="tabular mt-0.5 font-semibold text-slate-900">{{ fmt.da0(k.retours) }}</p>
                            <p class="text-xs text-slate-500"><span class="ltr">{{ k.taux_retour_pct }}%</span> {{ t('du CA') }}</p>
                        </div>
                        <div v-if="k.perte_pct !== null">
                            <p class="text-xs text-slate-500">{{ t('Perte au conditionnement') }}</p>
                            <p class="tabular mt-0.5 font-semibold text-slate-900"><span class="ltr">{{ k.perte_pct }}%</span></p>
                            <p class="text-xs text-slate-500">{{ fmt.n(k.kg_conditionnes, 0) }} kg {{ t('conditionnés') }}</p>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Classements -->
            <div class="grid gap-4 lg:grid-cols-2">
                <section class="card">
                    <h2 class="h2 mb-1">{{ t('Meilleurs clients') }}</h2>
                    <p class="muted mb-4">{{ t('Chiffre d\'affaires TTC sur la période') }}</p>
                    <BarresH :lignes="s.top_clients.map((c) => ({ cle: c.id, label: c.nom, valeur: c.ca, detail: `${c.nb_bl} BL`, to: `/clients/${c.id}` }))" :format="fmt.da0" />
                </section>
                <section class="card">
                    <h2 class="h2 mb-1">{{ t('Articles les plus vendus') }}</h2>
                    <p class="muted mb-4">{{ t('Chiffre d\'affaires TTC sur la période') }}</p>
                    <BarresH :lignes="s.top_articles.map((a) => ({ cle: a.id, label: libelleArticle(a), valeur: a.ca, detail: `${fmt.n(a.kg, 0)} kg`, pastille: a.hex }))" :format="fmt.da0" />
                </section>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <section class="card">
                    <h2 class="h2 mb-1">{{ t('Ventes par format') }}</h2>
                    <p class="muted mb-4">{{ t('Kilos vendus') }}</p>
                    <BarresH :lignes="s.par_format.map((f) => ({ cle: f.id, label: f.libelle, valeur: f.kg, detail: `${fmt.n(f.bidons, 0)} ${t('bidons')}` }))" :format="(v) => fmt.n(v, 0) + ' kg'" />
                </section>
                <section v-if="s.par_commercial.length" class="card">
                    <h2 class="h2 mb-1">{{ t('Par commercial') }}</h2>
                    <p class="muted mb-4">{{ t('Chiffre d\'affaires de son portefeuille clients') }}</p>
                    <BarresH :lignes="s.par_commercial.map((c) => ({ cle: c.id ?? 0, label: c.nom || t('Sans commercial'), valeur: c.ca, detail: `${c.nb_clients} ${t('clients')}` }))" :format="fmt.da0" />
                </section>
                <section v-else class="card">
                    <h2 class="h2 mb-1">{{ t('Créances') }}</h2>
                    <p class="muted mb-4">{{ t('Ce que chaque client doit aujourd\'hui') }}</p>
                    <BarresH :lignes="lignesCreances" :format="fmt.da0" />
                </section>
            </div>

            <div v-if="s.serie_production.length" class="grid gap-4 xl:grid-cols-3">
                <section class="card xl:col-span-2">
                    <h2 class="h2">{{ t('Production') }}</h2>
                    <p class="muted mb-4">{{ t('Kilos conditionnés') }} {{ s.periode.pas === 'mois' ? t('par mois') : t('par jour') }}</p>
                    <GraphColonnes :points="pointsProduction" :series="[{ cle: 'kg', nom: t('Kilos conditionnés'), couleur: '#257de0' }]" :format="(v) => fmt.n(v, 0) + ' kg'" :hauteur="200" />
                </section>
                <section class="card">
                    <h2 class="h2 mb-1">{{ t('Créances') }}</h2>
                    <p class="muted mb-4">{{ t('Ce que chaque client doit aujourd\'hui') }}</p>
                    <BarresH :lignes="lignesCreances" :format="fmt.da0" />
                    <p v-if="s.creances.top.some((c) => c.depasse)" class="mt-4 flex items-center gap-1.5 text-xs text-slate-500">
                        <Icone nom="alerte" :size="14" class="text-red-600" />{{ t('Barre rouge : plafond de crédit dépassé') }}
                    </p>
                </section>
            </div>
        </template>
    </div>
</template>

<script setup>
import { imprimer as imprimerPage } from '../impression';
import { computed, onMounted, ref } from 'vue';
import { get } from '../api';
import { fmt, i18n, t } from '../i18n';
import Message from '../components/Message.vue';
import StatTuile from '../components/StatTuile.vue';
import GraphColonnes from '../components/GraphColonnes.vue';
import BarresH from '../components/BarresH.vue';

const PERIODES = [
    { k: '7j', l: '7 jours' }, { k: '30j', l: '30 jours' }, { k: 'mois', l: 'Ce mois' },
    { k: '3m', l: '3 mois' }, { k: 'annee', l: 'Cette année' }, { k: '12m', l: '12 mois' },
];
// Palette catégorielle validée (ordre fixe) : bleu = avec facture, orange = sans facture
const SERIES_VENTES = [
    { cle: 'facture', nom: t('Avec facture'), couleur: '#257de0' },
    { cle: 'non_facture', nom: t('Sans facture'), couleur: '#f47230' },
];

const s = ref(null);
const charge = ref(false);
const erreur = ref('');
const periode = ref('30j');
const du = ref('');
const au = ref('');

const iso = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
function choisir(k) {
    periode.value = k;
    const fin = new Date();
    const debut = new Date();
    if (k === '7j') debut.setDate(fin.getDate() - 6);
    if (k === '30j') debut.setDate(fin.getDate() - 29);
    if (k === 'mois') debut.setDate(1);
    if (k === '3m') { debut.setMonth(fin.getMonth() - 2); debut.setDate(1); }
    if (k === 'annee') { debut.setMonth(0); debut.setDate(1); }
    if (k === '12m') { debut.setMonth(fin.getMonth() - 11); debut.setDate(1); }
    du.value = iso(debut);
    au.value = iso(fin);
    charger();
}

async function charger() {
    charge.value = true;
    erreur.value = '';
    try {
        s.value = await get('statistiques', { du: du.value, au: au.value });
    } catch (e) {
        erreur.value = e.message;
    } finally {
        charge.value = false;
    }
}

const k = computed(() => s.value.kpis);
const p = computed(() => s.value.kpis_precedents);
const partFacture = computed(() => k.value.ca_ttc ? Math.round((k.value.ca_facture / k.value.ca_ttc) * 100) : 0);

const locale = computed(() => (i18n.locale === 'ar' ? 'ar-DZ' : 'fr-FR'));
function libelleCase(cle, pas) {
    const d = new Date(pas === 'mois' ? cle + '-01' : cle);
    if (pas === 'mois') return { label: d.toLocaleDateString(locale.value, { month: 'long', year: 'numeric' }), court: d.toLocaleDateString('fr-FR', { month: 'short' }) };
    return { label: d.toLocaleDateString(locale.value, { weekday: 'short', day: 'numeric', month: 'short' }), court: d.toLocaleDateString('fr-FR', { day: 'numeric', month: 'numeric' }) };
}
const pointsVentes = computed(() => s.value.serie_ventes.map((x) => ({ ...x, ...libelleCase(x.cle, s.value.periode.pas) })));
const pointsProduction = computed(() => s.value.serie_production.map((x) => ({ ...x, ...libelleCase(x.cle, s.value.periode.pas) })));

const libelleArticle = (a) => (i18n.locale === 'ar' ? `${a.produit_ar || a.produit} — ${a.couleur_ar || a.couleur}` : `${a.produit} — ${a.couleur}`);
const lignesCreances = computed(() => s.value.creances.top.map((c) => ({
    cle: c.id, label: c.nom, valeur: c.solde, to: `/clients/${c.id}`,
    detail: c.depasse ? t('Plafond dépassé') : '',
    couleur: c.depasse ? '#dc3c3d' : '#257de0',
})));

const print = () => imprimerPage();
onMounted(() => choisir('30j'));
</script>
