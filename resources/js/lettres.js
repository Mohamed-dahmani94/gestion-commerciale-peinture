/**
 * Montant en toutes lettres (français), pour les reçus : 12 500,50 → « douze mille cinq cents dinars et cinquante centimes ».
 * Règles usuelles : vingt et un, soixante et onze, quatre-vingts, deux cents, deux cent un, mille invariable, millions.
 */
const UNITES = ['zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix',
    'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf'];
const DIZAINES = ['', '', 'vingt', 'trente', 'quarante', 'cinquante', 'soixante', 'soixante', 'quatre-vingt', 'quatre-vingt'];

function moinsDeCent(n) {
    if (n < 20) return UNITES[n];
    const d = Math.floor(n / 10);
    let u = n % 10;
    if (d === 7 || d === 9) u += 10; // soixante-dix, quatre-vingt-dix…
    if (u === 0) return d === 8 ? 'quatre-vingts' : DIZAINES[d];
    const lien = (u === 1 || u === 11) && d !== 8 && d !== 9 ? ' et ' : '-';
    return DIZAINES[d] + lien + UNITES[u];
}

function moinsDeMille(n) {
    const c = Math.floor(n / 100);
    const r = n % 100;
    if (!c) return moinsDeCent(r);
    const cents = c === 1 ? 'cent' : `${UNITES[c]} cent${r === 0 ? 's' : ''}`;
    return r ? `${cents} ${moinsDeCent(r)}` : cents;
}

export function nombreEnLettres(n) {
    n = Math.floor(Math.abs(n));
    if (n === 0) return 'zéro';
    const parties = [];
    const milliards = Math.floor(n / 1e9);
    const millions = Math.floor((n % 1e9) / 1e6);
    const milliers = Math.floor((n % 1e6) / 1000);
    const reste = n % 1000;
    if (milliards) parties.push(`${moinsDeMille(milliards)} milliard${milliards > 1 ? 's' : ''}`);
    if (millions) parties.push(`${moinsDeMille(millions)} million${millions > 1 ? 's' : ''}`);
    // « mille » est invariable ; « quatre-vingts » et « deux cents » perdent leur s devant mille
    if (milliers) parties.push(milliers === 1 ? 'mille' : `${moinsDeMille(milliers).replace(/(vingt|cent)s$/, '$1')} mille`);
    if (reste) parties.push(moinsDeMille(reste));
    return parties.join(' ');
}

export function montantEnLettres(montant, devise = 'dinars', sous = 'centimes') {
    const total = Math.round(Math.abs(Number(montant) || 0) * 100);
    const entier = Math.floor(total / 100);
    const cts = total % 100;
    const txt = `${nombreEnLettres(entier)} ${entier > 1 ? devise : devise.replace(/s$/, '')}`;
    const phrase = cts ? `${txt} et ${nombreEnLettres(cts)} ${sous}` : txt;
    return phrase.charAt(0).toUpperCase() + phrase.slice(1);
}
