import { ref } from './ref';
import { etat } from './offline';

/**
 * Notes 8 et 9 : formats prévus par produit et colisage.
 * On vend à l'unité ; le colis est une équivalence affichée : « 2 cartons × 12 + 3 ».
 * Les tables viennent des données de référence (usine, admin) ou du téléchargement hors ligne (terrain).
 */
const table = (cle, cleHorsLigne) => (ref[cle]?.length ? ref[cle] : etat.donnees?.[cleHorsLigne] ?? []);

/** Formats proposés pour un produit : sa liste s'il en a une, sinon tous. */
export function formatsPour(produitId, formats) {
    const prevus = table('produitFormats', 'produit_formats').filter((x) => x.produit_id === produitId);
    return prevus.length ? formats.filter((f) => prevus.some((x) => x.format_id === f.id)) : formats;
}

/** Colisage : celui choisi pour le produit, sinon le premier du format. */
export function colisagePour(produitId, formatId) {
    const cs = table('colisages', 'colisages');
    const choisi = table('produitFormats', 'produit_formats').find((x) => x.produit_id === produitId && x.format_id === formatId)?.colisage_id;
    return (choisi && cs.find((c) => c.id === choisi)) || cs.find((c) => c.format_id === formatId) || null;
}

/** « 2 cartons × 12 + 3 » ; vide si moins d'un colis plein ou pas de colisage. */
export function texteColis(quantite, c, arabe = false) {
    const q = Math.floor(Number(quantite) || 0);
    if (!c || !(c.unites > 1) || q < c.unites) return '';
    const n = Math.floor(q / c.unites);
    const reste = q % c.unites;
    let lib = arabe ? (c.libelle_ar || c.libelle) : c.libelle;
    if (!arabe && n > 1 && !/[sx]$/i.test(lib)) lib += 's';
    return `${n} ${lib.toLowerCase()} × ${c.unites}${reste ? ` + ${reste}` : ''}`;
}
