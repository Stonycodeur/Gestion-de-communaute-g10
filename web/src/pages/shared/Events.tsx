import { confirmDialog } from '../../lib/dialog';
import { useCallback, useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { CalendarDays, CalendarPlus, Check, Globe, MapPin, Pencil, Trash2, Users, Video } from 'lucide-react';
import { API, apiFetch, authHeaders } from '../../lib/api';
import { useMe } from '../../lib/me';
import { Alerts, Empty, Modal, PageHead, Tabs, fmtDate, toLocalInput, useNotice } from '../../components/ui';
import DataActions from '../../components/DataActions';

type Ev = { id: number; title: string; description: string | null; location: string | null; online_url: string | null; starts_at: string; ends_at: string | null; max_capacity: number | null; status: 'draft' | 'published' | 'cancelled'; visibility: 'public' | 'members' | 'private'; registered_count: number; attended_count?: number; my_status?: string | null; registered?: boolean; is_full?: boolean };
type Att = { id: number; name: string; email: string; status: string; checked_in_at: string | null };
const ST: Record<string, [string, string]> = { draft: ['Brouillon', ''], published: ['Publié', 'ok'], cancelled: ['Annulé', 'err'] };
const VIS: Record<string, string> = { public: 'Public', members: 'Membres', private: 'Privé' };
const blank = { title: '', description: '', location: '', online_url: '', starts_at: '', ends_at: '', visibility: 'members', status: 'published', max_capacity: '' };

export default function EventsModule({ admin }: { admin: boolean }) {
  const { can } = useMe(); const mgr = admin && can('events.manage'); const n = useNotice(); const [params, setParams] = useSearchParams();
  const [tab, setTab] = useState<'upcoming' | 'mine' | 'past' | 'manage'>('upcoming'); const [events, setEvents] = useState<Ev[]>([]); const [loading, setLoading] = useState(true); const [busy, setBusy] = useState(0);
  const [form, setForm] = useState<null | (Partial<Ev> & { id?: number })>(null); const [attendees, setAttendees] = useState<Ev | null>(null); const openId = Number(params.get('open')) || 0;
  const load = useCallback(async () => { setLoading(true); try { const d = await apiFetch<{ events: Ev[] }>(tab === 'manage' ? '/api/admin/events' : `/api/events?scope=${tab}`); setEvents(d.events); } catch (e) { n.fail(e); } finally { setLoading(false); } }, [tab]);
  useEffect(() => { void load(); }, [load]);
  const act = async (id: number, fn: () => Promise<{ message: string }>) => { setBusy(id); n.clear(); try { n.ok((await fn()).message); await load(); } catch (e) { n.fail(e); } finally { setBusy(0); } };
  async function ics(e: Ev) { try { const r = await fetch(`${API}/api/events/${e.id}/ics`, { headers: authHeaders() }); const a = document.createElement('a'); a.href = URL.createObjectURL(await r.blob()); a.download = `${e.title}.ics`; a.click(); URL.revokeObjectURL(a.href); } catch (err) { n.fail(err); } }
  const detail = events.find(e => e.id === openId);

  return <div className="x-page">
    <PageHead title="Événements" sub="Rencontres, assemblées et formations de la communauté.">{mgr && <button className="x-btn primary" onClick={() => setForm({ ...blank } as any)}><CalendarPlus size={16} /> Créer un événement</button>}</PageHead>
    <Alerts error={n.error} notice={n.notice} />
    <Tabs value={tab} onChange={setTab} items={[['upcoming', 'À venir'], ['mine', 'Mes inscriptions'], ['past', 'Passés'], ...(mgr ? [['manage', 'Gestion'] as ['manage', string]] : [])]} />
    {loading ? <Empty>Chargement…</Empty> : events.length === 0 ? <Empty icon={<CalendarDays size={32} />}>{tab === 'mine' ? 'Vous n’êtes inscrit(e) à aucun événement.' : 'Aucun événement pour le moment.'}</Empty> :
      tab === 'manage' ? <div className="x-table-wrap"><table className="x-table"><thead><tr><th>Événement</th><th>Date</th><th>Statut</th><th>Inscrits</th><th></th></tr></thead><tbody>{events.map(e => <tr key={e.id}>
        <td><b>{e.title}</b><br /><small style={{ color: 'var(--muted)' }}>{e.location || 'En ligne'} · {VIS[e.visibility]}</small></td><td>{fmtDate(e.starts_at)}</td><td><span className={`x-badge ${ST[e.status][1]}`}>{ST[e.status][0]}</span></td>
        <td>{e.registered_count}{e.max_capacity ? ` / ${e.max_capacity}` : ''} {e.attended_count ? <small>({e.attended_count} présents)</small> : null}</td>
        <td><div className="acts" style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
          <button className="x-btn sm" onClick={() => setAttendees(e)}><Users size={13} /> Inscrits</button>
          <button className="x-btn sm" onClick={() => setForm({ ...e, starts_at: toLocalInput(e.starts_at), ends_at: toLocalInput(e.ends_at) } as any)}><Pencil size={13} /></button>
          {e.status !== 'published' ? <button className="x-btn sm" disabled={busy === e.id} onClick={() => void act(e.id, () => apiFetch(`/api/admin/events/${e.id}`, { method: 'PATCH', body: { status: 'published' } }))}>Publier</button>
            : <button className="x-btn sm" disabled={busy === e.id} onClick={async () => { if (await confirmDialog('Annuler cet événement ? Les inscrits seront prévenus.')) void act(e.id, () => apiFetch(`/api/admin/events/${e.id}`, { method: 'PATCH', body: { status: 'cancelled' } })); }}>Annuler</button>}
          <button className="x-btn sm danger" aria-label="Supprimer" onClick={async () => { if (await confirmDialog(`Supprimer « ${e.title} » ? (restaurable 90 jours par le super-administrateur)`)) void act(e.id, () => apiFetch(`/api/admin/events/${e.id}`, { method: 'DELETE' })); }}><Trash2 size={13} /></button></div></td></tr>)}</tbody></table></div>
      : <div className="x-grid">{events.map(e => { const d = new Date(e.starts_at.replace(' ', 'T')); const past = tab === 'past'; const cancelled = e.status === 'cancelled';
        return <article key={e.id} className="x-card x-event"><div className="x-event-top"><div className="x-date"><b>{d.getDate()}</b><small>{d.toLocaleDateString('fr-FR', { month: 'short' }).toUpperCase()}</small></div>
          <div className="grow"><h3 style={{ margin: 0, fontSize: 15 }}>{e.title}</h3><small className="x-chip">{fmtDate(e.starts_at)}</small></div>{cancelled && <span className="x-badge err">Annulé</span>}{e.registered && !cancelled && <span className="x-badge ok">Inscrit</span>}</div>
          {e.description && <p className="x-clamp">{e.description}</p>}
          <div className="x-meta">{e.location && <span><MapPin size={13} /> {e.location}</span>}{e.online_url && <a href={e.online_url} target="_blank" rel="noopener noreferrer"><Video size={13} /> Rejoindre en ligne</a>}{!e.online_url && e.registered && false && <Globe size={13} />}<span><Users size={13} /> {e.registered_count}{e.max_capacity ? ` / ${e.max_capacity}` : ''} inscrit(s)</span></div>
          {e.max_capacity ? <div className="x-bar"><i style={{ width: `${Math.min(100, e.registered_count * 100 / e.max_capacity)}%` }} /></div> : null}
          <div className="x-event-actions">{!past && !cancelled && (e.registered ? <button className="x-btn" disabled={busy === e.id} onClick={() => void act(e.id, () => apiFetch(`/api/events/${e.id}/cancel-registration`, { method: 'POST' }))}>Annuler mon inscription</button>
            : <button className="x-btn primary" disabled={busy === e.id || e.is_full} onClick={() => void act(e.id, () => apiFetch(`/api/events/${e.id}/register`, { method: 'POST' }))}>{e.is_full ? 'Complet' : <><Check size={15} /> S’inscrire</>}</button>)}
            {e.my_status === 'attended' && <span className="x-badge ok">Présence validée</span>}<button className="x-btn sm" onClick={() => void ics(e)}><CalendarPlus size={14} /> Agenda</button></div></article>; })}</div>}
    {form && <EventForm initial={form} onClose={() => setForm(null)} onSaved={m => { setForm(null); n.ok(m); void load(); }} />}
    {attendees && <Attendees ev={attendees} onClose={() => { setAttendees(null); void load(); }} />}
    {detail && openId > 0 && tab !== 'manage' && <Modal title={detail.title} onClose={() => setParams({})}><p>{detail.description || 'Pas de description.'}</p><p><b>{fmtDate(detail.starts_at)}</b>{detail.location ? ` · ${detail.location}` : ''}</p></Modal>}
  </div>;
}

function EventForm({ initial, onClose, onSaved }: { initial: any; onClose: () => void; onSaved: (m: string) => void }) {
  const n = useNotice(); const [f, setF] = useState({ ...blank, ...initial, max_capacity: initial.max_capacity ?? '', description: initial.description ?? '', location: initial.location ?? '', online_url: initial.online_url ?? '' }); const [busy, setBusy] = useState(false);
  async function submit(e: React.FormEvent) { e.preventDefault(); setBusy(true);
    try { const r = await apiFetch<{ message: string }>(initial.id ? `/api/admin/events/${initial.id}` : '/api/admin/events', { method: initial.id ? 'PUT' : 'POST', body: f }); onSaved(r.message); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  return <Modal title={initial.id ? 'Modifier l’événement' : 'Nouvel événement'} onClose={onClose} wide><form className="x-form cols" onSubmit={submit}><div className="full"><Alerts error={n.error} /></div>
    <label className="x-field full">Titre<input required minLength={3} maxLength={190} value={f.title} onChange={e => setF({ ...f, title: e.target.value })} /></label>
    <label className="x-field full">Description<textarea rows={4} value={f.description} onChange={e => setF({ ...f, description: e.target.value })} /></label>
    <label className="x-field">Début<input type="datetime-local" required value={f.starts_at} onChange={e => setF({ ...f, starts_at: e.target.value })} /></label>
    <label className="x-field">Fin<input type="datetime-local" value={f.ends_at} onChange={e => setF({ ...f, ends_at: e.target.value })} /></label>
    <label className="x-field">Lieu<input maxLength={190} value={f.location} onChange={e => setF({ ...f, location: e.target.value })} placeholder="Adresse ou ville" /></label>
    <label className="x-field">Lien en ligne (https)<input type="url" value={f.online_url} onChange={e => setF({ ...f, online_url: e.target.value })} placeholder="Visible des inscrits uniquement" /></label>
    <label className="x-field">Capacité<input type="number" min={1} value={f.max_capacity} onChange={e => setF({ ...f, max_capacity: e.target.value })} placeholder="Illimitée" /></label>
    <label className="x-field">Visibilité<select value={f.visibility} onChange={e => setF({ ...f, visibility: e.target.value })}>{Object.entries(VIS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
    {!initial.id && <label className="x-field">Publication<select value={f.status} onChange={e => setF({ ...f, status: e.target.value })}><option value="published">Publier maintenant (notifie les membres)</option><option value="draft">Enregistrer en brouillon</option></select></label>}
    <div className="full"><button className="x-btn primary" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button></div></form></Modal>;
}

function Attendees({ ev, onClose }: { ev: Ev; onClose: () => void }) {
  const n = useNotice(); const [rows, setRows] = useState<Att[]>([]); const load = useCallback(() => apiFetch<{ attendees: Att[] }>(`/api/admin/events/${ev.id}/attendees`).then(d => setRows(d.attendees)).catch(n.fail), [ev.id]); useEffect(() => { void load(); }, [load]);
  async function mark(a: Att) { try { await apiFetch(`/api/admin/events/${ev.id}/checkin`, { method: 'POST', body: { user_id: a.id, attended: a.status !== 'attended' } }); await load(); } catch (e) { n.fail(e); } }
  return <Modal title={`Inscrits - ${ev.title}`} onClose={onClose} wide><Alerts error={n.error} /><div className="x-head"><p className="sub" style={{ color: 'var(--muted)' }}>{rows.length} inscrit(s) · {rows.filter(r => r.status === 'attended').length} présent(s). Cochez la présence à l’arrivée.</p><DataActions title={`Inscrits - ${ev.title}`} filename={`inscrits-evenement-${ev.id}`} rows={rows} columns={[{ label: 'Nom', get: a => a.name }, { label: 'E-mail', get: a => a.email }, { label: 'Statut', get: a => (a.status === 'attended' ? 'Présent' : 'Inscrit') }, { label: 'Arrivée', get: a => a.checked_in_at }]} /></div>
    {rows.length === 0 ? <Empty>Aucun inscrit.</Empty> : <div className="x-list">{rows.map(a => <div className="x-row" key={a.id}><div className="grow"><b>{a.name}</b><small>{a.email}{a.checked_in_at ? ` · arrivé(e) ${fmtDate(a.checked_in_at)}` : ''}</small></div>
      <button className={`x-btn sm ${a.status === 'attended' ? 'primary' : ''}`} onClick={() => void mark(a)}><Check size={14} /> {a.status === 'attended' ? 'Présent' : 'Pointer'}</button></div>)}</div>}</Modal>;
}
