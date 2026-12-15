<template>
    <div v-if="e">
        <div class="no-print card mb-4 flex flex-wrap items-end gap-3">
            <div>
                <label class="label">{{ t('Type') }}</label>
                <select v-model="modele" class="input">
                    <option value="thermique">Imprimante étiquettes 100 × 60 mm</option>
                    <option value="a4">A4 — 2 × 7 (105 × 42 mm)</option>
                </select>
            </div>
            <div>
                <label class="label">{{ t('Quantité') }}</label>
                <input v-model.number="nb" type="number" min="1" class="input w-24" />
            </div>
            <div>
                <label class="label">{{ t('Langue') }}</label>
                <select v-model="langue" class="input"><option value="fr">Français</option><option value="ar">العربية</option><option value="fr+ar">FR + AR</option></select>
            </div>
            <button class="btn-primary" @click="imprimer"><Icone nom="imprimer" :size="16" /> {{ t('Imprimer les étiquettes') }}</button>
        </div>

        <component :is="'style'">{{ cssPage }}</component>
        <div :class="modele === 'a4' ? 'planche-a4' : ''">
            <div v-for="i in nb" :key="i" class="etiquette" :class="modele">
                <div class="qr"><img :src="qr" alt="QR" /></div>
                <div class="infos">
                    <div class="societe"><img v-if="e.societe.logo" :src="e.societe.logo" alt="" class="logo" /><span>{{ langue === 'ar' ? (e.societe.nom_ar || e.societe.nom) : e.societe.nom }}</span><span v-if="e.societe.telephone" dir="ltr"> · {{ e.societe.telephone }}</span></div>
                    <div class="produit">
                        <span class="pastille" :style="{ background: e.couleur_hex || '#fff' }"></span>
                        <span v-if="langue !== 'ar'">{{ e.produit }} — {{ e.couleur }}</span>
                        <span v-if="langue === 'fr+ar'"> / </span>
                        <span v-if="langue !== 'fr'" dir="rtl">{{ e.produit_ar || e.produit }} — {{ e.couleur_ar || e.couleur }}</span>
                    </div>
                    <div class="poids">{{ fmt.n(e.poids_unitaire_kg) }} kg</div>
                    <div class="ligne">LOT <b>{{ e.numero }}</b></div>
                    <div class="ligne">Fab. {{ fmt.date(e.date_fabrication) }} · DLU <b>{{ fmt.date(e.dlu) || '—' }}</b></div>
                    <img class="barcode" :src="barcode" alt="" />
                </div>
            </div>
        </div>
    </div>
    <p v-else>{{ erreur || t('Chargement...') }}</p>
</template>

<script setup>
import { imprimer as imprimerPage } from '../impression';
import { computed, onMounted, ref } from 'vue';
import QRCode from 'qrcode';
import JsBarcode from 'jsbarcode';
import { get } from '../api';

const props = defineProps({ id: [String, Number] });
const e = ref(null);
const erreur = ref('');
const nb = ref(1);
const modele = ref(localStorage.getItem('etiquette_modele') || 'thermique');
const langue = ref('fr+ar');
const qr = ref('');
const barcode = ref('');

onMounted(async () => {
    try {
        e.value = await get(`lots/${props.id}/etiquette`);
        nb.value = e.value.nb_etiquettes;
        qr.value = await QRCode.toDataURL(e.value.code, { margin: 0, width: 300, errorCorrectionLevel: 'M' });
        const c = document.createElement('canvas');
        JsBarcode(c, e.value.code, { format: 'CODE128', displayValue: false, height: 40, margin: 0, width: 2 });
        barcode.value = c.toDataURL('image/png');
    } catch (x) { erreur.value = x.message; }
});

const cssPage = computed(() => modele.value === 'a4'
    ? '@media print { @page { size: A4; margin: 8mm 0 0 0; } }'
    : '@media print { @page { size: 100mm 60mm; margin: 0; } }');

function imprimer() {
    localStorage.setItem('etiquette_modele', modele.value);
    imprimerPage();
}
</script>

<style scoped>
.etiquette { display: flex; gap: 3mm; box-sizing: border-box; background: #fff; color: #000; overflow: hidden; font-family: Arial, 'Noto Sans Arabic', sans-serif; border: 1px dashed #bbb; }
.etiquette.thermique { width: 100mm; height: 60mm; padding: 3mm; margin: 0 auto 4mm; page-break-after: always; }
.etiquette.a4 { width: 105mm; height: 42mm; padding: 2mm 3mm; }
.planche-a4 { display: grid; grid-template-columns: 105mm 105mm; width: 210mm; margin: 0 auto; }
.qr img { width: 30mm; height: 30mm; }
.a4 .qr img { width: 24mm; height: 24mm; }
.infos { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 0.6mm; font-size: 3mm; }
.societe { font-size: 2.6mm; color: #333; display: flex; align-items: center; gap: 1mm; }
.logo { max-height: 5mm; max-width: 18mm; object-fit: contain; }
.produit { font-weight: 700; font-size: 3.6mm; line-height: 1.15; }
.pastille { display: inline-block; width: 3mm; height: 3mm; border: 0.2mm solid #000; vertical-align: middle; margin-inline-end: 1mm; }
.poids { font-size: 7mm; font-weight: 800; line-height: 1; }
.a4 .poids { font-size: 5mm; }
.barcode { height: 9mm; width: 100%; object-fit: fill; margin-top: auto; }
@media print { .etiquette { border: none; } .etiquette.thermique { margin: 0; } }
</style>
