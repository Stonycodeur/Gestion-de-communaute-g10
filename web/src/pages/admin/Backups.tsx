import { confirmDialog } from '../../lib/dialog';
import { useCallback, useEffect, useState } from 'react';
import { AlertTriangle, CalendarClock, Cog, DatabaseBackup, Download, History, Play, Plus, Trash2, Undo2 } from 'lucide-react';
import { downloadBlob, fetchBlob } from '../../lib/files';
import { API, apiFetch, authHeaders } from '../../lib/api';
import { useMe } from '../../lib/me';
import { Alerts, Empty, Modal, PageHead, Tabs, bytes, fmtDate, useNotice } from '../../components/ui';

type Backup = { id: number; filename: string; kind: 'manual' | 'auto' | 'pre_restore'; scope: 'full' | 'data'; status: 'ok' | 'failed'; size_bytes: number; tables_count: number; rows_count: number; note: string | null; error_message: string | null; created_at: string; expires_at: string | null; created_by_name: string | null };
type Sched = { id: number; name: string; scope: 'full' | 'data'; frequency: 'hourly' | 'daily' | 'weekly' | 'monthly'; run_time: string; weekday: number | null; month_day: number | null; retention_days: number; enabled: number; last_run_at: string | null; last_status: string | null; next_run_at: string | null };
type TrashItem = { id: number; entity_type: string; label: string; deleted_at: string; days_left: number; deleted_by_name: string | null };
const KIND: Record<string, [string, string]> = { manual: ['Manuelle', 'info'], auto: ['Automatique', 'ok'], pre_restore: ['Sécurité avant restauration', 'warn'] };
const FREQ: Record<string, string> = { hourly: 'Toutes les heures', daily: 'Chaque jour', weekly: 'Chaque semaine', monthly: 'Chaque mois' };
const DAYS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
const TYPE_FR: Record<string, string> = { user: 'Compte', event: 'Événement', meeting: 'Réunion', poll: 'Sondage', group: 'Groupe', message: 'Message', document: 'Document', countries: 'Pays', regions: 'Région', cities: 'Ville', branches: 'Branche', continents: 'Continent', currencies: 'Devise', app_languages: 'Langue' };
const when = (s: Sched) => `${FREQ[s.frequency]}${s.frequency === 'weekly' ? ` (${DAYS[s.weekday ?? 1]})` : s.frequency === 'monthly' ? ` (le ${s.month_day})` : ''} à ${s.frequency === 'hourly' ? `:${s.run_time.slice(3)}` : s.run_time}`;

