import { reactive } from 'vue';

/**
 * Impression robuste.
 * window.print() ne fait rien, sans erreur, dans certains navigateurs de téléphone :
 * navigateurs intégrés (WhatsApp, Facebook, Messenger…), vues web d'applications, cadres.
 * On détecte l'absence de la boîte d'impression ; dans ce cas on propose un PDF de la page,
 * à partager ou télécharger, que le téléphone sait imprimer.
 */
export const secours = reactive({ visible: false, enCours: false, erreur: '', nom: 'document' });

let ouverte = false;
window.addEventListener('beforeprint', () => { ouverte = true; });
const mq = window.matchMedia?.('print');
mq?.addEventListener?.('change', (e) => { if (e.matches) ouverte = true; });

/** Navigateurs dans lesquels window.print() est connu pour ne rien faire. */
function impressionImpossible() {
    const ua = navigator.userAgent || '';
    if (/FBAN|FBAV|FB_IAB|Instagram|WhatsApp|Messenger|Line\/|MicroMessenger|Snapchat|TikTok|; wv\)/i.test(ua)) return true;
    try { if (window.self !== window.top) return true; } catch { return true; }
    return typeof window.print !== 'function';
}

export function imprimer(nom) {
    nom ||= location.pathname.split('/').filter(Boolean).join('-') || 'document';
    secours.nom = nom;
    secours.erreur = '';
    if (impressionImpossible()) { secours.visible = true; return; }
    ouverte = false;
    const debut = Date.now();
    try { window.print(); } catch { secours.visible = true; return; }
    // Sur ordinateur, print() bloque jusqu'à la fermeture de la boîte : rien à faire.
    if (ouverte || Date.now() - debut > 800) return;
    // Sur téléphone, la boîte s'ouvre un peu après : sans signe de vie, on propose le PDF.
    setTimeout(() => { if (!ouverte) secours.visible = true; }, 1500);
}

/** Fabrique un PDF A4 de la zone imprimable de la page (ce qui n'est pas .no-print). */
export async function genererPdf() {
    secours.enCours = true;
    secours.erreur = '';
    const html = document.documentElement;
    try {
        const [{ default: html2canvas }, { jsPDF }] = await Promise.all([import('html2canvas-pro'), import('jspdf')]);
        const zone = document.querySelector('main') || document.body;
        html.classList.add('mode-impression');
        await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
        // .mode-impression : mêmes règles que @media print, zone élargie à ~A4 (800 px)
        const canvas = await html2canvas(zone, { scale: 2, backgroundColor: '#ffffff', useCORS: true, logging: false });
        const pdf = new jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' });
        const marge = 8;
        const pageL = 210 - 2 * marge;
        const pageH = 297 - 2 * marge;
        const hauteurPage = Math.floor(canvas.width * (pageH / pageL)); // en pixels du canvas
        for (let y = 0, n = 0; y < canvas.height; y += hauteurPage, n++) {
            const h = Math.min(hauteurPage, canvas.height - y);
            const morceau = document.createElement('canvas');
            morceau.width = canvas.width;
            morceau.height = h;
            morceau.getContext('2d').drawImage(canvas, 0, y, canvas.width, h, 0, 0, canvas.width, h);
            if (n) pdf.addPage();
            pdf.addImage(morceau.toDataURL('image/jpeg', 0.92), 'JPEG', marge, marge, pageL, (h * pageL) / canvas.width);
        }
        const fichier = `${secours.nom}.pdf`.replace(/[^\w.\-]+/g, '_');
        const blob = pdf.output('blob');
        const f = new File([blob], fichier, { type: 'application/pdf' });
        if (navigator.canShare?.({ files: [f] })) {
            try { await navigator.share({ files: [f], title: secours.nom }); secours.visible = false; return; } catch (e) { if (e?.name === 'AbortError') return; }
        }
        const url = URL.createObjectURL(blob);
        const a = Object.assign(document.createElement('a'), { href: url, download: fichier });
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 60000);
        secours.visible = false;
    } catch (e) {
        secours.erreur = e?.message || String(e);
    } finally {
        html.classList.remove('mode-impression');
        secours.enCours = false;
    }
}

/** Android : rouvrir la page dans Chrome (hors du navigateur intégré). */
export function lienChrome() {
    if (!/Android/i.test(navigator.userAgent)) return null;
    const u = new URL(location.href);
    return `intent://${u.host}${u.pathname}${u.search}#Intent;scheme=${u.protocol.replace(':', '')};package=com.android.chrome;end`;
}
