/**
 * Export CSV (séparateur « ; », BOM pour Excel).
 * Une cellule qui commence par = + - @ est préfixée d'une apostrophe : Excel ne l'exécute pas comme formule.
 * Les nombres restent des nombres.
 */
export function cellule(v) {
    if (v === null || v === undefined) return '""';
    if (typeof v === 'number') return String(v).replace('.', ',');
    let s = String(v);
    if (/^[=+\-@\t\r]/.test(s)) s = "'" + s;
    return `"${s.replace(/"/g, '""')}"`;
}

export function telechargerCsv(nom, entetes, lignes) {
    const csv = [entetes, ...lignes].map((r) => r.map(cellule).join(';')).join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
    a.download = `${nom}-${new Date().toISOString().slice(0, 10)}.csv`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}
