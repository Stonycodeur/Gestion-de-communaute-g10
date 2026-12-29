import { useCallback, useEffect, useState } from 'react';
import { Ban, Check, EyeOff, Flag, Plus, ShieldAlert, Trash2, UserX, VolumeX } from 'lucide-react';
import { apiFetch } from '../../lib/api';
import { confirmDialog, promptDialog } from '../../lib/dialog';
import { Alerts, Empty, Modal, PageHead, Tabs, Toggle, fmtDate, useNotice } from '../../components/ui';

type Flag = { id: number; entity_type: string; entity_id: number; user_id: number | null; source: 'auto' | 'report'; reason: string; score: number; excerpt: string | null; status: string; created_at: string; author_name: string | null; author_status: string | null; muted_until: string | null; reporter_name: string | null; strikes: number };
type Rule = { id: number; kind: 'word' | 'regex' | 'domain'; pattern: string; action: 'flag' | 'hide' | 'block'; severity: number; category: string; active: number };
type Overview = { pending: number; auto_pending: number; reports_pending: number; actioned_30d: number; posts_pending: number; muted_users: number; strikes_active: number; rules: number; settings: Record<string, string>; by_reason: { reason: string; c: number }[] };
const TYPE_FR: Record<string, string> = { post: 'Publication', comment: 'Commentaire', chat_message: 'Message', user: 'Membre' };
const SET_LABELS: [string, string, string][] = [['mod_enabled', 'Modération automatique (1 = active)', '0 ou 1'], ['mod_flag_score', 'Score pour signaler automatiquement', 'points'], ['mod_hide_score', 'Score pour masquer en attente de validation', 'points'], ['mod_block_score', 'Score pour bloquer l’envoi', 'points'], ['mod_max_links', 'Liens autorisés par message', 'liens'], ['mod_flood_per_min', 'Messages max. par minute', 'messages'], ['mod_mute_strikes', 'Points de sanction avant mise en sourdine', 'points'], ['mod_mute_hours', 'Durée de la sourdine', 'heures'], ['mod_suspend_strikes', 'Points de sanction avant suspension du compte', 'points'], ['mod_strike_days', 'Durée de validité d’un point de sanction', 'jours']];

export default function ModerationCenter() {
  const n = useNotice(); const [tab, setTab] = useState<'queue' | 'rules' | 'sanctions' | 'settings'>('queue'); const [ov, setOv] = useState<Overview | null>(null);
  const loadOv = useCallback(async () => { try { setOv(await apiFetch<Overview>('/api/admin/moderation/overview')); } catch (e) { n.fail(e); } }, []);
  useEffect(() => { void loadOv(); }, [loadOv]);
  return <div className="x-page">
    <PageHead title="Modération" sub="Analyse automatique des publications, commentaires et messages, file de signalements et sanctions progressives." />
    <Alerts error={n.error} notice={n.notice} />
    <div className="x-kpis">
      <div className="x-kpi"><span>À traiter</span><b>{ov?.pending ?? '…'}</b><small>{ov ? `${ov.auto_pending} automatiques · ${ov.reports_pending} signalements` : ''}</small></div>
      <div className="x-kpi"><span>Publications en attente</span><b>{ov?.posts_pending ?? '…'}</b><small>masquées avant validation</small></div>
      <div className="x-kpi"><span>Membres en sourdine</span><b>{ov?.muted_users ?? '…'}</b><small>{ov?.strikes_active ?? 0} point(s) de sanction actifs</small></div>
      <div className="x-kpi"><span>Traités (30 j)</span><b>{ov?.actioned_30d ?? '…'}</b><small>{ov?.rules ?? 0} règles actives</small></div></div>
    <Tabs value={tab} onChange={setTab} items={[['queue', 'File de modération', ov?.pending || ''], ['rules', 'Règles automatiques'], ['sanctions', 'Sanctions'], ['settings', 'Réglages']]} />
    {tab === 'queue' && <Queue onChanged={loadOv} />}{tab === 'rules' && <Rules onChanged={loadOv} />}{tab === 'sanctions' && <Sanctions />}
    {tab === 'settings' && ov && <Settings ov={ov} onSaved={loadOv} />}
  </div>;
}

