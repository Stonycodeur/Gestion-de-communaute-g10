import { useEffect, useState, type ReactNode } from 'react';
import { X } from 'lucide-react';

export function useNotice() {
  const [error, setError] = useState(''); const [notice, setNotice] = useState('');
  return { error, notice, setError, setNotice, clear: () => { setError(''); setNotice(''); },
    fail: (e: unknown, fallback = 'Une erreur est survenue.') => { setNotice(''); setError(e instanceof Error ? e.message : fallback); },
    ok: (m: string) => { setError(''); setNotice(m); } };
}
export const Alerts = ({ error, notice }: { error?: string; notice?: string }) => <>{error && <div className="x-alert err" role="alert">{error}</div>}{notice && <div className="x-alert ok" role="status">{notice}</div>}</>;

export function PageHead({ title, sub, children }: { title: string; sub?: string; children?: ReactNode }) {
  return <div className="x-head"><div><h2>{title}</h2>{sub && <p>{sub}</p>}</div>{children && <div className="x-head-actions">{children}</div>}</div>;
}
export const Empty = ({ icon, children }: { icon?: ReactNode; children: ReactNode }) => <div className="x-empty">{icon}<p>{children}</p></div>;

export function Modal({ title, onClose, children, wide }: { title: string; onClose: () => void; children: ReactNode; wide?: boolean }) {
  useEffect(() => { const k = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); }; window.addEventListener('keydown', k); return () => window.removeEventListener('keydown', k); }, [onClose]);
  return <div className="x-modal-bg" onMouseDown={e => { if (e.target === e.currentTarget) onClose(); }}>
    <div className={`x-modal ${wide ? 'wide' : ''}`} role="dialog" aria-modal="true" aria-label={title}>
      <header><b>{title}</b><button type="button" className="x-icon" onClick={onClose} aria-label="Fermer"><X size={18} /></button></header>
      <div className="x-modal-body">{children}</div></div></div>;
}
export const Toggle = ({ checked, onChange, label, disabled }: { checked: boolean; onChange: (v: boolean) => void; label?: string; disabled?: boolean }) =>
  <button type="button" role="switch" aria-checked={checked} aria-label={label} disabled={disabled} className={`x-toggle ${checked ? 'on' : ''}`} onClick={() => onChange(!checked)}><i /></button>;

export function Tabs<T extends string>({ value, onChange, items }: { value: T; onChange: (v: T) => void; items: [T, string, (number | string)?][] }) {
  return <div className="x-tabs" role="tablist">{items.map(([k, l, n]) => <button type="button" role="tab" aria-selected={value === k} key={k} className={value === k ? 'on' : ''} onClick={() => onChange(k)}>{l}{n !== undefined && n !== '' && <em>{n}</em>}</button>)}</div>;
}
let uiTimeZone: string | undefined; let uiLocale = 'fr-FR'; let communityTz = '';
/** Fuseau d'affichage choisi par le membre (Paramètres). Les dates du serveur sont exprimées dans le fuseau de la communauté (réglé par l'administrateur). */
export const setUiTimezone = (tz?: string) => { uiTimeZone = tz; };
export const setUiLocale = (l: string) => { uiLocale = l; };
export const setCommunityTimezone = (tz?: string) => { communityTz = tz || ''; };
export const getUiLocale = () => uiLocale;
function tzOffset(tz: string, ts: number) { const p = Object.fromEntries(new Intl.DateTimeFormat('en-US', { timeZone: tz, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' }).formatToParts(new Date(ts)).map(x => [x.type, x.value])); return Date.UTC(+p.year, +p.month - 1, +p.day, +p.hour, +p.minute, +p.second) - ts; }
/** Interprète une date « naïve » du serveur (AAAA-MM-JJ HH:mm:ss) dans le fuseau de la communauté. */
export function parseServerDate(v: string): Date {
  const s = v.replace('T', ' '); if (!communityTz || !/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test(s)) return new Date(v.replace(' ', 'T'));
  const [d, tm = '00:00:00'] = s.split(' '); const [Y, M, D] = d.split('-').map(Number); const [h, mi, se = 0] = tm.split(':').map(Number); const guess = Date.UTC(Y, M - 1, D, h, mi, se || 0);
  try { return new Date(guess - tzOffset(communityTz, guess)); } catch { return new Date(v.replace(' ', 'T')); }
}
type Fmt = { date: string; time: string; week: string; number: string };
let fmt: Fmt = { date: 'auto', time: 'auto', week: 'auto', number: 'auto' };
export const setFormats = (s: { date_format?: string; time_format?: string; week_start?: string; number_format?: string }) => { fmt = { date: s.date_format || 'auto', time: s.time_format || 'auto', week: s.week_start || 'auto', number: s.number_format || 'auto' }; };
/** Premier jour de la semaine (0 = dimanche … 6 = samedi) selon les préférences. */
export const weekStartDay = () => (fmt.week === 'sun' ? 0 : fmt.week === 'sat' ? 6 : fmt.week === 'mon' ? 1 : (uiLocale.startsWith('en-US') ? 0 : uiLocale.startsWith('ar') ? 6 : 1));
export const fmtNumber = (n: number, opts?: Intl.NumberFormatOptions) => n.toLocaleString(fmt.number === 'fr' ? 'fr-FR' : fmt.number === 'en' ? 'en-GB' : uiLocale, opts);
export const fmtDateObj = (d: Date, withTime = true): string => {
  const tz = (uiTimeZone || communityTz) || undefined; const loc = uiLocale; const hour12 = fmt.time === '12h' ? true : fmt.time === '24h' ? false : undefined;
  try {
    const parts = new Intl.DateTimeFormat(loc, { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(d).reduce<Record<string, string>>((m, p) => { m[p.type] = p.value; return m; }, {});
    const monthShort = new Intl.DateTimeFormat(loc, { timeZone: tz, month: 'short' }).format(d);
    const date = fmt.date === 'dmy' ? `${parts.day}/${parts.month}/${parts.year}` : fmt.date === 'mdy' ? `${parts.month}/${parts.day}/${parts.year}` : fmt.date === 'ymd' ? `${parts.year}-${parts.month}-${parts.day}` : `${parts.day} ${monthShort} ${parts.year}`;
    if (!withTime) return date; const time = new Intl.DateTimeFormat(loc, { timeZone: tz, hour: '2-digit', minute: '2-digit', hour12 }).format(d); return `${date} ${time}`;
  } catch { return d.toLocaleString(loc); }
};
export const fmtDate = (v?: string | null, withTime = true) => (!v ? '-' : fmtDateObj(parseServerDate(v), withTime));
export const toLocalInput = (v?: string | null) => v ? v.replace(' ', 'T').slice(0, 16) : '';
export const bytes = (n: number) => n > 1048576 ? `${(n / 1048576).toFixed(1)} Mo` : `${Math.max(1, Math.round(n / 1024))} Ko`;
