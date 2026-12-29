import { useEffect, useRef, useState } from 'react';
import { AlertTriangle, CheckCircle2, Info, X } from 'lucide-react';

/** Boîtes de dialogue de l'application (remplacent confirm/alert/prompt du navigateur). Utilisables partout : await confirmDialog('…'). */
type Req =
  | { kind: 'confirm'; title: string; message: string; confirmLabel: string; cancelLabel: string; danger: boolean; resolve: (v: boolean) => void }
  | { kind: 'alert'; title: string; message: string; tone: 'info' | 'success' | 'error'; resolve: () => void }
  | { kind: 'prompt'; title: string; message: string; placeholder: string; initial: string; confirmLabel: string; resolve: (v: string | null) => void };
type Listener = (r: Req) => void;
let listener: Listener | null = null; const queue: Req[] = [];
const push = (r: Req) => { if (listener) listener(r); else queue.push(r); };

export const confirmDialog = (message: string, o: { title?: string; confirmLabel?: string; cancelLabel?: string; danger?: boolean } = {}) =>
  new Promise<boolean>(resolve => push({ kind: 'confirm', title: o.title || 'Confirmation', message, confirmLabel: o.confirmLabel || 'Confirmer', cancelLabel: o.cancelLabel || 'Annuler', danger: o.danger ?? /supprim|retir|révoqu|quitt|annul|remplac|restaur/i.test(message), resolve }));
export const alertDialog = (message: string, o: { title?: string; tone?: 'info' | 'success' | 'error' } = {}) =>
  new Promise<void>(resolve => push({ kind: 'alert', title: o.title || (o.tone === 'error' ? 'Erreur' : 'Information'), message, tone: o.tone || 'info', resolve }));
export const promptDialog = (message: string, o: { title?: string; placeholder?: string; initial?: string; confirmLabel?: string } = {}) =>
  new Promise<string | null>(resolve => push({ kind: 'prompt', title: o.title || 'Saisie requise', message, placeholder: o.placeholder || '', initial: o.initial || '', confirmLabel: o.confirmLabel || 'Valider', resolve }));

export function DialogHost() {
  const [cur, setCur] = useState<Req | null>(null); const [val, setVal] = useState(''); const ok = useRef<HTMLButtonElement>(null);
  useEffect(() => { listener = r => setCur(c => { if (c) { queue.push(r); return c; } return r; }); const first = queue.shift(); if (first) setCur(first); return () => { listener = null; }; }, []);
  const close = (fn: (r: Req) => void) => { if (!cur) return; fn(cur); const next = queue.shift(); setCur(next || null); setVal(next?.kind === 'prompt' ? next.initial : ''); };
  useEffect(() => { if (cur?.kind === 'prompt') setVal(cur.initial); window.setTimeout(() => ok.current?.focus(), 30); }, [cur]);
  useEffect(() => {
    if (!cur) return;
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') cancel(); };
    window.addEventListener('keydown', k); return () => window.removeEventListener('keydown', k);
  });
  function cancel() { close(r => { if (r.kind === 'confirm') r.resolve(false); else if (r.kind === 'prompt') r.resolve(null); else r.resolve(); }); }
  function accept() { close(r => { if (r.kind === 'confirm') r.resolve(true); else if (r.kind === 'prompt') r.resolve(val); else r.resolve(); }); }
  if (!cur) return null;
  const tone = cur.kind === 'alert' ? cur.tone : cur.kind === 'confirm' && cur.danger ? 'error' : 'info';
  const Icon = tone === 'error' ? AlertTriangle : tone === 'success' ? CheckCircle2 : Info;
  return <div className="dlg-bg" role="presentation" onMouseDown={e => { if (e.target === e.currentTarget) cancel(); }}>
    <div className="dlg" role={cur.kind === 'alert' ? 'alertdialog' : 'dialog'} aria-modal="true" aria-label={cur.title}>
      <button className="dlg-x" onClick={cancel} aria-label="Fermer"><X size={16} /></button>
      <div className={`dlg-ic ${tone}`}><Icon size={22} /></div>
      <h3>{cur.title}</h3><p>{cur.message}</p>
      {cur.kind === 'prompt' && <input className="dlg-input" autoFocus value={val} placeholder={cur.placeholder} onChange={e => setVal(e.target.value)} onKeyDown={e => { if (e.key === 'Enter') accept(); }} />}
      <div className="dlg-actions">
        {cur.kind !== 'alert' && <button className="x-btn" onClick={cancel}>{cur.kind === 'confirm' ? cur.cancelLabel : 'Annuler'}</button>}
        <button ref={ok} className={`x-btn ${cur.kind === 'confirm' && cur.danger ? 'danger solid' : 'primary'}`} onClick={accept}>{cur.kind === 'confirm' ? cur.confirmLabel : cur.kind === 'prompt' ? cur.confirmLabel : 'Compris'}</button></div>
    </div></div>;
}
