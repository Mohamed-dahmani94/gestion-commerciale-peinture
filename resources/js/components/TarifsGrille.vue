<template>
    <div class="space-y-2">
        <div class="card flex flex-wrap items-end gap-2">
            <div class="flex-1">
                <label class="label">{{ t('Tarifs') }}</label>
                <select v-model="clientId" class="input" @change="charger">
                    <option :value="null">{{ t('Prix de base') }} ({{ t('Tous') }})</option>
                    <option v-for="c in clients" :key="c.id" :value="c.id">{{ t('Prix spécial') }} : {{ c.nom }} ({{ c.code }})</option>
                </select>
            </div>
            <button class="btn-primary" :disabled="envoi" @click="enregistrer">{{ t('Enregistrer') }}</button>
        </div>
        <p class="text-xs text-slate-500">Prix TTC par bidon. Format libre : prix au kg. <template v-if="clientId">Case vide = prix de base (en gris).</template></p>
        <Message :texte="msg.texte" :type="msg.type" />
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ t('Article') }}</th><th v-for="f in ref.formats" :key="f.id">{{ f.libelle }}</th></tr></thead>
                <tbody>
                    <tr v-for="a in ref.articles.filter((x) => x.nature !== 'matiere')" :key="a.id">
                        <td class="whitespace-nowrap">{{ articleLibelle(a) }}</td>
                        <td v-for="f in ref.formats" :key="f.id">
                            <input v-model="grille[`${a.id}-${f.id}`]" type="number" min="0" step="0.01" class="input w-28 px-2 py-1" :placeholder="clientId ? base[`${a.id}-${f.id}`] ?? '' : ''" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<script setup>
import { onMounted, reactive, ref as vref } from 'vue';
import { get, put } from '../api';
import { t } from '../i18n';
import { chargerRef, ref } from '../ref';
import Message from './Message.vue';

const clientId = vref(null);
const clients = vref([]);
const grille = reactive({});
const base = reactive({});
const initial = {};
const envoi = vref(false);
const msg = reactive({ texte: '', type: 'ok' });

async function charger() {
    const rows = await get('tarifs', { client_id: clientId.value });
    for (const k of Object.keys(grille)) delete grille[k];
    for (const k of Object.keys(base)) delete base[k];
    for (const r of rows) {
        const k = `${r.article_id}-${r.format_id}`;
        if (r.client_id === null) base[k] = Number(r.prix_ttc);
        if (r.client_id === clientId.value) grille[k] = Number(r.prix_ttc);
    }
    Object.keys(initial).forEach((k) => delete initial[k]);
    Object.assign(initial, { ...grille });
}

async function enregistrer() {
    envoi.value = true;
    msg.texte = '';
    const cles = new Set([...Object.keys(grille), ...Object.keys(initial)]);
    const tarifs = [...cles].filter((k) => String(grille[k] ?? '') !== String(initial[k] ?? '')).map((k) => {
        const [article_id, format_id] = k.split('-').map(Number);
        const v = grille[k];
        return { article_id, format_id, prix_ttc: v === '' || v === undefined || v === null ? null : Number(v) };
    });
    try {
        if (tarifs.length) await (clientId.value ? put(`clients/${clientId.value}/tarifs`, { tarifs }) : put('tarifs', { tarifs }));
        Object.assign(msg, { texte: `${t('Enregistré')} (${tarifs.length})`, type: 'ok' });
        await charger();
    } catch (e) { Object.assign(msg, { texte: e.message, type: 'erreur' }); } finally { envoi.value = false; }
}

onMounted(async () => { await chargerRef(); clients.value = await get('clients'); charger(); });
</script>
