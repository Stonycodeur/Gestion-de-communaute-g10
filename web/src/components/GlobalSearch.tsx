import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CalendarDays, FileText, GraduationCap, LayoutGrid, LifeBuoy, MessageCircle, Search, UserRound, Users, Video, Vote, X, type LucideIcon } from 'lucide-react';
import { apiFetch } from '../lib/api';
import { slugFor } from '../lib/menus';

type Hit = { type: string; id?: number; title: string; subtitle?: string };
const ICONS: Record<string, LucideIcon> = { page: LayoutGrid, member: UserRound, event: CalendarDays, meeting: Video, chat: MessageCircle, document: FileText, course: GraduationCap, poll: Vote, ticket: LifeBuoy };
const LABELS: Record<string, string> = { page: 'Pages', member: 'Membres', event: 'Événements', meeting: 'Réunions', chat: 'Discussions', document: 'Documents', course: 'Formations', poll: 'Sondages', ticket: 'Assistance' };

/** Recherche globale instantanée : pages locales (0 latence) + résultats API (anti-rebond 120 ms), navigation sans rechargement. */
export default function GlobalSearch({ admin, pages }: { admin: boolean; pages: string[] }) {
  const nav = useNavigate(); const space = admin ? 'admin' : 'member';
  const [q, setQ] = useState(''); const [open, setOpen] = useState(false); const [remote, setRemote] = useState<Hit[]>([]); const [busy, setBusy] = useState(false); const [active, setActive] = useState(0); const [mobile, setMobile] = useState(false);
  const input = useRef<HTMLInputElement>(null); const box = useRef<HTMLDivElement>(null); const seq = useRef(0);
  const norm = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

  const local = useMemo<Hit[]>(() => q.trim().length < 1 ? [] : pages.filter(p => norm(p).includes(norm(q.trim()))).slice(0, 4).map(p => ({ type: 'page', title: p, subtitle: 'Ouvrir la page' })), [q, pages]);
  useEffect(() => {
    const term = q.trim(); const id = ++seq.current;
    if (term.length < 2) { setRemote([]); setBusy(false); return; }
    setBusy(true);
    const t = window.setTimeout(async () => {
      try { const d = await apiFetch<{ results: Hit[] }>(`/api/search?q=${encodeURIComponent(term)}`); if (id === seq.current) setRemote(d.results); }
      catch { if (id === seq.current) setRemote([]); } finally { if (id === seq.current) setBusy(false); }
    }, 120);
    return () => window.clearTimeout(t);
  }, [q]);
  const all = useMemo(() => [...local, ...remote], [local, remote]);
  useEffect(() => setActive(0), [q, remote.length]);
  useEffect(() => { const h = (e: MouseEvent) => { if (box.current && !box.current.contains(e.target as Node)) { setOpen(false); setMobile(false); } }; document.addEventListener('mousedown', h); return () => document.removeEventListener('mousedown', h); }, []);
  useEffect(() => { const k = (e: KeyboardEvent) => { if ((e.key === 'k' && (e.ctrlKey || e.metaKey)) || (e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes((e.target as HTMLElement).tagName))) { e.preventDefault(); setMobile(true); setOpen(true); window.setTimeout(() => input.current?.focus(), 30); } }; window.addEventListener('keydown', k); return () => window.removeEventListener('keydown', k); }, []);

  const go = useCallback((h: Hit) => {
    const enc = encodeURIComponent(h.title);
    const dest: Record<string, string> = {
      page: `/${space}/${slugFor(h.title)}`, member: admin ? `/${space}/members?q=${enc}` : `/${space}/directory?q=${enc}`, event: `/${space}/events?open=${h.id}`, meeting: `/${space}/meetings?open=${h.id}`,
      chat: `/${space}/groups?chat=${h.id}`, document: `/${space}/documents?q=${enc}`, course: `/${space}/academy`, poll: `/${space}/polls`, ticket: `/${space}/support?ticket=${h.id}` };
    nav(dest[h.type] || `/${space}`); setOpen(false); setMobile(false); setQ('');
  }, [nav, space, admin]);

  function key(e: React.KeyboardEvent) {
    if (e.key === 'ArrowDown') { e.preventDefault(); setActive(a => Math.min(all.length - 1, a + 1)); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(a => Math.max(0, a - 1)); }
    else if (e.key === 'Enter' && all[active]) { e.preventDefault(); go(all[active]); }
    else if (e.key === 'Escape') { setOpen(false); setMobile(false); input.current?.blur(); }
  }
  const groups = all.reduce<Record<string, Hit[]>>((m, h) => { (m[h.type] ||= []).push(h); return m; }, {}); let idx = -1;
  return <div className={`gs ${mobile ? 'mobile-open' : ''}`} ref={box}>
    <button type="button" className="icon-button gs-toggle" aria-label="Rechercher" onClick={() => { setMobile(true); setOpen(true); window.setTimeout(() => input.current?.focus(), 30); }}><Search size={19} /></button>
    <div className="gs-field"><Search size={15} /><input ref={input} value={q} placeholder="Rechercher… (Ctrl+K)" aria-label="Recherche globale" role="combobox" aria-expanded={open} autoComplete="off"
      onChange={e => { setQ(e.target.value); setOpen(true); }} onFocus={() => setOpen(true)} onKeyDown={key} />
      {q && <button type="button" aria-label="Effacer" onClick={() => { setQ(''); input.current?.focus(); }}><X size={14} /></button>}</div>
    {open && q.trim().length > 0 && <div className="gs-panel" role="listbox">
      {all.length === 0 ? <p className="gs-empty">{busy ? 'Recherche…' : q.trim().length < 2 ? 'Tapez au moins 2 caractères.' : `Aucun résultat pour « ${q.trim()} ».`}</p> :
        Object.entries(groups).map(([type, hits]) => { const Ic = ICONS[type] || Users; return <div key={type}><h6>{LABELS[type] || type}</h6>
          {hits.map(h => { idx++; const i = idx; return <button type="button" role="option" aria-selected={i === active} key={`${type}${h.id ?? h.title}`} className={i === active ? 'on' : ''} onMouseEnter={() => setActive(i)} onClick={() => go(h)}>
            <span className="gs-ic"><Ic size={15} /></span><span><b>{h.title}</b>{h.subtitle && <small>{h.subtitle}</small>}</span></button>; })}</div>; })}
      {busy && all.length > 0 && <p className="gs-empty">Recherche…</p>}
    </div>}
  </div>;
}
