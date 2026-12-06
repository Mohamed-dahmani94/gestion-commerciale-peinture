import { computed } from 'vue';
import { etat } from './offline';

/** Données de terrain issues du dernier téléchargement (utilisables sans réseau). */
export const donnees = computed(() => etat.donnees ?? { clients: [], articles: [], formats: [], tarifs: [], bons_livraison: [], lots_livres: [] });

export function client(id) {
    return donnees.value.clients.find((c) => c.id === Number(id));
}

/** Prix TTC d'un bidon pour le client : prix spécial, sinon prix de base. Format libre : prix au kg × poids. */
export function prix(clientId, articleId, format, poidsLibre) {
    const t = donnees.value.tarifs ?? [];
    const special = t.find((x) => x.client_id === clientId && x.article_id === articleId && x.format_id === format.id);
    const base = t.find((x) => x.client_id === null && x.article_id === articleId && x.format_id === format.id);
    const p = Number((special ?? base)?.prix_ttc ?? NaN);
    if (Number.isNaN(p)) return null;
    return format.poids_kg === null ? Math.round(p * Number(poidsLibre || 0) * 100) / 100 : p;
}
