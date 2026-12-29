import { useState } from 'react';
import { LogOut, ShieldAlert } from 'lucide-react';
import { apiFetch } from '../lib/api';
import { useMe } from '../lib/me';
import PasswordInput from './PasswordInput';
import { Alerts, useNotice } from './ui';

/** Bandeau « prise de contrôle » : permet à l'administrateur de revenir à son propre compte. */
export function ImpersonationBanner() {
  const t = sessionStorage.getItem('g10_admin_token'); if (!t) return null; const { me } = useMe();
  const back = () => { localStorage.setItem('g10_token', t); localStorage.setItem('g10_session', sessionStorage.getItem('g10_admin_session') || ''); sessionStorage.removeItem('g10_admin_token'); sessionStorage.removeItem('g10_admin_session'); window.location.assign('/admin'); };
  return <div className="imp-banner" role="status"><ShieldAlert size={16} /><span>Vous agissez en tant que <b data-no-i18n>{me?.name}</b>. Vos actions sont enregistrées.</span><button onClick={back}><LogOut size={14} /> Revenir à mon compte</button></div>;
}
/** Changement de mot de passe obligatoire (demandé par l'administration) : bloque l'interface jusqu'à la modification. */
export function ForcePasswordChange() {
  const { me, refresh } = useMe(); const n = useNotice(); const [f, setF] = useState({ current: '', next: '', confirm: '' }); const [busy, setBusy] = useState(false);
  if (!me?.must_change_password) return null;
  async function go(e: React.FormEvent) { e.preventDefault(); if (f.next !== f.confirm) { n.fail(new Error('La confirmation ne correspond pas.')); return; } setBusy(true); try { await apiFetch('/api/me/password', { method: 'POST', body: { current_password: f.current, new_password: f.next } }); await refresh(); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  return <div className="dlg-bg" role="dialog" aria-modal="true" aria-labelledby="fpc-t"><form className="dlg" style={{ textAlign: 'left' }} onSubmit={go}><div className="dlg-ic"><ShieldAlert size={24} /></div><h3 id="fpc-t" style={{ textAlign: 'center' }}>Choisissez un nouveau mot de passe</h3><p style={{ textAlign: 'center' }}>L’administration vous demande de changer votre mot de passe avant de continuer.</p><Alerts error={n.error} />
    <div className="x-form"><label className="x-field">Mot de passe actuel<PasswordInput required value={f.current} onChange={e => setF({ ...f, current: e.target.value })} autoComplete="current-password" /></label>
      <label className="x-field">Nouveau mot de passe<PasswordInput required minLength={12} value={f.next} onChange={e => setF({ ...f, next: e.target.value })} autoComplete="new-password" /><small>12 caractères minimum, avec au moins une lettre et un chiffre.</small></label>
      <label className="x-field">Confirmation<PasswordInput required value={f.confirm} onChange={e => setF({ ...f, confirm: e.target.value })} autoComplete="new-password" /></label><button className="x-btn primary" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button></div></form></div>;
}
