import { useEffect, useState } from 'react';
import { Download, Printer, Send, X } from 'lucide-react';
import { downloadBlob, extOf, fetchBlob, printBlob, shareBlob } from '../lib/files';
import { alertDialog } from '../lib/dialog';

type Req = { url: string; title: string; name?: string; onForward?: () => void };
let open: ((r: Req) => void) | null = null;
/** Ouvre une pièce (image/PDF) dans la visionneuse intégrée, avec téléchargement, impression et partage. */
export const openFile = (r: Req) => open?.(r);

export function FileViewerHost() {
  const [req, setReq] = useState<Req | null>(null); const [data, setData] = useState<{ blob: Blob; name: string; src: string } | null>(null); const [error, setError] = useState('');
  useEffect(() => { open = r => { setReq(r); setData(null); setError(''); }; return () => { open = null; }; }, []);
  useEffect(() => { if (!req) return; let alive = true; let obj = '';
    fetchBlob(req.url).then(d => { if (!alive) return; obj = URL.createObjectURL(d.blob); setData({ ...d, name: req.name || d.name, src: obj }); }).catch(e => alive && setError(e instanceof Error ? e.message : 'Fichier indisponible.'));
    return () => { alive = false; if (obj) URL.revokeObjectURL(obj); }; }, [req]);
  useEffect(() => { if (!req) return; const k = (e: KeyboardEvent) => { if (e.key === 'Escape') setReq(null); }; window.addEventListener('keydown', k); return () => window.removeEventListener('keydown', k); }, [req]);
  if (!req) return null;
  const isImg = data?.blob.type.startsWith('image/'); const isPdf = data?.blob.type === 'application/pdf' || (data && extOf(data.name) === 'pdf');
  async function share() { if (!data) return; const r = await shareBlob(data.blob, data.name, req!.title); if (r === 'unsupported') await alertDialog('Le partage direct n’est pas disponible sur cet appareil. Téléchargez le fichier pour le transmettre.', { title: 'Partage' }); }
  return <div className="fv-bg" onMouseDown={e => { if (e.target === e.currentTarget) setReq(null); }}><div className="fv" role="dialog" aria-modal="true" aria-label={req.title}>
    <header><b>{req.title}</b><div>
      {data && <><button className="x-btn sm" onClick={() => downloadBlob(data.blob, data.name)}><Download size={14} /> Télécharger</button>
        <button className="x-btn sm" onClick={() => printBlob(data.blob)}><Printer size={14} /> Imprimer</button>
        <button className="x-btn sm" onClick={() => void share()}><Send size={14} /> Partager</button>
        {req.onForward && <button className="x-btn sm" onClick={() => { const f = req.onForward; setReq(null); f?.(); }}><Send size={14} /> Envoyer à une discussion</button>}</>}
      <button className="x-icon" onClick={() => setReq(null)} aria-label="Fermer"><X size={18} /></button></div></header>
    <div className="fv-body">{error ? <p className="x-alert err">{error}</p> : !data ? <p className="x-chart-empty">Chargement…</p> : isImg ? <img src={data.src} alt={req.title} /> : isPdf ? <iframe title={req.title} src={data.src} /> : <div className="x-empty"><p>Aperçu indisponible pour ce format. Utilisez « Télécharger ».</p></div>}</div></div></div>;
}