function Queue({ onChanged }: { onChanged: () => void }) {
  const n = useNotice(); const [status, setStatus] = useState('pending'); const [source, setSource] = useState(''); const [flags, setFlags] = useState<Flag[]>([]); const [loading, setLoading] = useState(true);
  const load = useCallback(async () => { try { setFlags((await apiFetch<{ flags: Flag[] }>(`/api/admin/moderation/flags?status=${status}&source=${source}`)).flags); } catch (e) { n.fail(e); } finally { setLoading(false); } }, [status, source]);
  useEffect(() => { void load(); }, [load]);
  async function resolve(f: Flag, action: 'dismiss' | 'hide' | 'remove' | 'warn', strike = 0) {
    if (action === 'remove' && !(await confirmDialog('Supprimer ce contenu ? L’auteur sera prévenu.', { confirmLabel: 'Supprimer' }))) return;
    try { const r = await apiFetch<{ message: string }>(`/api/admin/moderation/flags/${f.id}/resolve`, { method: 'POST', body: { action, strike } }); n.ok(r.message); await load(); onChanged(); } catch (e) { n.fail(e); }
  }
  return <div className="x-card"><Alerts error={n.error} notice={n.notice} />
    <div className="x-form cols" style={{ marginBottom: 12 }}><label className="x-field">Statut<select value={status} onChange={e => setStatus(e.target.value)}><option value="pending">À traiter</option><option value="actioned">Traités</option><option value="dismissed">Classés sans suite</option><option value="">Tous</option></select></label>
      <label className="x-field">Origine<select value={source} onChange={e => setSource(e.target.value)}><option value="">Toutes</option><option value="auto">Détection automatique</option><option value="report">Signalements de membres</option></select></label></div>
    {loading ? <Empty>Chargement…</Empty> : flags.length === 0 ? <Empty icon={<ShieldAlert size={30} />}>Rien à modérer : la communauté est en ordre.</Empty> :
      <div className="x-list">{flags.map(f => <div className="x-row" key={f.id} style={{ alignItems: 'flex-start' }}>
        <div className="grow"><b><span className={`x-badge ${f.source === 'report' ? 'warn' : 'info'}`}>{f.source === 'report' ? 'Signalement' : 'Auto'}</span> <span className="x-badge">{TYPE_FR[f.entity_type] || f.entity_type}</span> <span className={`x-badge ${f.score >= 14 ? 'err' : f.score >= 8 ? 'warn' : ''}`}>Risque {f.score}</span></b>
          <p style={{ margin: '8px 0', fontSize: 13, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', background: 'var(--soft)', padding: 10, borderRadius: 10 }} data-no-i18n>{f.excerpt || '(contenu indisponible)'}</p>
          <small>Motif : {f.reason} · Auteur : <b data-no-i18n>{f.author_name || 'inconnu'}</b>{f.strikes ? ` · ${f.strikes} point(s) de sanction` : ''}{f.muted_until ? ' · en sourdine' : ''}{f.reporter_name ? ` · signalé par ${f.reporter_name}` : ''} · {fmtDate(f.created_at)}</small></div>
        {f.status === 'pending' ? <div className="acts" style={{ flexDirection: 'column', alignItems: 'stretch' }}>
          <button className="x-btn sm" onClick={() => void resolve(f, 'dismiss')}><Check size={13} /> Classer sans suite</button>
          <button className="x-btn sm" onClick={() => void resolve(f, 'hide')}><EyeOff size={13} /> Masquer</button>
          <button className="x-btn sm" onClick={() => void resolve(f, 'warn', 1)}><Flag size={13} /> Avertir (+1 point)</button>
          <button className="x-btn sm danger" onClick={() => void resolve(f, 'remove', 2)}><Trash2 size={13} /> Supprimer (+2 points)</button></div> : <span className={`x-badge ${f.status === 'actioned' ? 'ok' : ''}`}>{f.status === 'actioned' ? 'Traité' : 'Classé'}</span>}</div>)}</div>}</div>;
}

function Rules({ onChanged }: { onChanged: () => void }) {
  const n = useNotice(); const [rules, setRules] = useState<Rule[]>([]); const [open, setOpen] = useState(false); const [f, setF] = useState({ kind: 'word', pattern: '', action: 'flag', severity: 2, category: 'général' });
  const load = useCallback(async () => { try { setRules((await apiFetch<{ rules: Rule[] }>('/api/admin/moderation/rules')).rules); } catch (e) { n.fail(e); } }, []);
  useEffect(() => { void load(); }, [load]);
  async function add(e: React.FormEvent) { e.preventDefault(); try { const r = await apiFetch<{ message: string }>('/api/admin/moderation/rules', { method: 'POST', body: f }); n.ok(r.message); setOpen(false); setF({ ...f, pattern: '' }); await load(); onChanged(); } catch (err) { n.fail(err); } }
  const ACT: Record<string, string> = { flag: 'Signaler', hide: 'Masquer en attente', block: 'Bloquer l’envoi' };
  return <div className="x-card"><div className="x-head" style={{ marginBottom: 10 }}><p className="sub" style={{ margin: 0, color: 'var(--muted)' }}>Mots, expressions régulières et domaines surveillés. Le score cumulé détermine l’action automatique.</p><button className="x-btn primary" onClick={() => setOpen(true)}><Plus size={15} /> Ajouter une règle</button></div><Alerts error={n.error} notice={n.notice} />
    <div className="x-list">{rules.map(r => <div className="x-row" key={r.id}><div className="grow"><b data-no-i18n>{r.pattern}</b><small>{{ word: 'Mot', regex: 'Expression', domain: 'Domaine' }[r.kind]} · catégorie {r.category} · gravité {r.severity}/5 · {ACT[r.action]}</small></div>
      <Toggle checked={!!r.active} label="Active" onChange={async v => { await apiFetch(`/api/admin/moderation/rules/${r.id}`, { method: 'PATCH', body: { active: v } }).catch(n.fail); await load(); }} />
      <button className="x-btn sm danger" aria-label="Supprimer" onClick={async () => { if (await confirmDialog('Supprimer cette règle ?')) { await apiFetch(`/api/admin/moderation/rules/${r.id}`, { method: 'DELETE' }).catch(n.fail); await load(); onChanged(); } }}><Trash2 size={13} /></button></div>)}</div>
    {open && <Modal title="Nouvelle règle" onClose={() => setOpen(false)}><form className="x-form" onSubmit={add}>
      <label className="x-field">Type<select value={f.kind} onChange={e => setF({ ...f, kind: e.target.value })}><option value="word">Mot ou expression</option><option value="regex">Expression régulière (avancé)</option><option value="domain">Domaine de lien (ex. bit.ly)</option></select></label>
      <label className="x-field">Motif<input required maxLength={250} value={f.pattern} onChange={e => setF({ ...f, pattern: e.target.value })} /></label>
      <div className="x-form cols"><label className="x-field">Action<select value={f.action} onChange={e => setF({ ...f, action: e.target.value })}>{Object.entries(ACT).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label><label className="x-field">Gravité (1-5)<input type="number" min={1} max={5} value={f.severity} onChange={e => setF({ ...f, severity: Number(e.target.value) })} /></label></div>
      <label className="x-field">Catégorie<input value={f.category} maxLength={40} onChange={e => setF({ ...f, category: e.target.value })} /></label><button className="x-btn primary">Ajouter</button></form></Modal>}</div>;
}

function Sanctions() {
  const n = useNotice(); const [d, setD] = useState<{ strikes: { id: number; points: number; reason: string; created_at: string; expires_at: string | null; user_id: number; name: string; status: string }[]; muted: { id: number; name: string; muted_until: string }[] } | null>(null);
  const load = useCallback(async () => { try { setD(await apiFetch('/api/admin/moderation/sanctions')); } catch (e) { n.fail(e); } }, []); useEffect(() => { void load(); }, [load]);
  async function lift(id: number) { try { const r = await apiFetch<{ message: string }>(`/api/admin/moderation/users/${id}/sanction`, { method: 'POST', body: { type: 'unmute' } }); n.ok(r.message); await load(); } catch (e) { n.fail(e); } }
  async function suspend(id: number) { if (!(await confirmDialog('Suspendre ce compte ? Le membre sera déconnecté.', { confirmLabel: 'Suspendre' }))) return; const reason = (await promptDialog('Motif de la suspension :', { title: 'Suspendre le compte' })) || 'Décision de la modération'; try { const r = await apiFetch<{ message: string }>(`/api/admin/moderation/users/${id}/sanction`, { method: 'POST', body: { type: 'suspend', reason } }); n.ok(r.message); await load(); } catch (e) { n.fail(e); } }
  if (!d) return <div className="x-card"><Empty>Chargement…</Empty></div>;
  return <div className="x-grid two"><div className="x-card"><h3><VolumeX size={15} style={{ verticalAlign: -2 }} /> Membres en sourdine</h3><Alerts error={n.error} notice={n.notice} />{d.muted.length === 0 ? <Empty>Aucun membre en sourdine.</Empty> : <div className="x-list">{d.muted.map(m => <div className="x-row" key={m.id}><div className="grow"><b data-no-i18n>{m.name}</b><small>jusqu’au {fmtDate(m.muted_until)}</small></div><button className="x-btn sm" onClick={() => void lift(m.id)}>Lever</button><button className="x-btn sm danger" onClick={() => void suspend(m.id)}><UserX size={13} /> Suspendre</button></div>)}</div>}</div>
    <div className="x-card"><h3><Ban size={15} style={{ verticalAlign: -2 }} /> Points de sanction actifs</h3>{d.strikes.length === 0 ? <Empty>Aucun point actif.</Empty> : <div className="x-list">{d.strikes.map(s => <div className="x-row" key={s.id}><div className="grow"><b data-no-i18n>{s.name} <span className="x-badge warn">+{s.points}</span></b><small>{s.reason} · {fmtDate(s.created_at)}{s.expires_at ? ` · expire le ${fmtDate(s.expires_at, false)}` : ''}</small></div></div>)}</div>}</div></div>;
}

function Settings({ ov, onSaved }: { ov: Overview; onSaved: () => void }) {
  const n = useNotice(); const [v, setV] = useState<Record<string, string>>(ov.settings);
  async function save() { try { const r = await apiFetch<{ message: string }>('/api/admin/moderation/settings', { method: 'PUT', body: { settings: v } }); n.ok(r.message); onSaved(); } catch (e) { n.fail(e); } }
  return <div className="x-card"><h3>Seuils et sanctions</h3><p className="sub">Un contenu cumule des points (règles, liens, majuscules, répétitions, flood…). Les seuils ci-dessous déclenchent l’action automatique.</p><Alerts error={n.error} notice={n.notice} />
    <div className="x-form cols">{SET_LABELS.map(([k, l, u]) => <label className="x-field" key={k}>{l}<input type="number" min={0} max={1000} value={v[k] ?? ''} onChange={e => setV({ ...v, [k]: e.target.value })} /><small>{u}</small></label>)}</div>
    <button className="x-btn primary" style={{ marginTop: 14 }} onClick={() => void save()}>Enregistrer</button></div>;
}
