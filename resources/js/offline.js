import Dexie from 'dexie';
import { reactive } from 'vue';
import { api, auth, get } from './api';

/**
 * Mode hors-ligne :
 *  - "cache" : la dernière copie des données de /sync/pull (clients, tarifs, BL du jour...)
 *  - "file"  : les opérations saisies sans réseau, envoyées à /sync/push dès que possible
 */
export const db = new Dexie('gestion-peinture');
db.version(1).stores({
    cache: 'cle',
    file: 'uuid, type, statut, cree_le',
});

export const etat = reactive({
    enLigne: navigator.onLine,
    enAttente: 0,
    erreurs: 0,
    derniereMaj: localStorage.getItem('derniereMaj'),
    syncEnCours: false,
    donnees: null, // copie de /sync/pull
});

export function uuid() {
    if (crypto.randomUUID) return crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
    });
}

async function compter() {
    etat.enAttente = await db.file.where('statut').equals('attente').count();
    etat.erreurs = await db.file.where('statut').equals('erreur').count();
}

export async function chargerCache() {
    const c = await db.cache.get('pull');
    etat.donnees = c?.valeur ?? null;
    await compter();
}

/** Télécharge les données de travail (à faire avant de partir en tournée). */
export async function telecharger() {
    const d = await get('sync/pull');
    await db.cache.put({ cle: 'pull', valeur: d });
    etat.donnees = d;
    if (d.societe) localStorage.setItem('societe', JSON.stringify(d.societe));
    etat.derniereMaj = d.genere_le;
    localStorage.setItem('derniereMaj', d.genere_le);
    return d;
}

/**
 * Enregistre une opération : envoyée tout de suite si le réseau est là,
 * sinon mise en file. Retourne { horsLigne, resultat }.
 */
export async function operation(type, data) {
    const op = { uuid: data.uuid || uuid(), type, data: { ...data }, statut: 'attente', cree_le: new Date().toISOString(), erreur: null };
    op.data.uuid = op.uuid;
    await db.file.put(op);
    await compter();
    if (etat.enLigne) {
        const r = await envoyer();
        const res = r?.find((x) => x.uuid === op.uuid);
        if (res) {
            if (!res.ok) throw new Error(res.erreur);
            return { horsLigne: false, resultat: res };
        }
    }
    return { horsLigne: true, resultat: null };
}

/** Envoie la file d'attente. */
export async function envoyer() {
    if (etat.syncEnCours || !auth.token) return null;
    const ops = await db.file.where('statut').equals('attente').sortBy('cree_le');
    if (!ops.length) return [];
    etat.syncEnCours = true;
    try {
        const { resultats } = await api('POST', 'sync/push', {
            operations: ops.map((o) => ({ type: o.type, uuid: o.uuid, data: o.data })),
        });
        for (const r of resultats) {
            if (r.ok) await db.file.delete(r.uuid);
            else await db.file.update(r.uuid, { statut: 'erreur', erreur: r.erreur });
        }
        etat.enLigne = true;
        return resultats;
    } catch (e) {
        if (e.status === 0) etat.enLigne = false;
        return null;
    } finally {
        etat.syncEnCours = false;
        await compter();
    }
}

export async function synchroniser() {
    await envoyer();
    if (etat.enLigne) {
        try { await telecharger(); } catch (e) { if (e.status === 0) etat.enLigne = false; }
    }
}

export async function operationsEnErreur() {
    return db.file.where('statut').equals('erreur').toArray();
}

export async function supprimerOperation(id) {
    await db.file.delete(id);
    await compter();
}

export async function reessayer(id) {
    await db.file.update(id, { statut: 'attente', erreur: null });
    await compter();
    return envoyer();
}

window.addEventListener('online', () => { etat.enLigne = true; synchroniser(); });
window.addEventListener('offline', () => { etat.enLigne = false; });
setInterval(() => { if (navigator.onLine && etat.enAttente) envoyer(); }, 60000);
