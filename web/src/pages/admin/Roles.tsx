import { confirmDialog } from '../../lib/dialog';
import { Fragment, useCallback, useEffect, useMemo, useState } from 'react';
import { Lock, Pencil, Plus, RotateCcw, Save, ShieldCheck, Trash2, UserCog } from 'lucide-react';
import { apiFetch } from '../../lib/api';
import { useMe } from '../../lib/me';
import { Alerts, Empty, Modal, PageHead, Tabs, Toggle, useNotice } from '../../components/ui';

type Reg = { permission_key: string; module: string; label: string; description: string; default_roles: string };
type CustomRole = { id: number; slug: string; name: string; description: string | null; color: string; admin_space: number; users: number };
type Matrix = { registry: Reg[]; roles: Record<string, Record<string, boolean>>; role_counts: Record<string, number>; custom_roles: CustomRole[] };
type U = { id: number; name: string; email: string; role: string; status: string; custom_role_id?: number | null; custom_role_name?: string | null };
type UP = { key: string; module: string; label: string; role_allowed: boolean; override: boolean | null; effective: boolean };
const ROLES: [string, string, string][] = [['member', 'Membre', 'Accès de base à l’espace communautaire'], ['moderator', 'Modérateur', 'Modération des contenus et assistance'], ['admin', 'Administrateur', 'Gestion de la communauté']];
const ROLE_FR: Record<string, string> = { member: 'Membre', moderator: 'Modérateur', admin: 'Administrateur', super_admin: 'Super-administrateur' };