export default function Backups() {
  const { can, isSuper } = useMe(); const n = useNotice(); const restore = can('backups.restore');
  const [tab, setTab] = useState<'backups' | 'schedules' | 'system' | 'restore' | 'trash'>('backups');
  const [backups, setBackups] = useState<Backup[]>([]); const [schedules, setSchedules] = useState<Sched[]>([]); const [info, setInfo] = useState<{ server_time: string; trash_count: number; last_scheduler_check: string | null }>({ server_time: '', trash_count: 0, last_scheduler_check: null });
  const [busy, setBusy] = useState(false); const [editSched, setEditSched] = useState<Partial<Sched> | null>(null); const [restoring, setRestoring] = useState<Backup | null>(null);
  const load = useCallback(async () => { try { const d = await apiFetch<any>('/api/admin/backups'); setBackups(d.backups); setSchedules(d.schedules); setInfo({ server_time: d.server_time, trash_count: d.trash_count, last_scheduler_check: d.last_scheduler_check }); } catch (e) { n.fail(e); } }, []);
  useEffect(() => { void load(); }, [load]);
  const run = async (fn: () => Promise<{ message: string }>) => { setBusy(true); n.clear(); try { n.ok((await fn()).message); await load(); } catch (e) { n.fail(e); } finally { setBusy(false); } };
  const [dl, setDl] = useState<Backup | null>(null);
  async function download(b: Backup, format: 'gz' | 'sql' | 'json' | 'csv') { try { const f = await fetchBlob(`/api/admin/backups/${b.id}/download?format=${format}`); downloadBlob(f.blob, f.name !== 'fichier' ? f.name : `${b.filename.replace('.sql.gz', '')}.${format === 'csv' ? 'zip' : format}`); setDl(null); } catch (e) { n.fail(e); } }

  return <div className="x-page">
    <PageHead title="Sauvegardes & restauration" sub="Protégez la communauté : planifiez des sauvegardes automatiques et retrouvez toute donnée supprimée par erreur pendant 90 jours.">
      <button className="x-btn primary" disabled={busy} onClick={() => void run(() => apiFetch('/api/admin/backups', { method: 'POST', body: { scope: 'full', note: 'Sauvegarde manuelle' } }))}><DatabaseBackup size={16} /> {busy ? 'Sauvegarde…' : 'Sauvegarder maintenant'}</button></PageHead>
    <Alerts error={n.error} notice={n.notice} />
    <div className="x-kpis">
      <div className="x-kpi"><span>Sauvegardes conservées</span><b>{backups.filter(b => b.status === 'ok').length}</b><small>{backups[0] ? `Dernière : ${fmtDate(backups[0].created_at)}` : 'Aucune pour le moment'}</small></div>
      <div className="x-kpi"><span>Planifications actives</span><b>{schedules.filter(s => s.enabled).length}</b><small>{schedules.find(s => s.enabled && s.next_run_at) ? `Prochaine : ${fmtDate(schedules.filter(s => s.enabled && s.next_run_at).sort((a, b) => String(a.next_run_at).localeCompare(String(b.next_run_at)))[0].next_run_at)}` : 'Aucune planification'}</small></div>
      <div className="x-kpi"><span>Corbeille</span><b>{info.trash_count}</b><small>éléments restaurables (90 jours)</small></div>
      <div className="x-kpi"><span>Heure du serveur</span><b style={{ fontSize: 17 }}>{info.server_time ? fmtDate(info.server_time) : '-'}</b><small>Les heures de planification suivent cette horloge</small></div></div>
    <Tabs value={tab} onChange={setTab} items={[['backups', 'Sauvegardes', backups.length], ['schedules', 'Planification', schedules.length], ['system', 'Tâches système'], ...(restore ? [['restore', 'Restauration'], ['trash', 'Corbeille', info.trash_count || ''] as ['trash', string, number | string]] as ['restore', string][] : [])]} />

    {tab === 'backups' && <div className="x-card">{backups.length === 0 ? <Empty icon={<DatabaseBackup size={30} />}>Aucune sauvegarde. Lancez-en une maintenant ou créez une planification.</Empty> : <div className="x-list">{backups.map(b => <div className="x-row" key={b.id}>
      <div className="grow"><b>{fmtDate(b.created_at)} <span className={`x-badge ${KIND[b.kind][1]}`}>{KIND[b.kind][0]}</span> {b.status === 'failed' && <span className="x-badge err">Échec</span>}</b>
        <small>{b.status === 'ok' ? `${b.scope === 'full' ? 'Complète' : 'Données seules'} · ${b.tables_count} tables · ${b.rows_count} lignes · ${bytes(b.size_bytes)}` : b.error_message}{b.created_by_name ? ` · par ${b.created_by_name}` : ''}{b.note ? ` · ${b.note}` : ''}{b.expires_at ? ` · conservée jusqu’au ${fmtDate(b.expires_at, false)}` : ''}</small></div>
      <div className="acts">{b.status === 'ok' && restore && <button className="x-btn sm" onClick={() => { setRestoring(b); setTab('restore'); }}><Undo2 size={14} /> Restaurer</button>}
        {b.status === 'ok' && restore && <button className="x-btn sm" onClick={() => setDl(b)}><Download size={14} /> Exporter</button>}
        <button className="x-btn sm danger" aria-label="Supprimer" disabled={busy} onClick={async () => { if (await confirmDialog('Supprimer cette sauvegarde ?')) void run(() => apiFetch(`/api/admin/backups/${b.id}`, { method: 'DELETE' })); }}><Trash2 size={14} /></button></div></div>)}</div>}</div>}

    {tab === 'schedules' && <div className="x-card"><div className="x-head" style={{ marginBottom: 12 }}><div><h3 style={{ margin: 0 }}>Sauvegardes automatiques</h3><p className="sub" style={{ margin: '4px 0 0' }}>Choisissez quand chaque sauvegarde automatique a lieu. Elles s’exécutent via la tâche planifiée du serveur ; à défaut, au premier passage d’un utilisateur connecté après l’échéance.</p></div>
      <button className="x-btn primary" onClick={() => setEditSched({ name: '', scope: 'full', frequency: 'daily', run_time: '02:00', weekday: 1, month_day: 1, retention_days: 90, enabled: 1 })}><Plus size={15} /> Nouvelle planification</button></div>
      {schedules.length === 0 ? <Empty icon={<CalendarClock size={30} />}>Aucune planification : aucune sauvegarde automatique n’est programmée.</Empty> : <div className="x-list">{schedules.map(s => <div className="x-row" key={s.id}>
        <div className="grow"><b>{s.name} <span className={`x-badge ${s.enabled ? 'ok' : ''}`}>{s.enabled ? 'Active' : 'En pause'}</span> <span className="x-badge">{s.scope === 'full' ? 'Complète' : 'Données seules'}</span></b>
          <small>{when(s)} · conservation {s.retention_days} j · {s.enabled && s.next_run_at ? `prochaine : ${fmtDate(s.next_run_at)}` : 'en pause'}{s.last_run_at ? ` · dernière : ${fmtDate(s.last_run_at)} (${s.last_status === 'ok' ? 'réussie' : 'échec'})` : ''}</small></div>
        <div className="acts"><button className="x-btn sm" disabled={busy} onClick={() => void run(() => apiFetch(`/api/admin/backup-schedules/${s.id}/run`, { method: 'POST' }))}><Play size={14} /> Exécuter</button>
          <button className="x-btn sm" onClick={() => setEditSched(s)}>Modifier</button>
          <button className="x-btn sm danger" aria-label="Supprimer" onClick={async () => { if (await confirmDialog(`Supprimer la planification « ${s.name} » ?`)) void run(() => apiFetch(`/api/admin/backup-schedules/${s.id}`, { method: 'DELETE' })); }}><Trash2 size={14} /></button></div></div>)}</div>}
      <p className="x-alert" style={{ background: 'var(--soft)', marginTop: 14 }}>Dernière vérification du planificateur : {info.last_scheduler_check ? fmtDate(info.last_scheduler_check) : 'jamais'}. Pour une fiabilité maximale, planifiez <code>php api/cron/run_backups.php</code> toutes les 5 minutes (voir DEPLOY.md).</p></div>}

    {tab === 'system' && <SystemTasks />}
    {tab === 'restore' && restore && <RestorePanel backups={backups.filter(b => b.status === 'ok')} preselect={restoring} onDone={load} />}
    {tab === 'trash' && restore && <TrashPanel onChanged={load} />}
    {dl && <Modal title="Exporter la sauvegarde" onClose={() => setDl(null)}><p className="sub" style={{ color: 'var(--muted)' }}>Choisissez le format selon l’usage : restauration, lecture dans un tableur ou réutilisation dans une autre application.</p>
      <div className="x-modes">{([['sql', 'SQL (.sql)', 'Script lisible dans un éditeur ou importable dans MySQL/MariaDB (phpMyAdmin, ligne de commande).'], ['gz', 'SQL compressé (.sql.gz)', 'Format natif de G10, plus léger ; importable après décompression.'], ['json', 'JSON (.json)', 'Toutes les tables en JSON pour développeurs et autres applications. Mots de passe et jetons masqués.'], ['csv', 'CSV par table (.zip)', 'Un fichier CSV par table, ouvrable dans Excel, LibreOffice ou Google Sheets. Secrets masqués.']] as const).map(([k, l, d]) => <button type="button" key={k} onClick={() => void download(dl, k)}><b>{l}</b><small>{d}</small></button>)}</div></Modal>}
    {editSched && <ScheduleForm initial={editSched} onClose={() => setEditSched(null)} onSaved={m => { setEditSched(null); n.ok(m); void load(); }} />}
    {!restore && isSuper === false && <p className="x-alert" style={{ background: 'var(--soft)' }}>La restauration des données est réservée au super-administrateur. Si vous avez besoin d’une restauration, ouvrez une demande dans le Centre d’assistance.</p>}
  </div>;
}

