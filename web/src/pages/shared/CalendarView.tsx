import { useCallback, useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CalendarDays, ChevronLeft, ChevronRight, Video } from 'lucide-react';
import { apiFetch } from '../../lib/api';
import { Alerts, Empty, PageHead, parseServerDate, useNotice } from '../../components/ui';
import { getUiLocale, weekStartDay } from '../../components/ui';

type Item = { type: 'event' | 'meeting'; id: number; title: string; starts_at: string; ends_at: string | null; status: string; registered: boolean; place?: string | null; room_url?: string };
const pad = (n: number) => String(n).padStart(2, '0'); const key = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
export default function CalendarView({ admin }: { admin: boolean }) {
  const nav = useNavigate(); const n = useNotice(); const [cur, setCur] = useState(() => { const d = new Date(); d.setDate(1); return d; }); const [items, setItems] = useState<Item[]>([]); const [sel, setSel] = useState(key(new Date()));
  const load = useCallback(async () => { const from = `${key(cur)} 00:00`; const last = new Date(cur.getFullYear(), cur.getMonth() + 1, 0); try { setItems((await apiFetch<{ items: Item[] }>(`/api/calendar?from=${encodeURIComponent(from)}&to=${encodeURIComponent(`${key(last)} 23:59`)}`)).items); } catch (e) { n.fail(e); } }, [cur]);
  useEffect(() => { void load(); }, [load]);
  const byDay = useMemo(() => items.reduce<Record<string, Item[]>>((m, i) => { (m[key(parseServerDate(i.starts_at))] ||= []).push(i); return m; }, {}), [items]);
  const ws = weekStartDay(); const first = (cur.getDay() - ws + 7) % 7; const days = new Date(cur.getFullYear(), cur.getMonth() + 1, 0).getDate(); const cells = Array.from({ length: Math.ceil((first + days) / 7) * 7 }, (_, i) => i - first + 1);
  const loc = getUiLocale(); const month = cur.toLocaleDateString(loc, { month: 'long', year: 'numeric' }); const wd = Array.from({ length: 7 }, (_, i) => new Date(2023, 0, 1 + ((i + ws) % 7)).toLocaleDateString(loc, { weekday: 'short' }));
  const space = admin ? 'admin' : 'member'; const today = key(new Date());
  return <div className="x-page"><PageHead title="Calendrier" sub="Événements et réunions de la communauté, dans votre fuseau horaire."><div className="x-seg"><button onClick={() => setCur(new Date(cur.getFullYear(), cur.getMonth() - 1, 1))} aria-label="Mois précédent"><ChevronLeft size={15} /></button><button onClick={() => { const d = new Date(); d.setDate(1); setCur(d); setSel(today); }}>Aujourd’hui</button><button onClick={() => setCur(new Date(cur.getFullYear(), cur.getMonth() + 1, 1))} aria-label="Mois suivant"><ChevronRight size={15} /></button></div></PageHead><Alerts error={n.error} />
    <div className="x-grid two" style={{ alignItems: 'start' }}><div className="x-card"><h3 style={{ textTransform: 'capitalize', textAlign: 'center', margin: '0 0 12px' }} data-no-i18n>{month}</h3>
      <div className="cal-grid">{wd.map(w => <b key={w} className="cal-wd" data-no-i18n>{w}</b>)}{cells.map((c, i) => { if (c < 1 || c > days) return <span key={i} />; const k = `${cur.getFullYear()}-${pad(cur.getMonth() + 1)}-${pad(c)}`; const list = byDay[k] || [];
        return <button key={i} className={`cal-day ${k === sel ? 'sel' : ''} ${k === today ? 'today' : ''}`} onClick={() => setSel(k)}><span>{c}</span>{list.length > 0 && <i>{list.slice(0, 3).map((x, j) => <em key={j} className={x.type} />)}</i>}</button>; })}</div></div>
      <div className="x-card"><h3 data-no-i18n>{new Date(sel + 'T12:00').toLocaleDateString(loc, { weekday: 'long', day: 'numeric', month: 'long' })}</h3>
        {(byDay[sel] || []).length === 0 ? <Empty icon={<CalendarDays size={26} />}>Rien de prévu ce jour-là.</Empty> : <div className="x-list">{byDay[sel].map(i => <button key={`${i.type}${i.id}`} className="x-row x-click" onClick={() => nav(`/${space}/${i.type === 'event' ? 'events' : 'meetings'}?open=${i.id}`)}>
          <span className={`cal-dot ${i.type}`}>{i.type === 'meeting' ? <Video size={14} /> : <CalendarDays size={14} />}</span><div className="grow"><b>{i.title}</b><small>{parseServerDate(i.starts_at).toLocaleTimeString(loc, { hour: '2-digit', minute: '2-digit' })}{i.place ? ` · ${i.place}` : ''} · {i.type === 'meeting' ? 'Réunion' : 'Événement'}</small></div>
          {i.registered && <span className="x-badge ok">Inscrit</span>}{i.status === 'cancelled' && <span className="x-badge err">Annulé</span>}</button>)}</div>}</div></div></div>;
}
