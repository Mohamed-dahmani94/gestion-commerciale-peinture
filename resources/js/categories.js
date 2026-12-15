import { i18n } from './i18n';

/** Note 23 : affichage d'une catégorie de client / fournisseur. */
export const nomCat = (c) => (i18n.locale === 'ar' && c?.nom_ar) || c?.nom || '?';

/** Style d'une pastille de catégorie à partir de sa couleur (#rrggbb). */
export function pastille(c) {
    const coul = /^#[0-9a-f]{6}$/i.test(c?.couleur ?? '') ? c.couleur : '#64748b';
    return { backgroundColor: coul + '1f', color: coul, boxShadow: `inset 0 0 0 1px ${coul}40` };
}
