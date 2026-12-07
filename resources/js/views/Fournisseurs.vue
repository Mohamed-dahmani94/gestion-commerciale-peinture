<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex-1">
                <h1 class="h1">{{ t('Fournisseurs') }}</h1>
                <p v-if="liste" class="muted mt-1">{{ liste.length }} {{ t('fournisseurs') }} · {{ t('on leur doit') }} <b class="tabular text-slate-700">{{ fmt.da0(totalDu) }}</b></p>
            </div>
            <button class="btn-primary" @click="nouveau = true"><Icone nom="plus" :size="18" />{{ t('Nouveau fournisseur') }}</button>
        </div>

        <div class="relative">
            <Icone nom="recherche" :size="18" class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input v-model="q" class="input ps-10" :placeholder="t('Nom, code ou téléphone')" />
        </div>

        <div v-if="!liste" class="grid gap-3 md:grid-cols-2 xl:grid-cols-3"><div v-for="i in 3" :key="i" class="card h-36 animate-pulse bg-slate-100/60"></div></div>
        <p v-else-if="!filtres.length" class="card py-10 text-center text-sm text-slate-400">{{ t('Aucun fournisseur') }}</p>
        <div v-else class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            <router-link v-for="f in filtres" :key="f.id" :to="`/fournisseurs/${f.id}`" class="card card-hover flex flex-col gap-4" :class="!f.actif && 'opacity-60'">
                <div class="flex items-center gap-3">
                    <Avatar :nom="f.raison_sociale" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold text-slate-900">{{ f.raison_sociale }}</p>
                        <p class="truncate text-xs text-slate-500"><span class="font-mono">{{ f.code }}</span><template v-if="f.telephone"> · <span class="ltr">{{ f.telephone }}</span></template></p>
                    </div>
                    <span v-if="!f.actif" class="badge bg-slate-100 text-slate-500">{{ t('Inactif') }}</span>
                </div>
                <div class="grid grid-cols-3 gap-2 border-t border-slate-100 pt-3 text-xs">
                    <div><p class="text-slate-500">{{ t('Achats') }}</p><p class="tabular mt-0.5 font-semibold text-slate-800">{{ fmt.da0(f.compte.achats) }}</p></div>
                    <div><p class="text-slate-500">{{ t('Payé') }}</p><p class="tabular mt-0.5 font-semibold text-slate-800">{{ fmt.da0(f.compte.paiements) }}</p></div>
                    <div class="text-end"><p class="text-slate-500">{{ t('Solde') }}</p><p class="tabular mt-0.5 font-semibold" :class="f.compte.solde > 0 ? 'text-red-700' : 'text-emerald-700'">{{ fmt.da0(f.compte.solde) }}</p></div>
                </div>
                <p class="-mt-2 text-xs text-slate-400">{{ f.receptions_count }} {{ t('réceptions') }}<template v-if="f.receptions_max_date"> · {{ t('dernière le') }} {{ fmt.date(f.receptions_max_date) }}</template></p>
            </router-link>
        </div>

        <Fenetre :ouvert="nouveau" :titre="t('Nouveau fournisseur')" @fermer="nouveau = false">
            <FormFournisseur v-if="nouveau" @fait="(f) => $router.push(`/fournisseurs/${f.id}`)" />
        </Fenetre>
    </div>
</template>
<script setup>
import { computed, onMounted, ref } from 'vue';
import { get } from '../api';
import { t } from '../i18n';
import Avatar from '../components/Avatar.vue';
import Fenetre from '../components/Fenetre.vue';
import FormFournisseur from '../components/FormFournisseur.vue';

const liste = ref(null);
const q = ref('');
const nouveau = ref(false);
const filtres = computed(() => {
    const s = q.value.toLowerCase();
    return (liste.value ?? []).filter((f) => !s || f.raison_sociale.toLowerCase().includes(s) || f.code.toLowerCase().includes(s) || (f.telephone || '').includes(s));
});
const totalDu = computed(() => (liste.value ?? []).reduce((n, f) => n + Math.max(0, f.compte.solde), 0));
onMounted(async () => { liste.value = await get('fournisseurs'); });
</script>
