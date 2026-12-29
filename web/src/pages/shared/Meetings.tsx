import { useCallback, useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Check, Clock, Copy, DoorOpen, Pencil, Plus, Trash2, Users, Video, Zap } from 'lucide-react';
import { confirmDialog } from '../../lib/dialog';
import { apiFetch } from '../../lib/api';
import { useMe } from '../../lib/me';
import { Alerts, Empty, Modal, PageHead, Tabs, fmtDate, toLocalInput, useNotice } from '../../components/ui';
import DataActions from '../../components/DataActions';

type M = { id: number; title: string; description: string | null; starts_at: string; ends_at: string | null; max_capacity: number | null; status: 'scheduled' | 'cancelled' | 'completed'; room_code: string; room_url: string; allow_early_minutes: number; meeting_url?: string | null; host_name?: string | null; participants?: number; invited_count?: number; attended_count?: number; my_status?: string | null; can_join_now?: boolean; is_full?: boolean };
type P = { id: number; name: string; email: string; status: string; joined_at: string | null };
const blank = { title: '', description: '', starts_at: '', ends_at: '', max_capacity: '', allow_early_minutes: 15, meeting_url: '', invite_all: true };

export default function MeetingsModule({ admin }: { admin: boolean }) {
  const { can } = useMe(); const mgr = admin && can('meetings.manage'); const instant = can('meetings.instant') || can('meetings.manage'); const [quick, setQuick] = useState(false); const nav = useNavigate(); const n = useNotice(); const [params, setParams] = useSearchParams();
  const [tab, setTab] = useState<'upcoming' | 'past' | 'manage'>('upcoming'); const [list, setList] = useState<M[]>([]); const [loading, setLoading] = useState(true); const [busy, setBusy] = useState(0);
  const [form, setForm] = useState<null | any>(null); const [parts, setParts] = useState<M | null>(null); const openId = Number(params.get('open')) || 0;
  const load = useCallback(async () => { setLoading(true); try { const d = await apiFetch<{ meetings: M[] }>(tab === 'manage' ? '/api/admin/meetings' : `/api/meetings?scope=${tab}`); setList(d.meetings); } catch (e) { n.fail(e); } finally { setLoading(false); } }, [tab]);
  useEffect(() => { void load(); }, [load]);
  useEffect(() => { const t = window.setInterval(() => { if (!document.hidden && tab === 'upcoming') void load(); }, 60000); return () => window.clearInterval(t); }, [load, tab]); // la salle s'ouvre toute seule
  const act = async (id: number, fn: () => Promise<{ message: string }>) => { setBusy(id); n.clear(); try { n.ok((await fn()).message); await load(); } catch (e) { n.fail(e); } finally { setBusy(0); } };
  const copy = async (m: M) => { await navigator.clipboard?.writeText(`${window.location.origin}${m.room_url}`).catch(() => undefined); n.ok('Lien de la salle copié.'); };

  return <div className="x-page">
    <PageHead title="Réunions" sub="Chaque réunion dispose de sa propre salle de visioconférence, accessible aux participants invités.">{instant && <button className="x-btn" onClick={() => setQuick(true)}><Zap size={16} /> Réunion instantanée</button>}{mgr && <button className="x-btn primary" onClick={() => setForm({ ...blank })}><Plus size={16} /> Planifier une réunion</button>}</PageHead>
    <Alerts error={n.error} notice={n.notice} />
    <Tabs value={tab} onChange={setTab} items={[['upcoming', 'À venir'], ['past', 'Passées'], ...(mgr ? [['manage', 'Gestion'] as ['manage', string]] : [])]} />
    {loading ? <Empty>Chargement…</Empty> : list.length === 0 ? <Empty icon={<Video size={32} />}>Aucune réunion pour le moment.</Empty> : <div className="x-grid">{list.map(m => {
      const reg = ['registered', 'attended'].includes(m.my_status || ''); const cancelled = m.status === 'cancelled'; const highlight = m.id === openId;
      return <article key={m.id} className="x-card x-event" style={highlight ? { outline: '2px solid var(--accent)' } : undefined}>
        <div className="x-event-top"><div className="x-date"><Video size={20} /></div><div className="grow"><h3 style={{ margin: 0, fontSize: 15 }}>{m.title}</h3><small className="x-chip"><Clock size={12} /> {fmtDate(m.starts_at)}{m.ends_at ? ` → ${fmtDate(m.ends_at).split(' ').slice(-1)[0]}` : ''}</small></div>
          {cancelled && <span className="x-badge err">Annulée</span>}{m.status === 'completed' && <span className="x-badge">Terminée</span>}</div>
        {m.description && <p className="x-clamp">{m.description}</p>}
        <div className="x-meta"><span><Users size={13} /> {tab === 'manage' ? `${m.invited_count ?? 0} invités · ${m.attended_count ?? 0} présents` : `${m.participants ?? 0} participant(s)${m.max_capacity ? ` / ${m.max_capacity}` : ''}`}</span>{m.host_name && <span>Organisée par {m.host_name}</span>}</div>
        {tab === 'manage' ? <div className="x-event-actions">
          <button className="x-btn sm primary" onClick={() => nav(m.room_url)}><DoorOpen size={14} /> Ouvrir la salle</button><button className="x-btn sm" onClick={() => void copy(m)}><Copy size={13} /> Lien</button>
          <button className="x-btn sm" onClick={() => setParts(m)}><Users size={13} /> Présences</button><button className="x-btn sm" onClick={() => setForm({ ...m, starts_at: toLocalInput(m.starts_at), ends_at: toLocalInput(m.ends_at), max_capacity: m.max_capacity ?? '', meeting_url: m.meeting_url ?? '' })}><Pencil size={13} /></button>
          {m.status === 'scheduled' && <button className="x-btn sm" onClick={async () => { if (await confirmDialog('Annuler cette réunion ? Les participants seront prévenus.')) void act(m.id, () => apiFetch(`/api/admin/meetings/${m.id}`, { method: 'PATCH', body: { status: 'cancelled' } })); }}>Annuler</button>}
          <button className="x-btn sm danger" aria-label="Supprimer" onClick={async () => { if (await confirmDialog(`Supprimer « ${m.title} » ? (restaurable 90 jours)`)) void act(m.id, () => apiFetch(`/api/admin/meetings/${m.id}`, { method: 'DELETE' })); }}><Trash2 size={13} /></button></div>
        : <div className="x-event-actions">{cancelled || tab === 'past' ? null : <>
          <button className="x-btn primary" disabled={!m.can_join_now} onClick={() => nav(m.room_url)} title={m.can_join_now ? '' : `La salle ouvre ${m.allow_early_minutes} min avant le début`}><DoorOpen size={15} /> {m.can_join_now ? 'Entrer dans la salle' : 'Salle fermée'}</button>
          {reg ? <button className="x-btn" disabled={busy === m.id} onClick={() => void act(m.id, () => apiFetch(`/api/meetings/${m.id}/cancel`, { method: 'POST' }))}>Annuler ma participation</button>
            : <button className="x-btn" disabled={busy === m.id || m.is_full} onClick={() => void act(m.id, () => apiFetch(`/api/meetings/${m.id}/register`, { method: 'POST' }))}><Check size={15} /> {m.is_full ? 'Complet' : 'Je participe'}</button>}</>}
          {m.my_status === 'invited' && <span className="x-badge warn">Invité(e)</span>}{m.my_status === 'attended' && <span className="x-badge ok">Présent(e)</span>}</div>}
      </article>; })}</div>}
    {quick && <QuickMeeting onClose={() => setQuick(false)} onCreated={url => { setQuick(false); nav(url); }} />}
    {form && <MeetingForm initial={form} onClose={() => setForm(null)} onSaved={m => { setForm(null); n.ok(m); void load(); setParams({}); }} />}
    {parts && <Participants m={parts} onClose={() => setParts(null)} />}
  </div>;
}

