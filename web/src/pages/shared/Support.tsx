import { useCallback, useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { ChevronDown, LifeBuoy, Mail, MessageSquarePlus, Phone, Send } from 'lucide-react';
import { apiFetch } from '../../lib/api';
import { useMe } from '../../lib/me';
import { Alerts, Empty, Modal, PageHead, Tabs, fmtDate, useNotice } from '../../components/ui';
import DataActions from '../../components/DataActions';

type Ticket = { id: number; subject: string; category: string; priority: string; status: string; created_at: string; updated_at: string; requester_name?: string; assigned_name?: string | null; replies?: number; description?: string; requester_email?: string; assigned_to?: number | null };
type Msg = { id: number; body: string; is_staff: number; created_at: string; author: string };
const STATUS: Record<string, [string, string]> = { open: ['Ouverte', 'warn'], in_progress: ['En cours', 'info'], resolved: ['Résolue', 'ok'], closed: ['Clôturée', ''] };
const PRIO: Record<string, string> = { low: 'Basse', normal: 'Normale', high: 'Haute', urgent: 'Urgente' };
const CATS: Record<string, string> = { general: 'Question générale', account: 'Mon compte', membership: 'Adhésion', payment: 'Paiement', technical: 'Problème technique', data_restore: 'Restauration de données', other: 'Autre' };

export default function SupportCenter() {
  const { can } = useMe(); const staff = can('support.manage');
  const [params, setParams] = useSearchParams(); const n = useNotice();
  const [tab, setTab] = useState<'mine' | 'all' | 'help'>('mine');
  const [tickets, setTickets] = useState<Ticket[]>([]); const [counts, setCounts] = useState<Record<string, number>>({}); const [loading, setLoading] = useState(true);
  const [status, setStatus] = useState(''); const [q, setQ] = useState('');
  const [info, setInfo] = useState<{ email: string | null; phone: string | null; hours: string | null; faq: { q: string; a: string }[] } | null>(null);
  const [creating, setCreating] = useState(false); const openId = Number(params.get('ticket')) || 0;

  const load = useCallback(async () => {
    try { const qs = new URLSearchParams({ scope: tab === 'all' ? 'all' : 'mine', ...(status ? { status } : {}), ...(q ? { q } : {}) });
      const d = await apiFetch<{ tickets: Ticket[]; counts: Record<string, number> }>(`/api/support/tickets?${qs}`); setTickets(d.tickets); setCounts(d.counts || {}); }
    catch (e) { n.fail(e); } finally { setLoading(false); }
  }, [tab, status, q]);
  useEffect(() => { if (tab !== 'help') void load(); }, [load, tab]);
  useEffect(() => { apiFetch<any>('/api/support/info').then(setInfo).catch(() => undefined); }, []);

  return <div className="x-page">
    <PageHead title="Centre d’assistance" sub="Posez une question, signalez un problème ou demandez la restauration d’une donnée supprimée par erreur.">
      <DataActions title="Demandes d’assistance" filename="assistance-g10" rows={tickets} columns={[{ label: 'N°', get: t => t.id }, { label: 'Sujet', get: t => t.subject }, { label: 'Catégorie', get: t => CATS[t.category] || t.category }, { label: 'Priorité', get: t => PRIO[t.priority] }, { label: 'Statut', get: t => STATUS[t.status]?.[0] }, { label: 'Demandeur', get: t => t.requester_name }, { label: 'Mise à jour', get: t => t.updated_at }]} disabled={tab === 'help'} /><button className="x-btn primary" onClick={() => setCreating(true)}><MessageSquarePlus size={16} /> Nouvelle demande</button></PageHead>
    <Alerts error={n.error} notice={n.notice} />
    <Tabs value={tab} onChange={setTab} items={[['mine', 'Mes demandes'], ...(staff ? [['all', 'Toutes les demandes', (counts.open || 0) + (counts.in_progress || 0) || ''] as ['all', string, number | string]] : []), ['help', 'Aide & contact']]} />

    {tab === 'help' ? <div className="x-grid two">
      <div className="x-card"><h3>Questions fréquentes</h3><p className="sub">Les réponses aux demandes les plus courantes.</p>
        {info?.faq.map(f => <details key={f.q} className="x-faq"><summary>{f.q}<ChevronDown size={16} /></summary><p>{f.a}</p></details>)}</div>
      <div className="x-card"><h3>Nous contacter</h3><p className="sub">Pour une demande suivie, utilisez « Nouvelle demande ».</p>
        <div className="x-list">
          <div className="x-row"><Mail size={18} /><div className="grow"><b>E-mail</b><small>{info?.email ? <a href={`mailto:${info.email}`}>{info.email}</a> : 'Non renseigné par l’administration'}</small></div></div>
          <div className="x-row"><Phone size={18} /><div className="grow"><b>Téléphone</b><small>{info?.phone || 'Non renseigné par l’administration'}</small></div></div>
          <div className="x-row"><LifeBuoy size={18} /><div className="grow"><b>Horaires</b><small>{info?.hours || 'Réponse sous 48 h ouvrées en moyenne'}</small></div></div></div>
        <button className="x-btn primary" style={{ marginTop: 12 }} onClick={() => setCreating(true)}><MessageSquarePlus size={16} /> Ouvrir une demande</button></div>
    </div> : <div className="x-card">
      <div className="x-form cols" style={{ marginBottom: 12 }}>
        <div className="x-search"><input value={q} onChange={e => setQ(e.target.value)} placeholder="Rechercher une demande…" aria-label="Rechercher" /></div>
        <label className="x-field"><select value={status} onChange={e => setStatus(e.target.value)} aria-label="Statut"><option value="">Tous les statuts</option>{Object.entries(STATUS).map(([k, [l]]) => <option key={k} value={k}>{l}</option>)}</select></label></div>
      {loading ? <Empty>Chargement…</Empty> : tickets.length === 0 ? <Empty icon={<LifeBuoy size={30} />}>Aucune demande pour le moment.</Empty> :
        <div className="x-list">{tickets.map(t => <button type="button" key={t.id} className="x-row x-click" onClick={() => setParams({ ticket: String(t.id) })}>
          <div className="grow"><b>{t.subject}</b><small>{CATS[t.category] || t.category}{tab === 'all' && t.requester_name ? ` · ${t.requester_name}` : ''} · {fmtDate(t.updated_at)}{t.replies ? ` · ${t.replies} message(s)` : ''}</small></div>
          {t.priority !== 'normal' && <span className={`x-badge ${t.priority === 'low' ? '' : 'warn'}`}>{PRIO[t.priority]}</span>}<span className={`x-badge ${STATUS[t.status]?.[1]}`}>{STATUS[t.status]?.[0]}</span></button>)}</div>}
    </div>}

    {creating && <NewTicket onClose={() => setCreating(false)} onCreated={id => { setCreating(false); n.ok('Votre demande a été envoyée.'); setTab('mine'); setParams({ ticket: String(id) }); void load(); }} />}
    {openId > 0 && <TicketDetail id={openId} staff={staff} onClose={() => { setParams({}); void load(); }} />}
  </div>;
}

function NewTicket({ onClose, onCreated }: { onClose: () => void; onCreated: (id: number) => void }) {
  const n = useNotice(); const [f, setF] = useState({ subject: '', description: '', category: 'general', priority: 'normal' }); const [busy, setBusy] = useState(false);
  async function submit(e: React.FormEvent) { e.preventDefault(); setBusy(true); try { const d = await apiFetch<{ id: number }>('/api/support/tickets', { method: 'POST', body: f }); onCreated(d.id); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  return <Modal title="Nouvelle demande d’assistance" onClose={onClose}><form className="x-form" onSubmit={submit}><Alerts error={n.error} />
    <label className="x-field">Catégorie<select value={f.category} onChange={e => setF({ ...f, category: e.target.value })}>{Object.entries(CATS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
    <label className="x-field">Sujet<input required minLength={4} maxLength={190} value={f.subject} onChange={e => setF({ ...f, subject: e.target.value })} placeholder="Résumez votre demande" /></label>
    <label className="x-field">Description<textarea required minLength={10} maxLength={5000} rows={6} value={f.description} onChange={e => setF({ ...f, description: e.target.value })} placeholder={f.category === 'data_restore' ? 'Indiquez ce qui a été supprimé, où et quand (la restauration est possible pendant 90 jours).' : 'Donnez le plus de détails possible.'} /></label>
    <label className="x-field">Priorité<select value={f.priority} onChange={e => setF({ ...f, priority: e.target.value })}>{Object.entries(PRIO).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
    <button className="x-btn primary" disabled={busy}><Send size={15} /> {busy ? 'Envoi…' : 'Envoyer la demande'}</button></form></Modal>;
}

function TicketDetail({ id, staff, onClose }: { id: number; staff: boolean; onClose: () => void }) {
  const n = useNotice(); const [d, setD] = useState<{ ticket: Ticket; messages: Msg[]; can_manage: boolean; staff: { id: number; name: string }[] } | null>(null); const [text, setText] = useState(''); const [busy, setBusy] = useState(false);
  const load = useCallback(async () => { try { setD(await apiFetch(`/api/support/tickets/${id}`)); } catch (e) { n.fail(e); } }, [id]);
  useEffect(() => { void load(); const t = window.setInterval(() => { if (!document.hidden) void load(); }, 15000); return () => window.clearInterval(t); }, [load]);
  async function send(e: React.FormEvent) { e.preventDefault(); if (!text.trim()) return; setBusy(true); try { await apiFetch(`/api/support/tickets/${id}/messages`, { method: 'POST', body: { body: text } }); setText(''); await load(); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  async function patch(body: object) { try { const r = await apiFetch<{ message: string }>(`/api/support/tickets/${id}`, { method: 'PATCH', body }); n.ok(r.message); await load(); } catch (err) { n.fail(err); } }
  const t = d?.ticket; const closed = t?.status === 'closed';
  return <Modal title={t ? `Demande n° ${t.id}` : 'Demande'} onClose={onClose} wide><Alerts error={n.error} notice={n.notice} />
    {!t ? <Empty>Chargement…</Empty> : <div className="x-ticket">
      <div className="x-ticket-main"><h3 style={{ margin: '0 0 6px' }}>{t.subject}</h3>
        <small className="x-chip">{CATS[t.category]} · ouverte le {fmtDate(t.created_at)} par {t.requester_name}</small>
        <div className="x-thread"><div className="x-msg me"><b>{t.requester_name}</b><p>{t.description}</p><small>{fmtDate(t.created_at)}</small></div>
          {d!.messages.map(m => <div key={m.id} className={`x-msg ${m.is_staff ? 'staff' : 'me'}`}><b>{m.author}{m.is_staff ? ' · Équipe G10' : ''}</b><p>{m.body}</p><small>{fmtDate(m.created_at)}</small></div>)}</div>
        {closed ? <p className="x-alert ok">Cette demande est clôturée.</p> : <form className="x-compose" onSubmit={send}><textarea rows={2} value={text} onChange={e => setText(e.target.value)} placeholder="Écrire une réponse…" maxLength={5000} /><button className="x-btn primary" disabled={busy || !text.trim()}><Send size={15} /></button></form>}</div>
      <aside className="x-ticket-side"><div><small>Statut</small><br /><span className={`x-badge ${STATUS[t.status]?.[1]}`}>{STATUS[t.status]?.[0]}</span></div>
        <div><small>Priorité</small><br /><b>{PRIO[t.priority]}</b></div><div><small>Prise en charge</small><br /><b>{t.assigned_name || 'Non assignée'}</b></div>
        {staff && d!.can_manage && <><label className="x-field">Statut<select value={t.status} onChange={e => void patch({ status: e.target.value })}>{Object.entries(STATUS).map(([k, [l]]) => <option key={k} value={k}>{l}</option>)}</select></label>
          <label className="x-field">Priorité<select value={t.priority} onChange={e => void patch({ priority: e.target.value })}>{Object.entries(PRIO).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
          <label className="x-field">Assigner à<select value={t.assigned_to ?? ''} onChange={e => void patch({ assigned_to: e.target.value ? Number(e.target.value) : null })}><option value="">-</option>{d!.staff.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</select></label></>}
        {!closed && <button className="x-btn" onClick={() => void patch({ status: 'closed' })}>Clôturer la demande</button>}</aside></div>}
  </Modal>;
}
