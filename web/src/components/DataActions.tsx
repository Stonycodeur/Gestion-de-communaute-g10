import { useEffect, useRef, useState } from 'react';
import { Copy, Download, FileSpreadsheet, FileText, Printer, Send } from 'lucide-react';
import { alertDialog } from '../lib/dialog';
import { downloadBlob, shareBlob } from '../lib/files';

export type Col<T> = { label: string; get: (r: T) => string | number | null | undefined };
const esc = (v: unknown) => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const csvCell = (v: unknown) => { let s = String(v ?? ''); if (/^[=+\-@]/.test(s)) s = "'" + s; return /[";\n\r]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s; };

/** Menu « Exporter / Imprimer / Partager » réutilisable sur toute liste de données (CSV, Excel, JSON, PDF via impression, partage, copie). */
export default function DataActions<T>({ title, filename, columns, rows, disabled }: { title: string; filename: string; columns: Col<T>[]; rows: T[]; disabled?: boolean }) {
  const [open, setOpen] = useState(false); const box = useRef<HTMLDivElement>(null);
  useEffect(() => { const h = (e: MouseEvent) => { if (box.current && !box.current.contains(e.target as Node)) setOpen(false); }; document.addEventListener('mousedown', h); return () => document.removeEventListener('mousedown', h); }, []);
  const matrix = () => [columns.map(c => c.label), ...rows.map(r => columns.map(c => c.get(r) ?? ''))];
  const csv = () => new Blob(['\uFEFF' + matrix().map(l => l.map(csvCell).join(';')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
  const html = () => `<table border="1"><thead><tr>${columns.map(c => `<th>${esc(c.label)}</th>`).join('')}</tr></thead><tbody>${rows.map(r => `<tr>${columns.map(c => `<td>${esc(c.get(r))}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
  const excel = () => new Blob([`<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="utf-8"></head><body>${html()}</body></html>`], { type: 'application/vnd.ms-excel' });
  const json = () => new Blob([JSON.stringify(rows.map(r => Object.fromEntries(columns.map(c => [c.label, c.get(r) ?? null]))), null, 2)], { type: 'application/json' });
  function print() {
    const f = document.createElement('iframe'); f.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0'; document.body.appendChild(f); const d = f.contentDocument!;
    d.open(); d.write(`<!doctype html><html><head><meta charset="utf-8"><title>${esc(title)}</title><style>body{font:12px system-ui,sans-serif;margin:24px;color:#111}h1{font-size:18px}small{color:#666}table{border-collapse:collapse;width:100%;margin-top:12px}th,td{border:1px solid #ccc;padding:6px 8px;text-align:left;vertical-align:top}th{background:#f1f2f7}</style></head><body><h1>${esc(title)}</h1><small>G10 International Community - ${new Date().toLocaleString()} - ${rows.length} ligne(s)</small>${html()}</body></html>`); d.close();
    window.setTimeout(() => { f.contentWindow?.focus(); f.contentWindow?.print(); window.setTimeout(() => f.remove(), 60000); }, 250);
  }
  async function share() {
    const blob = csv(); const r = await shareBlob(blob, `${filename}.csv`, title);
    if (r === 'unsupported') { try { await navigator.clipboard.writeText(matrix().map(l => l.join('\t')).join('\n')); await alertDialog('Le partage direct n’est pas disponible ici : les données ont été copiées dans le presse-papiers (collez-les dans un e-mail ou un tableur).', { title: 'Partager', tone: 'success' }); } catch { downloadBlob(blob, `${filename}.csv`); } }
  }
  async function copy() { try { await navigator.clipboard.writeText(matrix().map(l => l.join('\t')).join('\n')); await alertDialog('Données copiées : collez-les dans un tableur ou un document.', { title: 'Copié', tone: 'success' }); } catch { await alertDialog('Copie impossible sur ce navigateur.', { tone: 'error' }); } }
  const items: [JSX.Element, string, () => void][] = [[<FileSpreadsheet size={15} />, 'Excel (.xls)', () => downloadBlob(excel(), `${filename}.xls`)], [<Download size={15} />, 'CSV (.csv)', () => downloadBlob(csv(), `${filename}.csv`)], [<FileText size={15} />, 'JSON (.json)', () => downloadBlob(json(), `${filename}.json`)],
    [<Printer size={15} />, 'Imprimer / PDF', print], [<Send size={15} />, 'Partager…', () => void share()], [<Copy size={15} />, 'Copier le tableau', () => void copy()]];
  return <div className="da" ref={box}><button className="x-btn" disabled={disabled || rows.length === 0} onClick={() => setOpen(o => !o)} aria-haspopup="menu" aria-expanded={open}><Download size={15} /> Exporter</button>
    {open && <div className="da-menu" role="menu">{items.map(([ic, l, fn]) => <button key={l} role="menuitem" onClick={() => { setOpen(false); fn(); }}>{ic}{l}</button>)}</div>}</div>;
}
