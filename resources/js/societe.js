import { reactive } from 'vue';
import { get } from './api';
import { etat } from './offline';

/** Informations de l'entreprise pour les documents imprimés (gardées aussi hors-ligne). */
export const societe = reactive(JSON.parse(localStorage.getItem('societe') || '{}'));

export function majSociete(s) {
    Object.keys(societe).forEach((k) => delete societe[k]);
    Object.assign(societe, s || {});
    localStorage.setItem('societe', JSON.stringify(societe));
}

export async function chargerSociete() {
    try {
        majSociete(await get('societe'));
    } catch (e) {
        if (etat.donnees?.societe) majSociete(etat.donnees.societe);
    }
    return societe;
}
