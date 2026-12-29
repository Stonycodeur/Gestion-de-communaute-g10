import { notifTarget } from '../lib/notifLink';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Bell, CheckCheck, X } from 'lucide-react';
import { apiFetch, getToken } from '../lib/api';

type N = { id: number; title: string; body: string | null; link?: string | null; read_at: string | null; created_at: string };

/** Compteur de notifications non lues, actualisé toutes les 60 s et au retour sur l'onglet. */
export function useUnreadCount() {
  const [unread, setUnread] = useState(0);
  const refresh = useCallback(async () => {
    if (!getToken()) return;
    try { setUnread((await apiFetch<{ unread: number }>('/api/notifications')).unread); } catch { /* silencieux */ }
  }, []);
  useEffect(() => {
    void refresh();
    const t = window.setInterval(() => { if (!document.hidden) void refresh(); }, 20000);
    const v = () => { if (!document.hidden) void refresh(); };
    document.addEventListener('visibilitychange', v);
    return () => { window.clearInterval(t); document.removeEventListener('visibilitychange', v); };
  }, [refresh]);
  return { unread, refresh };
}

function ago(iso: string) {
  const s = Math.max(0, (Date.now() - new Date(iso.replace(' ', 'T')).getTime()) / 1000);
  if (s < 60) return 'À l’instant'; if (s < 3600) return `Il y a ${Math.floor(s / 60)} min`;
  if (s < 86400) return `Il y a ${Math.floor(s / 3600)} h`; if (s < 604800) return `Il y a ${Math.floor(s / 86400)} j`;
  return new Date(iso.replace(' ', 'T')).toLocaleDateString('fr-FR');
}

/** Panneau latéral qui glisse depuis la droite. Se ferme par la croix, la touche Échap, un clic à côté ou un balayage vers la droite. */
export default function NotificationsDrawer({ open, onClose, onChanged, onSeeAll, onOpenLink }: { open: boolean; onClose: () => void; onChanged: () => void; onSeeAll: () => void; onOpenLink: (link: string) => void }) {
  const [view, setView] = useState<'unread' | 'all'>('unread');
  const [items, setItems] = useState<N[]>([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [dx, setDx] = useState(0);
  const start = useRef<number | null>(null);
  const panel = useRef<HTMLElement>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try { setItems((await apiFetch<{ notifications: N[] }>('/api/notifications')).notifications); setError(''); }
    catch (e) { setError(e instanceof Error ? e.message : 'Chargement impossible.'); } finally { setLoading(false); }
  }, []);
  useEffect(() => { if (open) { void load(); panel.current?.focus(); } }, [open, load]);
  useEffect(() => {
    if (!open) return;
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); };
    window.addEventListener('keydown', k); document.body.style.overflow = 'hidden';
    return () => { window.removeEventListener('keydown', k); document.body.style.overflow = ''; };
  }, [open, onClose]);

  /** Ouvre la notification : la marque comme lue (elle disparaît de « Non lues ») et mène à la page concernée. */
  async function openItem(n: N) {
    if (!n.read_at) { setItems(v => v.map(x => x.id === n.id ? { ...x, read_at: new Date().toISOString() } : x)); try { await apiFetch(`/api/notifications/${n.id}/read`, { method: 'PATCH' }); onChanged(); } catch { void load(); } }
    const target = notifTarget(n, '{space}'); if (target) { onClose(); onOpenLink(target); }
  }
  async function markAll() {
    try { await apiFetch('/api/notifications/read-all', { method: 'POST' }); await load(); onChanged(); }
    catch (e) { setError(e instanceof Error ? e.message : 'Action impossible.'); }
  }
  const unread = items.filter(n => !n.read_at).length; const shown = view === 'unread' ? items.filter(n => !n.read_at) : items;

  return <>
    <div className={`nd-backdrop ${open ? 'open' : ''}`} onClick={onClose} aria-hidden="true" />
    <aside ref={panel} tabIndex={-1} className={`nd-panel ${open ? 'open' : ''}`} role="dialog" aria-label="Notifications" aria-hidden={!open}
      style={open && dx > 0 ? { transform: `translateX(${dx}px)`, transition: 'none' } : undefined}
      onTouchStart={e => { start.current = e.touches[0].clientX; }}
      onTouchMove={e => { if (start.current !== null) setDx(Math.max(0, e.touches[0].clientX - start.current)); }}
      onTouchEnd={() => { if (dx > 90) onClose(); setDx(0); start.current = null; }}>
      <header className="nd-head"><div><b>Notifications</b><small>{unread ? `${unread} non lue${unread > 1 ? 's' : ''}` : 'Tout est à jour'}</small></div>
        <div><button type="button" onClick={() => void markAll()} disabled={!unread} title="Tout marquer comme lu"><CheckCheck size={18} /></button>
          <button type="button" onClick={onClose} aria-label="Fermer"><X size={19} /></button></div></header>
      <div className="nd-tabs"><button className={view === 'unread' ? 'on' : ''} onClick={() => setView('unread')}>Non lues{unread ? ` (${unread})` : ''}</button><button className={view === 'all' ? 'on' : ''} onClick={() => setView('all')}>Toutes</button></div>
      <div className="nd-list">
        {error && <div className="error">{error}</div>}
        {loading && !items.length ? <p className="nd-empty">Chargement…</p> : !shown.length ? <p className="nd-empty"><Bell size={30} /><br />{view === 'unread' ? 'Aucune nouvelle notification.' : 'Aucune notification pour le moment.'}</p> :
          shown.map(n => <button type="button" key={n.id} className={`nd-item ${n.read_at ? '' : 'unread'}`} onClick={() => void openItem(n)}>
            <span className="nd-dot" /><span><b>{n.title}</b>{n.body && <em>{n.body}</em>}<small>{ago(n.created_at)}</small></span></button>)}
      </div>
      <footer className="nd-foot"><button type="button" onClick={onSeeAll}>Voir toutes les notifications</button></footer>
    </aside>
  </>;
}