export default function Roles() {
  const { isSuper, me } = useMe(); const n = useNotice(); const [tab, setTab] = useState<'matrix' | 'users'>('matrix');
  const [m, setM] = useState<Matrix | null>(null); const [draft, setDraft] = useState<Record<string, Record<string, boolean>>>({}); const [busy, setBusy] = useState(false);
  const load = useCallback(async () => { try { const d = await apiFetch<Matrix>('/api/superadmin/permissions'); setM(d); setDraft(JSON.parse(JSON.stringify(d.roles))); } catch (e) { n.fail(e); } }, []);
  useEffect(() => { if (isSuper) void load(); }, [isSuper, load]);
  const allRoles: [string, string, string][] = [...ROLES, ...(m?.custom_roles || []).map(c => [`role:${c.id}`, c.name, c.description || 'Rôle personnalisé'] as [string, string, string])];
  const [roleForm, setRoleForm] = useState<null | Partial<CustomRole> & { copy_from?: string }>(null);
  const modules = useMemo(() => { const g: Record<string, Reg[]> = {}; m?.registry.forEach(r => (g[r.module] ||= []).push(r)); return g; }, [m]);
  const changed = (role: string) => m ? Object.keys(draft[role] || {}).filter(k => draft[role][k] !== m.roles[role][k]).length : 0;
  async function save(role: string) {
    setBusy(true); try { const r = await apiFetch<{ message: string }>(`/api/superadmin/roles/${role}/permissions`, { method: 'PUT', body: { permissions: draft[role] } }); n.ok(r.message); await load(); } catch (e) { n.fail(e); } finally { setBusy(false); }
  }
  if (!isSuper) return <div className="x-page"><Empty icon={<Lock size={32} />}>La gestion des rôles et des permissions est réservée au super-administrateur.</Empty></div>;
  return <div className="x-page">
    <PageHead title="Rôles & permissions" sub="Le super-administrateur décide qui fait quoi. Chaque nouvelle fonctionnalité de l’application est enregistrée automatiquement dans cette liste.">
      <span className="x-badge info"><ShieldCheck size={12} style={{ verticalAlign: -2 }} /> {m?.registry.length ?? '…'} permissions enregistrées</span></PageHead>
    <Alerts error={n.error} notice={n.notice} />
    <Tabs value={tab} onChange={setTab} items={[['matrix', 'Droits par rôle'], ['users', 'Utilisateurs & dérogations']]} />
    {tab === 'matrix' ? (!m ? <Empty>Chargement…</Empty> : <>
      <div className="x-kpis">{allRoles.map(([k, l, d]) => <div className="x-kpi" key={k}><span>{l}</span><b>{m.role_counts[k] ?? 0}</b><small>{d}</small></div>)}{false && <div />}<div className="x-kpi"><span>Super-administrateur</span><b>{m.role_counts.super_admin ?? 0}</b><small>Tous les droits, non modifiables</small></div></div>
      <div className="x-card"><div className="x-head" style={{ marginBottom: 8 }}><div><h3 style={{ margin: 0 }}>Rôles personnalisés</h3><p className="sub" style={{ margin: '4px 0 0' }}>Créez vos propres rôles (ex. Trésorier, Responsable des événements) et choisissez précisément ce qu’ils peuvent faire.</p></div><button className="x-btn primary" onClick={() => setRoleForm({ name: '', description: '', color: '#6366f1', admin_space: 0, copy_from: 'member' })}><Plus size={15} /> Créer un rôle</button></div>
        {m.custom_roles.length === 0 ? <p className="sub">Aucun rôle personnalisé.</p> : <div className="x-list">{m.custom_roles.map(c => <div className="x-row" key={c.id}><span style={{ width: 12, height: 12, borderRadius: 4, background: c.color, flex: '0 0 12px' }} /><div className="grow"><b data-no-i18n>{c.name}</b><small>{c.description || 'Sans description'} · {c.users} utilisateur(s) · {c.admin_space ? 'accès à l’espace d’administration' : 'espace membre'}</small></div>
          <button className="x-btn sm" onClick={() => setRoleForm(c)}><Pencil size={13} /> Modifier</button><button className="x-btn sm danger" aria-label="Supprimer" onClick={async () => { if (!(await confirmDialog(`Supprimer le rôle « ${c.name} » ? Ses ${c.users} utilisateur(s) redeviendront simples membres.`, { confirmLabel: 'Supprimer' }))) return; try { const r = await apiFetch<{ message: string }>(`/api/superadmin/roles/${c.id}`, { method: 'DELETE', body: { reassign: true } }); n.ok(r.message); await load(); } catch (e) { n.fail(e); } }}><Trash2 size={13} /></button></div>)}</div>}</div>
      <div className="x-card" style={{ padding: 0 }}><div className="x-table-wrap" style={{ border: 0 }}><table className="x-table x-matrix"><thead><tr><th>Fonctionnalité</th>{allRoles.map(([k, l]) => <th key={k} style={{ textAlign: 'center' }}>{l}</th>)}<th style={{ textAlign: 'center' }}>Super-admin</th></tr></thead>
        <tbody>{Object.entries(modules).map(([mod, perms]) => <Fragment key={mod}>
          <tr className="x-mod"><td colSpan={5}>{mod}</td></tr>
          {perms.map(p => <tr key={p.permission_key}><td><b>{p.label}</b><br /><small style={{ color: 'var(--muted)' }}>{p.description} · <code>{p.permission_key}</code></small></td>
            {allRoles.map(([role]) => <td key={role} style={{ textAlign: 'center' }}><Toggle checked={!!draft[role]?.[p.permission_key]} label={`${p.label} - ${role}`} onChange={v => setDraft({ ...draft, [role]: { ...draft[role], [p.permission_key]: v } })} /></td>)}
            <td style={{ textAlign: 'center' }}><Toggle checked onChange={() => undefined} disabled label="Toujours autorisé" /></td></tr>)}</Fragment>)}</tbody></table></div></div>
      <div className="x-head-actions" style={{ position: 'sticky', bottom: 70, background: 'var(--surface)', padding: 10, border: '1px solid var(--border)', borderRadius: 12, zIndex: 3 }}>
        {allRoles.map(([role, label]) => <button key={role} className="x-btn primary" disabled={busy || !changed(role)} onClick={() => void save(role)}><Save size={15} /> {label}{changed(role) ? ` (${changed(role)})` : ''}</button>)}
        <button className="x-btn" onClick={() => m && setDraft(JSON.parse(JSON.stringify(m.roles)))}><RotateCcw size={15} /> Annuler</button></div>
    </>) : <UsersPanel me={me?.id} custom={m?.custom_roles || []} onChanged={() => void load()} />}
    {roleForm && <Modal title={roleForm.id ? 'Modifier le rôle' : 'Créer un rôle'} onClose={() => setRoleForm(null)}><RoleForm initial={roleForm} onDone={async msg => { setRoleForm(null); n.ok(msg); await load(); }} /></Modal>}
  </div>;
}