function ScheduleForm({ initial, onClose, onSaved }: { initial: Partial<Sched>; onClose: () => void; onSaved: (m: string) => void }) {
  const n = useNotice(); const [f, setF] = useState<Partial<Sched>>(initial); const [busy, setBusy] = useState(false);
  async function submit(e: React.FormEvent) { e.preventDefault(); setBusy(true); try { const r = await apiFetch<{ message: string }>(f.id ? `/api/admin/backup-schedules/${f.id}` : '/api/admin/backup-schedules', { method: f.id ? 'PATCH' : 'POST', body: f }); onSaved(r.message); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  return <Modal title={f.id ? 'Modifier la planification' : 'Nouvelle planification'} onClose={onClose}><form className="x-form" onSubmit={submit}><Alerts error={n.error} />
    <label className="x-field">Nom<input required minLength={2} maxLength={120} value={f.name || ''} onChange={e => setF({ ...f, name: e.target.value })} placeholder="Ex. Sauvegarde de nuit" /></label>
    <div className="x-form cols"><label className="x-field">Fréquence<select value={f.frequency} onChange={e => setF({ ...f, frequency: e.target.value as Sched['frequency'] })}>{Object.entries(FREQ).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
      <label className="x-field">{f.frequency === 'hourly' ? 'À la minute (HH:MM → seule MM compte)' : 'Heure d’exécution'}<input type="time" required value={f.run_time || '02:00'} onChange={e => setF({ ...f, run_time: e.target.value })} /></label></div>
    {f.frequency === 'weekly' && <label className="x-field">Jour de la semaine<select value={f.weekday ?? 1} onChange={e => setF({ ...f, weekday: Number(e.target.value) })}>{DAYS.map((d, i) => <option key={d} value={i}>{d}</option>)}</select></label>}
    {f.frequency === 'monthly' && <label className="x-field">Jour du mois (1 à 28)<input type="number" min={1} max={28} value={f.month_day ?? 1} onChange={e => setF({ ...f, month_day: Number(e.target.value) })} /></label>}
    <div className="x-form cols"><label className="x-field">Contenu<select value={f.scope} onChange={e => setF({ ...f, scope: e.target.value as Sched['scope'] })}><option value="full">Complète (structure + données)</option><option value="data">Données seules (plus légère)</option></select></label>
      <label className="x-field">Conservation (jours)<input type="number" min={7} max={365} value={f.retention_days ?? 90} onChange={e => setF({ ...f, retention_days: Number(e.target.value) })} /></label></div>
    <label className="x-field row"><span>Planification active</span><input type="checkbox" checked={!!f.enabled} onChange={e => setF({ ...f, enabled: e.target.checked ? 1 : 0 })} style={{ width: 20, height: 20 }} /></label>
    <button className="x-btn primary" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button></form></Modal>;
}

function RestorePanel({ backups, preselect, onDone }: { backups: Backup[]; preselect: Backup | null; onDone: () => void }) {
  const n = useNotice(); const [id, setId] = useState<number>(preselect?.id || backups[0]?.id || 0); const [tables, setTables] = useState<Record<string, number>>({}); const [scope, setScope] = useState<'full' | 'data'>('full');
  const [mode, setMode] = useState<'missing' | 'replace' | 'full'>('missing'); const [sel, setSel] = useState<string[]>([]); const [confirm, setConfirm] = useState(''); const [busy, setBusy] = useState(false); const [result, setResult] = useState<any>(null);
  useEffect(() => { if (!id) return; setSel([]); setResult(null); apiFetch<{ tables: Record<string, number>; scope: 'full' | 'data' }>(`/api/superadmin/backups/${id}/tables`).then(d => { setTables(d.tables); setScope(d.scope); }).catch(n.fail); }, [id]);
  const needsConfirm = mode !== 'missing';
  async function go(dry: boolean) {
    setBusy(true); n.clear(); try { const r = await apiFetch<{ message: string; result: any }>(`/api/superadmin/backups/${id}/restore`, { method: 'POST', body: { mode, tables: sel, dry_run: dry, confirm } }); n.ok(r.message); setResult(r.result); if (!dry) { setConfirm(''); onDone(); } } catch (e) { n.fail(e); } finally { setBusy(false); }
  }
  if (!backups.length) return <div className="x-card"><Empty>Aucune sauvegarde disponible pour restaurer.</Empty></div>;
  const b = backups.find(x => x.id === id);
  return <div className="x-card"><h3>Restaurer des données</h3><p className="sub">Une sauvegarde de sécurité est créée automatiquement avant toute restauration. L’historique (sauvegardes, corbeille, journal d’audit) n’est jamais écrasé.</p>
    <Alerts error={n.error} notice={n.notice} />
    <div className="x-form"><label className="x-field">1. Sauvegarde source<select value={id} onChange={e => setId(Number(e.target.value))}>{backups.map(x => <option key={x.id} value={x.id}>{fmtDate(x.created_at)} - {KIND[x.kind][0]} - {x.rows_count} lignes</option>)}</select></label>
      <div className="x-field">2. Type de restauration
        <div className="x-modes">{([['missing', 'Récupérer les éléments manquants', 'Réinsère uniquement ce qui a disparu (compte, message, inscription…). Ne modifie rien d’existant. Recommandé.'], ['replace', 'Remplacer des tables', 'Remet les tables choisies dans l’état de la sauvegarde. Les changements récents de ces tables sont perdus.'], ['full', 'Restauration complète', scope === 'full' ? 'Remet toute la base dans l’état de la sauvegarde (structure incluse).' : 'Indisponible : cette sauvegarde ne contient que les données.']] as const).map(([k, l, d]) =>
          <button type="button" key={k} disabled={k === 'full' && scope !== 'full'} className={mode === k ? 'on' : ''} onClick={() => setMode(k)}><b>{l}</b><small>{d}</small></button>)}</div></div>
      {mode !== 'full' && <div className="x-field">3. Tables concernées {mode === 'missing' && <small>(vide = toutes)</small>}
        <div className="x-tables">{Object.entries(tables).map(([t, c]) => <label key={t} className={sel.includes(t) ? 'on' : ''}><input type="checkbox" checked={sel.includes(t)} onChange={e => setSel(e.target.checked ? [...sel, t] : sel.filter(x => x !== t))} />{t}<em>{c}</em></label>)}</div></div>}
      {needsConfirm && <label className="x-field"><span><AlertTriangle size={13} style={{ verticalAlign: -2 }} /> Tapez <b>RESTAURER</b> pour confirmer</span><input value={confirm} onChange={e => setConfirm(e.target.value)} placeholder="RESTAURER" /></label>}
      <div className="x-head-actions">{mode !== 'full' && <button className="x-btn" disabled={busy || (mode === 'replace' && !sel.length)} onClick={() => void go(true)}><History size={15} /> Simuler (aucune écriture)</button>}
        <button className="x-btn primary" disabled={busy || (needsConfirm && confirm !== 'RESTAURER') || (mode === 'replace' && !sel.length)} onClick={async () => { if (await confirmDialog(`Lancer la restauration depuis la sauvegarde du ${b ? fmtDate(b.created_at) : ''} ?`)) void go(false); }}><Undo2 size={15} /> {busy ? 'Restauration…' : 'Restaurer'}</button></div>
      {result && <div className="x-table-wrap"><table className="x-table"><thead><tr><th>Table</th><th>Lignes dans la sauvegarde</th><th>{result.dry ? 'Seraient restaurées' : 'Restaurées'}</th></tr></thead><tbody>
        {Object.entries(result.stats as Record<string, { seen: number; inserted: number }>).filter(([, v]) => v.seen > 0).map(([t, v]) => <tr key={t}><td>{t}</td><td>{v.seen}</td><td><b>{v.inserted}</b></td></tr>)}</tbody></table></div>}
      {result?.errors?.length > 0 && <div className="x-alert err">{(result.errors as string[]).map((e, i) => <div key={i}>{e}</div>)}</div>}</div></div>;
}

function TrashPanel({ onChanged }: { onChanged: () => void }) {
  const n = useNotice(); const [items, setItems] = useState<TrashItem[]>([]); const [types, setTypes] = useState<Record<string, number>>({}); const [type, setType] = useState(''); const [q, setQ] = useState(''); const [loading, setLoading] = useState(true); const [pick, setPick] = useState<number[]>([]);
  const load = useCallback(async () => { try { const d = await apiFetch<{ items: TrashItem[]; types: Record<string, number> }>(`/api/superadmin/trash?type=${type}&q=${encodeURIComponent(q)}`); setItems(d.items); setTypes(d.types); } catch (e) { n.fail(e); } finally { setLoading(false); } }, [type, q]);
  useEffect(() => { const t = window.setTimeout(() => void load(), 200); return () => window.clearTimeout(t); }, [load]);
  async function bulk(action: 'restore' | 'purge' | 'restore_all' | 'empty') {
    const msg = { restore: `Restaurer les ${pick.length} élément(s) sélectionné(s) ?`, purge: `Supprimer définitivement les ${pick.length} élément(s) sélectionné(s) ?`, restore_all: 'Restaurer tous les éléments de la corbeille ?', empty: 'Vider la corbeille ? Tous les éléments seront supprimés définitivement et ne pourront plus être restaurés.' }[action];
    if (!(await confirmDialog(msg, { confirmLabel: action === 'empty' || action === 'purge' ? 'Supprimer définitivement' : 'Restaurer', danger: action === 'empty' || action === 'purge' }))) return;
    try { const r = await apiFetch<{ message: string }>('/api/superadmin/trash/bulk', { method: 'POST', body: { action, ids: pick } }); n.ok(r.message); setPick([]); await load(); onChanged(); } catch (e) { n.fail(e); }
  }
  async function act(i: TrashItem, kind: 'restore' | 'purge') {
    if (kind === 'purge' && !await confirmDialog(`Supprimer définitivement « ${i.label} » ? Cette action est irréversible.`)) return;
    try { const r = await apiFetch<{ message: string }>(kind === 'restore' ? `/api/superadmin/trash/${i.id}/restore` : `/api/superadmin/trash/${i.id}`, { method: kind === 'restore' ? 'POST' : 'DELETE' }); n.ok(r.message); await load(); onChanged(); } catch (e) { n.fail(e); }
  }
  return <div className="x-card"><h3>Corbeille - restauration sous 90 jours</h3><p className="sub">Comptes, événements, réunions, sondages, groupes, messages, documents et paramètres supprimés. Passé 90 jours, l’élément est effacé définitivement.</p>
    <Alerts error={n.error} notice={n.notice} />
    <div className="x-form cols" style={{ marginBottom: 10 }}><div className="x-search"><input value={q} onChange={e => setQ(e.target.value)} placeholder="Rechercher un élément supprimé…" aria-label="Rechercher" /></div>
      <label className="x-field"><select value={type} onChange={e => setType(e.target.value)} aria-label="Type"><option value="">Tous les types</option>{Object.entries(types).map(([t, c]) => <option key={t} value={t}>{TYPE_FR[t] || t} ({c})</option>)}</select></label></div>
    <div className="x-head-actions" style={{ marginBottom: 10 }}><label className="x-chip" style={{ gap: 8 }}><input type="checkbox" checked={items.length > 0 && pick.length === items.length} onChange={e => setPick(e.target.checked ? items.map(i => i.id) : [])} /> Tout sélectionner</label>
      <button className="x-btn sm" disabled={!pick.length} onClick={() => void bulk('restore')}><Undo2 size={13} /> Restaurer la sélection ({pick.length})</button><button className="x-btn sm danger" disabled={!pick.length} onClick={() => void bulk('purge')}><Trash2 size={13} /> Supprimer la sélection</button>
      <button className="x-btn sm" disabled={!items.length} onClick={() => void bulk('restore_all')}>Tout restaurer</button><button className="x-btn sm danger" disabled={!items.length} onClick={() => void bulk('empty')}>Vider la corbeille</button></div>
    {loading ? <Empty>Chargement…</Empty> : items.length === 0 ? <Empty icon={<Trash2 size={30} />}>La corbeille est vide.</Empty> : <div className="x-list">{items.map(i => <div className="x-row" key={i.id}><input type="checkbox" checked={pick.includes(i.id)} onChange={e => setPick(e.target.checked ? [...pick, i.id] : pick.filter(x => x !== i.id))} aria-label={`Sélectionner ${i.label}`} />
      <div className="grow"><b>{i.label} <span className="x-badge info">{TYPE_FR[i.entity_type] || i.entity_type}</span></b><small>Supprimé le {fmtDate(i.deleted_at)}{i.deleted_by_name ? ` par ${i.deleted_by_name}` : ''} · <span style={{ color: i.days_left <= 7 ? 'var(--danger)' : undefined }}>{i.days_left} jour(s) restant(s)</span></small></div>
      <div className="acts"><button className="x-btn sm primary" onClick={() => void act(i, 'restore')}><Undo2 size={14} /> Restaurer</button><button className="x-btn sm danger" aria-label="Supprimer définitivement" onClick={() => void act(i, 'purge')}><Trash2 size={14} /></button></div></div>)}</div>}</div>;
}

type Task = { task_key: string; label: string; interval_seconds: number; enabled: number; last_run_at: string | null; last_status: string | null; last_message: string | null };
function SystemTasks() {
  const n = useNotice(); const [tasks, setTasks] = useState<Task[]>([]); const [tz, setTz] = useState('');
  const load = useCallback(async () => { try { const d = await apiFetch<{ tasks: Task[]; timezone: string }>('/api/admin/system/tasks'); setTasks(d.tasks); setTz(d.timezone); } catch (e) { n.fail(e); } }, []);
  useEffect(() => { void load(); const t = window.setInterval(() => void load(), 15000); return () => window.clearInterval(t); }, [load]);
  const every = (s: number) => s >= 3600 ? `${s / 3600} h` : s >= 60 ? `${Math.round(s / 60)} min` : `${s} s`;
  async function run(t: Task) { try { const r = await apiFetch<{ message: string }>(`/api/admin/system/tasks/${t.task_key}/run`, { method: 'POST' }); n.ok(r.message); await load(); } catch (e) { n.fail(e); } }
  async function patch(t: Task, body: object) { try { await apiFetch(`/api/admin/system/tasks/${t.task_key}`, { method: 'PATCH', body: { enabled: !!t.enabled, interval_seconds: t.interval_seconds, ...body } }); await load(); } catch (e) { n.fail(e); } }
  return <div className="x-card"><h3><Cog size={15} style={{ verticalAlign: -2 }} /> Tâches planifiées intégrées</h3><p className="sub">Ces tâches s’exécutent automatiquement par l’application (aucune commande ni cron à configurer) tant qu’elle est utilisée. Fuseau : {tz}.</p><Alerts error={n.error} notice={n.notice} />
    <div className="x-list">{tasks.map(t => <div className="x-row" key={t.task_key}><div className="grow"><b>{t.label} <span className={`x-badge ${t.last_status === 'ok' ? 'ok' : t.last_status ? 'err' : ''}`}>{t.last_status === 'ok' ? 'OK' : t.last_status ? 'Échec' : 'Jamais exécutée'}</span></b>
      <small>Toutes les {every(t.interval_seconds)} · {t.last_run_at ? `dernière exécution : ${fmtDate(t.last_run_at)}` : 'en attente'}{t.last_message ? ` · ${t.last_message}` : ''}</small></div>
      <div className="acts"><button className="x-btn sm" onClick={() => void run(t)}><Play size={13} /> Exécuter</button><button className={`x-btn sm ${t.enabled ? '' : 'danger'}`} onClick={() => void patch(t, { enabled: !t.enabled })}>{t.enabled ? 'Désactiver' : 'Activer'}</button></div></div>)}</div></div>;
}
