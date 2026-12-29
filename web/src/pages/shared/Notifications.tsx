import { useEffect, useState } from 'react';
import { Bell, CheckCheck } from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import { useMe } from '../../lib/me';
import { notifTarget } from '../../lib/notifLink';
import { apiFetch } from '../../lib/api';

type Notification = { id: number; title: string; body: string | null; link?: string | null; read_at: string | null; created_at: string };

export default function NotificationsModule() {
  const nav = useNavigate(); const { me } = useMe(); const admin = !!me && ['admin', 'super_admin', 'moderator'].includes(me.role);
  const [items, setItems] = useState<Notification[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  async function load() {
    try { setItems((await apiFetch<{ notifications: Notification[] }>('/api/notifications')).notifications); setError(''); }
    catch (e) { setError(e instanceof Error ? e.message : 'Chargement impossible.'); }
    finally { setLoading(false); }
  }
  useEffect(() => { void load(); }, []);

  async function markRead(id: number) {
    try { await apiFetch(`/api/notifications/${id}/read`, { method: 'PATCH' }); await load(); }
    catch (e) { setError(e instanceof Error ? e.message : 'Action impossible.'); }
  }
  async function markAll() {
    try { await apiFetch('/api/notifications/read-all', { method: 'POST' }); await load(); }
    catch (e) { setError(e instanceof Error ? e.message : 'Action impossible.'); }
  }
  const unread = items.filter(n => !n.read_at).length;

  return <div className="members-module"><div className="panel">
    <div className="panel-heading"><div><h3>Notifications</h3><p>{unread} non lue{unread > 1 ? 's' : ''}</p></div>
      <button className="secondary" onClick={() => void markAll()} disabled={!unread}><CheckCheck size={16} /> Tout marquer comme lu</button></div>
    {error && <div className="error">{error}</div>}
    {loading ? <p className="empty-state">Chargement…</p> : items.length === 0 ? <p className="empty-state">Aucune notification.</p> :
      <div className="branches-list">{items.map(n => <article className="branch-row" key={n.id} style={{ opacity: n.read_at ? 0.65 : 1 }}>
        <div><b><Bell size={14} /> {n.title}</b>{n.body && <p>{n.body}</p>}<p>{new Date(n.created_at).toLocaleString('fr-FR')}</p></div>
        {!n.read_at && <button className="secondary" onClick={async () => { await markRead(n.id); const t = notifTarget(n, admin ? 'admin' : 'member'); if (t) nav(t); }}>{notifTarget(n, 'x') ? 'Ouvrir' : 'Marquer comme lue'}</button>}
      </article>)}</div>}
  </div></div>;
}