function MeetingForm({ initial, onClose, onSaved }: { initial: any; onClose: () => void; onSaved: (m: string) => void }) {
  const n = useNotice(); const [f, setF] = useState({ ...blank, ...initial }); const [busy, setBusy] = useState(false);
  async function submit(e: React.FormEvent) { e.preventDefault(); setBusy(true); try { const r = await apiFetch<{ message: string }>(initial.id ? `/api/admin/meetings/${initial.id}` : '/api/admin/meetings', { method: initial.id ? 'PUT' : 'POST', body: f }); onSaved(r.message); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  return <Modal title={initial.id ? 'Modifier la réunion' : 'Planifier une réunion'} onClose={onClose} wide><form className="x-form cols" onSubmit={submit}><div className="full"><Alerts error={n.error} /></div>
    <label className="x-field full">Titre<input required minLength={3} maxLength={190} value={f.title} onChange={e => setF({ ...f, title: e.target.value })} /></label>
    <label className="x-field full">Ordre du jour / description<textarea rows={3} value={f.description ?? ''} onChange={e => setF({ ...f, description: e.target.value })} /></label>
    <label className="x-field">Début<input type="datetime-local" required value={f.starts_at} onChange={e => setF({ ...f, starts_at: e.target.value })} /></label>
    <label className="x-field">Fin prévue<input type="datetime-local" value={f.ends_at} onChange={e => setF({ ...f, ends_at: e.target.value })} /></label>
    <label className="x-field">Ouverture de la salle (min avant)<input type="number" min={0} max={120} value={f.allow_early_minutes} onChange={e => setF({ ...f, allow_early_minutes: Number(e.target.value) })} /></label>
    <label className="x-field">Capacité maximale<input type="number" min={2} value={f.max_capacity} onChange={e => setF({ ...f, max_capacity: e.target.value })} placeholder="Illimitée" /></label>
    <label className="x-field full">Lien externe (facultatif, https)<input type="url" value={f.meeting_url} onChange={e => setF({ ...f, meeting_url: e.target.value })} placeholder="Laissez vide : la salle intégrée est utilisée" /></label>
    {!initial.id && <label className="x-field row full"><span>Inviter tous les membres actifs<small>Ils sont notifiés et reçoivent un rappel 24 h avant.</small></span><input type="checkbox" checked={f.invite_all} onChange={e => setF({ ...f, invite_all: e.target.checked })} style={{ width: 20, height: 20 }} /></label>}
    <div className="full"><p className="x-alert" style={{ background: 'var(--soft)' }}>{initial.id ? 'La salle de cette réunion ne change pas.' : 'Une salle dédiée à cette réunion est créée automatiquement.'}</p><button className="x-btn primary" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button></div></form></Modal>;
}

function Participants({ m, onClose }: { m: M; onClose: () => void }) {
  const n = useNotice(); const [rows, setRows] = useState<P[]>([]); useEffect(() => { apiFetch<{ participants: P[] }>(`/api/admin/meetings/${m.id}/participants`).then(d => setRows(d.participants)).catch(n.fail); }, [m.id]);
  const lab: Record<string, [string, string]> = { attended: ['Présent', 'ok'], registered: ['Inscrit', 'info'], invited: ['Invité', 'warn'], cancelled: ['Annulé', ''] };
  return <Modal title={`Présences - ${m.title}`} onClose={onClose} wide><Alerts error={n.error} /><div style={{ marginBottom: 10 }}><DataActions title={`Présences - ${m.title}`} filename={`presences-reunion-${m.id}`} rows={rows} columns={[{ label: 'Nom', get: p => p.name }, { label: 'E-mail', get: p => p.email }, { label: 'Statut', get: p => lab[p.status]?.[0] || p.status }, { label: 'Entrée', get: p => p.joined_at }]} /></div>{rows.length === 0 ? <Empty>Aucun participant.</Empty> : <div className="x-list">{rows.map(p => <div className="x-row" key={p.id}><div className="grow"><b>{p.name}</b><small>{p.email}{p.joined_at ? ` · entré(e) ${fmtDate(p.joined_at)}` : ''}</small></div><span className={`x-badge ${lab[p.status]?.[1]}`}>{lab[p.status]?.[0] || p.status}</span></div>)}</div>}</Modal>;
}

function QuickMeeting({ onClose, onCreated }: { onClose: () => void; onCreated: (url: string) => void }) {
  const n = useNotice(); const [title, setTitle] = useState(''); const [all, setAll] = useState(false); const [q, setQ] = useState(''); const [people, setPeople] = useState<{ id: number; name: string }[]>([]); const [sel, setSel] = useState<number[]>([]); const [busy, setBusy] = useState(false);
  useEffect(() => { const t = window.setTimeout(() => apiFetch<{ people: any[] }>(`/api/chats/people?q=${encodeURIComponent(q)}`).then(d => setPeople(d.people)).catch(n.fail), 150); return () => window.clearTimeout(t); }, [q]);
  async function go() { setBusy(true); try { const r = await apiFetch<{ room_url: string }>('/api/meetings/instant', { method: 'POST', body: { title, invite_all: all, user_ids: sel } }); onCreated(r.room_url); } catch (e) { n.fail(e); setBusy(false); } }
  return <Modal title="Démarrer une réunion instantanée" onClose={onClose}><Alerts error={n.error} /><div className="x-form">
    <label className="x-field">Titre (facultatif)<input value={title} maxLength={190} onChange={e => setTitle(e.target.value)} placeholder="Réunion instantanée" /></label>
    <label className="x-field row"><span>Inviter tous les membres actifs<small>Ils reçoivent une notification avec le lien de la salle.</small></span><input type="checkbox" checked={all} onChange={e => setAll(e.target.checked)} style={{ width: 20, height: 20 }} /></label>
    {!all && <><div className="x-search"><input value={q} onChange={e => setQ(e.target.value)} placeholder="Inviter des membres précis…" aria-label="Rechercher un membre" /></div>
      <div className="ch-people">{people.map(p => <button key={p.id} className={sel.includes(p.id) ? 'on' : ''} onClick={() => setSel(s => s.includes(p.id) ? s.filter(x => x !== p.id) : [...s, p.id])}><span><b data-no-i18n>{p.name}</b></span>{sel.includes(p.id) && <Check size={15} />}</button>)}</div></>}
    <button className="x-btn primary" disabled={busy} onClick={() => void go()}><Zap size={15} /> {busy ? 'Ouverture…' : `Démarrer maintenant${all ? ' (tous invités)' : sel.length ? ` (${sel.length} invité(s))` : ''}`}</button></div></Modal>;
}
