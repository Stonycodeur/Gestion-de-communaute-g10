import { useEffect, useRef, useState } from 'react';
import { Copy, Download, FileImage, FileSpreadsheet, FileText, Printer, Send } from 'lucide-react';
import { toPng } from 'html-to-image';
import { alertDialog } from '../lib/dialog';
import { downloadBlob, shareBlob } from '../lib/files';

/** Imprimer, télécharger (PDF, image), exporter les tableaux, copier ou partager N'IMPORTE QUELLE vue de l'application. */
const target = (): HTMLElement => (document.querySelector('.page-content') as HTMLElement) || document.body;
const slug = () => (document.title || 'g10').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') + '-' + new Date().toISOString().slice(0, 10);
const bg = () => getComputedStyle(document.documentElement).getPropertyValue('--surface').trim() || '#ffffff';

async function snapshot(): Promise<string> {
  const el = target(); return toPng(el, { pixelRatio: 2, cacheBust: true, backgroundColor: bg(), filter: n => !(n instanceof HTMLElement && n.dataset.noExport !== undefined) });
}
async function toPdfBlob(): Promise<Blob> {
  const { jsPDF } = await import('jspdf'); const png = await snapshot(); const img = new Image(); img.src = png; await img.decode();
  const pdf = new jsPDF({ unit: 'pt', format: 'a4' }); const pw = pdf.internal.pageSize.getWidth(); const ph = pdf.internal.pageSize.getHeight(); const m = 28; const w = pw - 2 * m; const scale = w / img.width; const sliceH = (ph - 2 * m) / scale;
  const canvas = document.createElement('canvas'); canvas.width = img.width; const ctx = canvas.getContext('2d')!; let y = 0; let first = true;
  while (y < img.height) { const h = Math.min(sliceH, img.height - y); canvas.height = h; ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, h); ctx.drawImage(img, 0, y, img.width, h, 0, 0, img.width, h); if (!first) pdf.addPage(); pdf.addImage(canvas.toDataURL('image/jpeg', 0.92), 'JPEG', m, m, w, h * scale); first = false; y += h; }
  pdf.setProperties({ title: document.title }); return pdf.output('blob');
}
const dataUrlToBlob = async (u: string) => (await fetch(u)).blob();
function tablesToRows(): string[][][] { return Array.from(target().querySelectorAll('table')).map(t => Array.from(t.querySelectorAll('tr')).map(r => Array.from(r.querySelectorAll('th,td')).map(c => (c.textContent || '').replace(/\s+/g, ' ').trim()))).filter(r => r.length > 1); }
const csvOf = (rows: string[][]) => '\uFEFF' + rows.map(r => r.map(v => (/[";\n]/.test(v) ? `"${v.replace(/"/g, '""')}"` : v)).join(';')).join('\r\n');

export default function ViewActions() {
  const [open, setOpen] = useState(false); const [busy, setBusy] = useState(''); const box = useRef<HTMLDivElement>(null);
  useEffect(() => { const h = (e: MouseEvent) => { if (box.current && !box.current.contains(e.target as Node)) setOpen(false); }; document.addEventListener('mousedown', h); return () => document.removeEventListener('mousedown', h); }, []);
  const run = async (key: string, fn: () => Promise<void>) => { setOpen(false); setBusy(key); try { await fn(); } catch (e) { await alertDialog(e instanceof Error ? e.message : 'Action impossible sur cette vue.', { tone: 'error' }); } finally { setBusy(''); } };
  const tables = () => tablesToRows();
  const items: [JSX.Element, string, () => void][] = [
    [<Printer size={15} />, 'Imprimer cette vue', () => { setOpen(false); window.setTimeout(() => window.print(), 80); }],
    [<FileText size={15} />, 'Télécharger en PDF', () => void run('pdf', async () => downloadBlob(await toPdfBlob(), `${slug()}.pdf`))],
    [<FileImage size={15} />, 'Télécharger en image (PNG)', () => void run('png', async () => downloadBlob(await dataUrlToBlob(await snapshot()), `${slug()}.png`))],
    [<FileSpreadsheet size={15} />, 'Exporter les tableaux (Excel/CSV)', () => void run('csv', async () => { const t = tables(); if (!t.length) throw new Error('Cette vue ne contient aucun tableau. Utilisez le bouton « Exporter » de la liste, ou PDF / image.'); t.forEach((rows, i) => downloadBlob(new Blob([csvOf(rows)], { type: 'text/csv;charset=utf-8' }), `${slug()}${t.length > 1 ? '-' + (i + 1) : ''}.csv`)); })],
    [<Copy size={15} />, 'Copier le texte de la vue', () => void run('copy', async () => { await navigator.clipboard.writeText(target().innerText); await alertDialog('Le texte de la vue a été copié dans le presse-papiers.', { tone: 'success', title: 'Copié' }); })],
    [<Send size={15} />, 'Partager…', () => void run('share', async () => { const blob = await toPdfBlob(); const r = await shareBlob(blob, `${slug()}.pdf`, document.title); if (r === 'unsupported') { downloadBlob(blob, `${slug()}.pdf`); await alertDialog('Le partage direct n’est pas disponible ici : le PDF a été téléchargé pour que vous puissiez le transmettre.', { title: 'Partager' }); } })],
  ];
  return <div className="da" ref={box} data-no-export><button className="secondary" onClick={() => setOpen(o => !o)} aria-haspopup="menu" aria-expanded={open} disabled={!!busy}><Download size={16} /> {busy ? 'Préparation…' : 'Vue'}</button>
    {open && <div className="da-menu" role="menu">{items.map(([ic, l, fn]) => <button key={l} role="menuitem" onClick={fn}>{ic}{l}</button>)}</div>}</div>;
}
