import { useState } from 'react';
import { apiFetch } from '../lib/api';
import { countryList } from '../lib/countries';
import { alertDialog } from '../lib/dialog';
import PasswordInput from './PasswordInput';
import CountrySelect from './CountrySelect';
import { Alerts, Modal, useNotice } from './ui';

type Role = { value: string; label: string };
export type EditableMember = { id?: number; name?: string; email?: string; phone?: string; role?: string; custom_role_id?: number | null; status?: string; country_code?: string | null };

/** Création / modification d'un compte par l'administration (rôles limités à ceux que l'acteur a le droit d'attribuer). */
export default function MemberEditor({ initial, roles, onClose, onSaved }: { initial: EditableMember; roles: Role[]; onClose: () => void; onSaved: (msg: string) => void }) {
  const n = useNotice(); const isNew = !initial.id; const [busy, setBusy] = useState(false);
  const dial = (iso?: string | null) => { const c = countryList.find(x => x.code === iso); return c?.callingCodes?.[0] ? `+${String(c.callingCodes[0]).replace('+', '')}` : ''; };
  const stripDial = (phone?: string, iso?: string | null) => String(phone || '').replace(dial(iso), '').replace(/^\s+/, '');
  const [f, setF] = useState({ name: initial.name || '', email: initial.email || '', country_code: initial.country_code || '', phone: stripDial(initial.phone, initial.country_code), role: initial.custom_role_id ? `role:${initial.custom_role_id}` : initial.role || 'member', status: initial.status || 'active', password: '', send_welcome: true });
  async function submit(e: React.FormEvent) {
    e.preventDefault(); setBusy(true); n.clear();
    try {
      const body: Record<string, unknown> = { name: f.name, email: f.email, country_code: f.country_code, phone: f.phone, role: f.role };
      if (isNew) { body.status = f.status; body.password = f.password; body.send_welcome = f.send_welcome; }
      const r = await apiFetch<{ message: string; generated_password?: string | null }>(isNew ? '/api/admin/members' : `/api/admin/members/${initial.id}`, { method: isNew ? 'POST' : 'PUT', body });
      if (r.generated_password) await alertDialog(`Mot de passe temporaire (à transmettre au membre, il ne sera plus affiché) :\n\n${r.generated_password}`, { title: 'Compte créé', tone: 'success' });
      onSaved(r.message);
    } catch (err) { n.fail(err); } finally { setBusy(false); }
  }
  return <Modal title={isNew ? 'Ajouter un membre' : 'Modifier le compte'} onClose={onClose} wide><form className="x-form cols" onSubmit={submit}><div className="full"><Alerts error={n.error} /></div>
    <label className="x-field">Nom complet<input required minLength={2} maxLength={120} value={f.name} onChange={e => setF({ ...f, name: e.target.value })} /></label>
    <label className="x-field">Adresse e-mail<input type="email" required value={f.email} onChange={e => setF({ ...f, email: e.target.value })} /></label>
    <label className="x-field">Pays<CountrySelect value={f.country_code} onChange={v => setF({ ...f, country_code: v })} options={countryList.map(c => ({ code: c.code, name: c.name, dial: dial(c.code) }))} /></label>
    <label className="x-field">Téléphone (sans l’indicatif)<span className="phone-field">{f.country_code && <span className="phone-prefix" data-no-i18n>{dial(f.country_code)}</span>}<input inputMode="tel" value={f.phone} onChange={e => setF({ ...f, phone: e.target.value.replace(/[^0-9 ()-]/g, '') })} placeholder="Numéro" /></span></label>
    <label className="x-field">Rôle<select value={f.role} onChange={e => setF({ ...f, role: e.target.value })}>{roles.map(r => <option key={r.value} value={r.value}>{r.label}</option>)}</select></label>
    {isNew && <label className="x-field">Statut initial<select value={f.status} onChange={e => setF({ ...f, status: e.target.value })}><option value="active">Actif</option><option value="pending">En attente</option><option value="suspended">Suspendu</option><option value="inactive">Désactivé</option></select></label>}
    {isNew && <label className="x-field full">Mot de passe (laissez vide pour en générer un)<PasswordInput value={f.password} minLength={12} onChange={e => setF({ ...f, password: e.target.value })} autoComplete="new-password" /><small>12 caractères minimum, avec au moins une lettre et un chiffre.</small></label>}
    {isNew && <label className="x-field row full"><span>Envoyer un e-mail de bienvenue avec les accès</span><input type="checkbox" checked={f.send_welcome} onChange={e => setF({ ...f, send_welcome: e.target.checked })} style={{ width: 20, height: 20 }} /></label>}
    <div className="full"><button className="x-btn primary" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button></div></form></Modal>;
}
