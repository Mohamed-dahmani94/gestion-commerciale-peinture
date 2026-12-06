import { reactive } from 'vue';
import { get } from './api';
import { db, etat } from './offline';

/** Tables de référence, chargées une fois puis gardées (aussi hors-ligne). */
export const ref = reactive({ articles: [], formats: [], depots: [], emplacements: [], fournisseurs: [], composants: [], produits: [], couleurs: [], charge: false });

export async function chargerRef(force = false) {
    if (ref.charge && !force) return ref;
    const noms = ['articles', 'formats', 'depots', 'emplacements', 'fournisseurs', 'composants', 'produits', 'couleurs'];
    try {
        const res = await Promise.all(noms.map((n) => get(`ref/${n}`)));
        noms.forEach((n, i) => { ref[n] = res[i]; });
        await db.cache.put({ cle: 'ref', valeur: Object.fromEntries(noms.map((n) => [n, ref[n]])) });
    } catch (e) {
        const c = await db.cache.get('ref');
        if (c) Object.assign(ref, c.valeur);
        else if (etat.donnees) { ref.articles = etat.donnees.articles; ref.formats = etat.donnees.formats; }
    }
    ref.charge = true;
    return ref;
}

export function emplacementLibelle(e) {
    if (!e) return '';
    const d = ref.depots.find((x) => x.id === e.depot_id);
    return `${d?.code ?? ''}/${e.code}${e.libelle ? ' — ' + e.libelle : ''}`;
}
