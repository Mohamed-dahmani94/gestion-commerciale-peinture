import { reactive } from 'vue';
import { get } from './api';
import { db, etat } from './offline';

/** Tables de référence, chargées une fois puis gardées (aussi hors-ligne). */
export const ref = reactive({
    articles: [], formats: [], depots: [], emplacements: [], fournisseurs: [], composants: [], produits: [], couleurs: [],
    colisages: [], produitFormats: [], emplacementsDefaut: [], charge: false,
});
// Clé dans « ref » -> ressource de l'API
const TABLES = {
    articles: 'articles', formats: 'formats', depots: 'depots', emplacements: 'emplacements', fournisseurs: 'fournisseurs', composants: 'composants',
    produits: 'produits', couleurs: 'couleurs', colisages: 'colisages', produitFormats: 'produit-formats', emplacementsDefaut: 'emplacements-defaut',
};

// Rechargées si elles ont plus d'une minute : un article créé dans Paramètres apparaît partout sans recharger la page.
const FRAICHEUR_MS = 60_000;
let chargeLe = 0;

export async function chargerRef(force = false) {
    if (ref.charge && !force && Date.now() - chargeLe < FRAICHEUR_MS) return ref;
    const noms = Object.keys(TABLES);
    try {
        // Chaque table séparément : une table en échec (réseau lent) ne fait pas perdre les autres
        const res = await Promise.allSettled(noms.map((n) => get(`ref/${TABLES[n]}`)));
        if (res.every((r) => r.status === 'rejected')) throw res[0].reason;
        noms.forEach((n, i) => { if (res[i].status === 'fulfilled') ref[n] = res[i].value; });
        if (res.every((r) => r.status === 'fulfilled')) {
            chargeLe = Date.now();
            await db.cache.put({ cle: 'ref', valeur: Object.fromEntries(noms.map((n) => [n, ref[n]])) });
        }
    } catch (e) {
        // Hors ligne : on garde ce qui est déjà en mémoire, sinon la dernière copie complète.
        // Jamais les articles des données de vente, qui excluent les matières premières.
        if (!ref.charge) {
            const c = await db.cache.get('ref');
            if (c) Object.assign(ref, c.valeur);
            else if (etat.donnees) ref.formats = etat.donnees.formats;
        }
    }
    ref.charge = true;
    return ref;
}

export function emplacementLibelle(e) {
    if (!e) return '';
    const d = ref.depots.find((x) => x.id === e.depot_id);
    return `${d?.code ?? ''}/${e.code}${e.libelle ? ' — ' + e.libelle : ''}`;
}

/** Note 2 : emplacement fixe d'un article (et format) dans un dépôt ; celui sans format sert pour tous les formats. */
export function emplacementDefaut(articleId, formatId, depotId) {
    const l = ref.emplacementsDefaut.filter((x) => x.article_id === articleId && (!depotId || x.depot_id === depotId));
    const e = l.find((x) => x.format_id === (formatId ?? null)) ?? l.find((x) => x.format_id === null);
    return e?.emplacement_id ?? null;
}
