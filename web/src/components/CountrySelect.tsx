import { useEffect, useMemo, useRef, useState } from 'react';
import { ChevronDown, Search } from 'lucide-react';

export type CountryOpt = { code: string; name: string; dial?: string; flag?: string };
/** Drapeau exact du pays (code ISO 3166-1 alpha-2). */
export const Flag = ({ code, size = 20 }: { code?: string | null; size?: number }) =>
  code && /^[A-Za-z]{2}$/.test(code) ? <span className={`fi fi-${code.toLowerCase()}`} style={{ width: size * 1.33, height: size, borderRadius: 3, display: 'inline-block', flex: '0 0 auto', backgroundSize: 'cover' }} role="img" aria-label={code.toUpperCase()} /> : <span style={{ width: size * 1.33, height: size, display: 'inline-block' }} />;

/** Liste déroulante de pays avec drapeaux, recherche et clavier. */
export default function CountrySelect({ value, onChange, options, showDial = true, placeholder = 'Choisir un pays', disabled, required, id }: { value: string; onChange: (code: string) => void; options: CountryOpt[]; showDial?: boolean; placeholder?: string; disabled?: boolean; required?: boolean; id?: string }) {
  const [open, setOpen] = useState(false); const [q, setQ] = useState(''); const box = useRef<HTMLDivElement>(null);
  useEffect(() => { const h = (e: MouseEvent) => { if (box.current && !box.current.contains(e.target as Node)) setOpen(false); }; document.addEventListener('mousedown', h); return () => document.removeEventListener('mousedown', h); }, []);
  const sel = options.find(o => o.code === value);
  const list = useMemo(() => { const t = q.trim().toLowerCase(); return t ? options.filter(o => o.name.toLowerCase().includes(t) || o.code.toLowerCase() === t || (o.dial || '').includes(t)) : options; }, [q, options]);
  return <div className={`cs ${disabled ? 'dis' : ''}`} ref={box} data-no-i18n>
    <button type="button" id={id} className="cs-btn" disabled={disabled} onClick={() => setOpen(o => !o)} aria-haspopup="listbox" aria-expanded={open}>
      {sel ? <><Flag code={sel.flag ?? sel.code} /><span className="cs-name">{sel.name}</span>{showDial && sel.dial && <span className="cs-dial">{sel.dial}</span>}</> : <span className="cs-ph">{placeholder}</span>}<ChevronDown size={15} /></button>
    {required && <input tabIndex={-1} aria-hidden="true" required value={value} onChange={() => undefined} style={{ position: 'absolute', opacity: 0, height: 1, width: 1, pointerEvents: 'none' }} />}
    {open && <div className="cs-pop" role="listbox"><div className="cs-search"><Search size={14} /><input autoFocus value={q} onChange={e => setQ(e.target.value)} placeholder="Rechercher un pays…" aria-label="Rechercher un pays" /></div>
      <div className="cs-list">{list.length === 0 ? <p className="cs-empty">Aucun pays trouvé.</p> : list.map(o => <button type="button" role="option" aria-selected={o.code === value} key={o.code} className={o.code === value ? 'on' : ''} onClick={() => { onChange(o.code); setOpen(false); setQ(''); }}>
        <Flag code={o.flag ?? o.code} /><span className="cs-name">{o.name}</span>{showDial && o.dial && <span className="cs-dial">{o.dial}</span>}</button>)}</div></div>}</div>;
}
