import { useCallback, useEffect, useState } from 'react';
import { AlertOctagon, Info, Megaphone, Pencil, Pin, Plus, Trash2 } from 'lucide-react';
import { apiFetch } from '../../lib/api';
import { useMe } from '../../lib/me';
import { confirmDialog } from '../../lib/dialog';
import { Alerts, Empty, Modal, PageHead, fmtDate, toLocalInput, useNotice } from '../../components/ui';

type A = { id: number; title: string; body: string; level: 'info' | 'important' | 'urgent'; audience: string; pinned: number; status: string; expires_at: string | null; created_at: string; author_name: string | null };
const LV: Record<string, [string, string]> = { info: ['Information', ''], important: ['Important', 'warn'], urgent: ['Urgent', 'err'] };
export default function Announcements() {
  const { can } = useMe(); const mgr = can('announcements.manage'); const n = useNotice(); const [list, setList] = useState<A[]>([]); const [loading, setLoading] = useState(true); const [form, setForm] = useState<Partial<A> | null>(null);
  const load = useCallback(async () => { try { setList((await apiFetch<{ announcements: A[] }>(mgr ? '/api/admin/announcements' : '/api/announcements')).announcements); } catch (e) { n.fail(e); } finally { setLoading(false); } }, [mgr]);
  useEffect(() => { void load(); }, [load]);
  async function save(e: React.FormEvent) { e.preventDefault(); try { const r = await apiFetch<{ message: string }>(form!.id ? `/api/admin/announcements/${form!.id}` : '/api/admin/announcements', { method: form!.id ? 'PUT' : 'POST', body: form }); n.ok(r.message); setForm(null); await load(); } catch (err) { n.fail(err); } }
  return <div className="x-page"><PageHead title="Annonces" sub="Les informations officielles de la communauté.">{mgr && <button className="x-btn primary" onClick={() => setForm({ title: '', body: '', level: 'info', audience: 'all', pinned: 0, status: 'published' })}><Plus size={16} /> Nouvelle annonce</button>}</PageHead><Alerts error={n.error} notice={n.notice} />
    {loading ? <Empty>Chargement…</Empty> : list.length === 0 ? <Empty icon={<Megaphone size={30} />}>Aucune annonce pour le moment.</Empty> : list.map(a => { const Ic = a.level === 'urgent' ? AlertOctagon : a.level === 'important' ? Megaphone : Info;
      return <article key={a.id} className="x-card" style={{ borderLeft: `4px solid ${a.level === 'urgent' ? 'var(--danger)' : a.level === 'important' ? '#f59e0b' : 'var(--accent)'}` }}>
        <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}><Ic size={18} /><h3 style={{ margin: 0, fontSize: 15, flex: 1 }}>{a.title}</h3>{a.pinned ? <span className="x-badge info"><Pin size={11} /> Épinglée</span> : null}<span className={`x-badge ${LV[a.level][1]}`}>{LV[a.level][0]}</span>{a.status === 'draft' && <span className="x-badge">Brouillon</span>}</div>
        <p style={{ whiteSpace: 'pre-wrap', lineHeight: 1.7, fontSize: 13.5, margin: '10px 0' }}>{a.body}</p><small style={{ color: 'var(--muted)' }}>{fmtDate(a.created_at)}{a.author_name ? ` · ${a.author_name}` : ''}{a.expires_at ? ` · jusqu’au ${fmtDate(a.expires_at, false)}` : ''}</small>
        {mgr && <div className="x-head-actions" style={{ marginTop: 10 }}><button className="x-btn sm" onClick={() => setForm({ ...a, expires_at: toLocalInput(a.expires_at) })}><Pencil size={13} /> Modifier</button><button className="x-btn sm danger" onClick={async () => { if (await confirmDialog('Supprimer cette annonce ?')) { await apiFetch(`/api/admin/announcements/${a.id}`, { method: 'DELETE' }).catch(n.fail); await load(); } }}><Trash2 size={13} /></button></div>}</article>; })}
    {form && <Modal title={form.id ? 'Modifier l’annonce' : 'Nouvelle annonce'} onClose={() => setForm(null)} wide><form className="x-form cols" onSubmit={save}><label className="x-field full">Titre<input required minLength={3} maxLength={190} value={form.title || ''} onChange={e => setForm({ ...form, title: e.target.value })} /></label>
      <label className="x-field full">Texte<textarea required rows={5} maxLength={5000} value={form.body || ''} onChange={e => setForm({ ...form, body: e.target.value })} /></label>
      <label className="x-field">Niveau<select value={form.level} onChange={e => setForm({ ...form, level: e.target.value as A['level'] })}><option value="info">Information</option><option value="important">Important</option><option value="urgent">Urgent</option></select></label>
      <label className="x-field">Destinataires<select value={form.audience} onChange={e => setForm({ ...form, audience: e.target.value })}><option value="all">Tous</option><option value="members">Membres</option><option value="admins">Administration</option></select></label>
      <label className="x-field">Fin d’affichage (facultatif)<input type="datetime-local" value={form.expires_at || ''} onChange={e => setForm({ ...form, expires_at: e.target.value })} /></label>
      <label className="x-field">Publication<select value={form.status} onChange={e => setForm({ ...form, status: e.target.value })}><option value="published">Publier (notifie les membres)</option><option value="draft">Brouillon</option></select></label>
      <label className="x-field row full"><span>Épingler en haut</span><input type="checkbox" checked={!!form.pinned} onChange={e => setForm({ ...form, pinned: e.target.checked ? 1 : 0 })} style={{ width: 20, height: 20 }} /></label><div className="full"><button className="x-btn primary">Enregistrer</button></div></form></Modal>}</div>;
}