function RoleForm({ initial, onDone }: { initial: Partial<CustomRole> & { copy_from?: string }; onDone: (m: string) => void }) {
  const n = useNotice(); const [f, setF] = useState(initial); const [busy, setBusy] = useState(false);
  async function submit(e: React.FormEvent) { e.preventDefault(); setBusy(true); try { const r = await apiFetch<{ message: string }>(f.id ? `/api/superadmin/roles/${f.id}` : '/api/superadmin/roles', { method: f.id ? 'PATCH' : 'POST', body: f }); onDone(r.message); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  return <form className="x-form" onSubmit={submit}><Alerts error={n.error} /><label className="x-field">Nom du rôle<input required minLength={2} maxLength={80} value={f.name || ''} onChange={e => setF({ ...f, name: e.target.value })} /></label><label className="x-field">Description<input maxLength={250} value={f.description || ''} onChange={e => setF({ ...f, description: e.target.value })} /></label>
    <div className="x-form cols"><label className="x-field">Couleur<input type="color" value={f.color || '#6366f1'} onChange={e => setF({ ...f, color: e.target.value })} /></label>{!f.id && <label className="x-field">Partir des droits de<select value={f.copy_from} onChange={e => setF({ ...f, copy_from: e.target.value })}><option value="member">Membre</option><option value="moderator">Modérateur</option><option value="admin">Administrateur</option></select></label>}</div>
    <label className="x-field row"><span>Accès à l’espace d’administration<small>Le rôle voit le menu d’administration, limité aux permissions accordées.</small></span><input type="checkbox" checked={!!f.admin_space} onChange={e => setF({ ...f, admin_space: e.target.checked ? 1 : 0 })} style={{ width: 20, height: 20 }} /></label><button className="x-btn primary" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button></form>;
}

function UsersPanel({ me, custom, onChanged }: { me?: number; custom: CustomRole[]; onChanged: () => void }) {
  const n = useNotice(); const [q, setQ] = useState(''); const [users, setUsers] = useState<U[]>([]); const [edit, setEdit] = useState<U | null>(null);
  const load = useCallback(async () => { try { setUsers((await apiFetch<{ users: U[] }>(`/api/superadmin/users?q=${encodeURIComponent(q)}`)).users); } catch (e) { n.fail(e); } }, [q]);
  useEffect(() => { const t = window.setTimeout(() => void load(), 200); return () => window.clearTimeout(t); }, [load]);
  async function setRole(u: U, role: string) {
    if (role === 'super_admin' && !await confirmDialog(`Donner TOUS les droits à ${u.name} (super-administrateur) ?`)) return;
    try { const r = await apiFetch<{ message: string }>(`/api/superadmin/users/${u.id}/role`, { method: 'PATCH', body: { role } }); n.ok(r.message); await load(); onChanged(); } catch (e) { n.fail(e); }
  }
  return <div className="x-card"><Alerts error={n.error} notice={n.notice} />
    <div className="x-search" style={{ marginBottom: 12 }}><input value={q} onChange={e => setQ(e.target.value)} placeholder="Rechercher un utilisateur par nom ou e-mail…" aria-label="Rechercher un utilisateur" /></div>
    {users.length === 0 ? <Empty>Aucun utilisateur.</Empty> : <div className="x-list">{users.map(u => <div className="x-row" key={u.id}>
      <div className="grow"><b><span data-no-i18n>{u.name}</span>{u.id === me ? ' (vous)' : ''}</b><small data-no-i18n>{u.email} · {u.status}{u.custom_role_name ? ` · ${u.custom_role_name}` : ''}</small></div>
      <select className="x-input" style={{ width: 'auto' }} value={u.custom_role_id ? `role:${u.custom_role_id}` : u.role} disabled={u.id === me} onChange={e => void setRole(u, e.target.value)} aria-label={`Rôle de ${u.name}`}>{Object.entries(ROLE_FR).map(([k, v]) => <option key={k} value={k}>{v}</option>)}{custom.map(c => <option key={c.id} value={`role:${c.id}`}>{c.name} (perso.)</option>)}</select>
      <button className="x-btn sm" disabled={u.role === 'super_admin'} onClick={() => setEdit(u)}><UserCog size={14} /> Permissions</button></div>)}</div>}
    {edit && <UserPerms u={edit} onClose={() => setEdit(null)} />}</div>;
}

function UserPerms({ u, onClose }: { u: U; onClose: () => void }) {
  const n = useNotice(); const [perms, setPerms] = useState<UP[]>([]); const [over, setOver] = useState<Record<string, boolean | null>>({}); const [busy, setBusy] = useState(false);
  useEffect(() => { apiFetch<{ permissions: UP[] }>(`/api/superadmin/users/${u.id}/permissions`).then(d => { setPerms(d.permissions); setOver(Object.fromEntries(d.permissions.map(p => [p.key, p.override]))); }).catch(n.fail); }, [u.id]);
  const dirty = perms.filter(p => over[p.key] !== p.override);
  async function save() { setBusy(true); try { const r = await apiFetch<{ message: string }>(`/api/superadmin/users/${u.id}/permissions`, { method: 'PUT', body: { overrides: Object.fromEntries(dirty.map(p => [p.key, over[p.key]])) } }); n.ok(r.message); window.setTimeout(onClose, 700); } catch (e) { n.fail(e); } finally { setBusy(false); } }
  const mods = perms.reduce<Record<string, UP[]>>((g, p) => { (g[p.module] ||= []).push(p); return g; }, {});
  return <Modal title={`Permissions de ${u.name}`} onClose={onClose} wide><Alerts error={n.error} notice={n.notice} />
    <p className="x-alert" style={{ background: 'var(--soft)' }}>Rôle de base : <b>{ROLE_FR[u.role]}</b>. Une dérogation « Autoriser » ou « Refuser » remplace le réglage du rôle pour cette personne uniquement.</p>
    {Object.entries(mods).map(([mod, list]) => <div key={mod}><h4 style={{ margin: '16px 0 4px', fontSize: 12 }}>{mod}</h4>{list.map(p => { const o = over[p.key]; const eff = o ?? p.role_allowed;
      return <div className="x-row" key={p.key}><div className="grow"><b>{p.label}</b><small>Rôle : {p.role_allowed ? 'autorisé' : 'refusé'} → effectif : <b style={{ color: eff ? 'var(--okc)' : 'var(--danger)' }}>{eff ? 'autorisé' : 'refusé'}</b></small></div>
        <div className="x-seg">{([['inherit', 'Hériter', null], ['allow', 'Autoriser', true], ['deny', 'Refuser', false]] as const).map(([k, l, v]) => <button key={k} className={o === v ? 'on' : ''} onClick={() => setOver({ ...over, [p.key]: v })}>{l}</button>)}</div></div>; })}</div>)}
    <div className="x-head-actions" style={{ marginTop: 16 }}><button className="x-btn primary" disabled={busy || !dirty.length} onClick={() => void save()}><Save size={15} /> Enregistrer ({dirty.length})</button><button className="x-btn" onClick={onClose}>Annuler</button></div></Modal>;
}
