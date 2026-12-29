import PasswordInput from '../../components/PasswordInput';
import CountrySelect from '../../components/CountrySelect';
import { confirmDialog } from '../../lib/dialog';
import { useEffect, useState } from 'react';
import { Bell, KeyRound, Lock, Monitor, Moon, Palette, Save, Smartphone, Sun } from 'lucide-react';
import { apiFetch } from '../../lib/api';
import { DEFAULT_SETTINGS, applyAppearance, useMe, type UserSettings } from '../../lib/me';
import { Alerts, PageHead, Toggle, fmtDate, useNotice } from '../../components/ui';
import { useI18n } from '../../lib/i18n';
import { Ban, Globe2, Trash2, UserCog, Volume2 } from 'lucide-react';
import { playTone, TONES } from '../../lib/sound';
import { fmtDateObj, fmtNumber } from '../../components/ui';
import { countryList } from '../../lib/countries';
import { alertDialog, promptDialog } from '../../lib/dialog';

const ACCENTS = ['#4f53b7', '#6366f1', '#0d9488', '#10b981', '#f59e0b', '#ef4444', '#ec4899', '#0ea5e9'];
const NOTIFS: [keyof UserSettings['notifications'], string, string][] = [['system', 'Système et sécurité', 'Changements de rôle, validation de compte (toujours reçues dans l’application)'], ['events', 'Événements et réunions', 'Nouveautés, modifications, annulations, rappels'], ['groups', 'Groupes et discussions', 'Ajouts à un groupe, nominations d’administrateur'], ['support', 'Assistance', 'Réponses à vos demandes'], ['community', 'Communauté', 'Nouveaux documents, sondages et annonces'], ['email', 'E-mails', 'Invitations et rappels envoyés par e-mail']];
type Sess = { id: number; created_at: string; expires_at: string; current: number };

export default function SettingsModule() {
  const { settings: saved, applySettings, refresh } = useMe(); const { lang, languages, setLang } = useI18n(); const n = useNotice();
  const [s, setS] = useState<UserSettings>(saved); const [zones, setZones] = useState<string[]>([]); const [busy, setBusy] = useState(false);
  useEffect(() => { apiFetch<{ settings: UserSettings; timezones: string[] }>('/api/me/settings').then(d => { setS(d.settings); setZones(d.timezones); applySettings(d.settings); }).catch(n.fail); }, []);
  const set = (patch: Partial<UserSettings>) => { const next = { ...s, ...patch }; setS(next); applyAppearance(next); };
  async function save() { setBusy(true); n.clear(); try { const r = await apiFetch<{ message: string; settings: UserSettings }>('/api/me/settings', { method: 'PUT', body: { settings: s } }); applySettings(r.settings); n.ok(r.message); void refresh(); } catch (e) { n.fail(e); applyAppearance(saved); } finally { setBusy(false); } }

  return <div className="x-page">
    <PageHead title="Paramètres" sub="Personnalisez votre espace : apparence, notifications, confidentialité et sécurité. Les changements d’apparence s’appliquent immédiatement."><button className="x-btn primary" onClick={() => void save()} disabled={busy}><Save size={15} /> {busy ? 'Enregistrement…' : 'Enregistrer'}</button></PageHead>
    <Alerts error={n.error} notice={n.notice} />
    <div className="x-grid two">
      <div className="x-card"><h3><Palette size={15} style={{ verticalAlign: -2 }} /> Apparence</h3><p className="sub">Thème, couleur et confort de lecture.</p>
        <div className="x-form">
          <div className="x-field">Thème<div className="x-seg">{([['light', 'Clair', Sun], ['dark', 'Sombre', Moon], ['system', 'Automatique', Monitor]] as const).map(([k, l, Ic]) => <button key={k} className={s.theme === k ? 'on' : ''} onClick={() => set({ theme: k })}><Ic size={13} style={{ verticalAlign: -2 }} /> {l}</button>)}</div></div>
          <div className="x-field">Couleur d’accentuation<div className="x-swatches">{ACCENTS.map(c => <button key={c} aria-label={`Couleur ${c}`} className={s.accent === c ? 'on' : ''} style={{ background: c }} onClick={() => set({ accent: c })} />)}<input type="color" aria-label="Couleur personnalisée" value={s.accent} onChange={e => set({ accent: e.target.value })} /></div></div>
          <div className="x-field">Densité<div className="x-seg">{([['comfortable', 'Confortable'], ['compact', 'Compacte']] as const).map(([k, l]) => <button key={k} className={s.density === k ? 'on' : ''} onClick={() => set({ density: k })}>{l}</button>)}</div></div>
          <div className="x-field">Taille du texte<div className="x-seg">{([['sm', 'Petite'], ['md', 'Normale'], ['lg', 'Grande']] as const).map(([k, l]) => <button key={k} className={s.font_size === k ? 'on' : ''} onClick={() => set({ font_size: k })}>{l}</button>)}</div></div>
          {languages.length > 1 && <label className="x-field">Langue de l’interface<select data-no-i18n value={lang} onChange={e => { void setLang(e.target.value); set({ language: e.target.value }); }}>{languages.map(l => <option key={l.code} value={l.code}>{l.native_name || l.name}</option>)}</select><small>Le site change de langue instantanément.</small></label>}
          <label className="x-field">Page d’accueil après connexion<select value={s.start_page} onChange={e => set({ start_page: e.target.value })}><option value="home">Vue d’ensemble</option><option value="feed">Fil communautaire</option><option value="events">Événements</option><option value="groups">Groupes & discussions</option><option value="academy">Académie</option></select></label>
          <label className="x-field">Fuseau horaire<select value={s.timezone} onChange={e => set({ timezone: e.target.value })}>{(zones.length ? zones : [s.timezone]).map(z => <option key={z}>{z}</option>)}</select></label></div></div>
      <div className="x-card"><h3><Bell size={15} style={{ verticalAlign: -2 }} /> Notifications</h3><p className="sub">Choisissez ce que vous souhaitez recevoir.</p>
        <div className="x-list">{NOTIFS.map(([k, l, d]) => <div className="x-row" key={k}><div className="grow"><b>{l}</b><small>{d}</small></div><Toggle checked={s.notifications[k]} disabled={k === 'system'} label={l} onChange={v => setS({ ...s, notifications: { ...s.notifications, [k]: v } })} /></div>)}</div></div>
      <div className="x-card"><h3><Lock size={15} style={{ verticalAlign: -2 }} /> Confidentialité</h3><p className="sub">Contrôlez qui peut vous voir et vous contacter.</p>
        <div className="x-form">
          <label className="x-field">Visibilité de mon profil<select value={s.privacy.profile_visibility} onChange={e => setS({ ...s, privacy: { ...s.privacy, profile_visibility: e.target.value as UserSettings['privacy']['profile_visibility'] } })}><option value="public">Public</option><option value="members">Réservé aux membres</option><option value="private">Privé (administrateurs seulement)</option></select><small>Détermine si vous apparaissez dans l’annuaire et la recherche.</small></label>
          <label className="x-field">Messages privés<select value={s.privacy.allow_dm} onChange={e => setS({ ...s, privacy: { ...s.privacy, allow_dm: e.target.value as 'everyone' | 'nobody' } })}><option value="everyone">Tous les membres peuvent m’écrire</option><option value="nobody">Personne ne peut m’écrire (hors administration)</option></select><small>Vous restez joignable dans les groupes dont vous faites partie.</small></label></div></div>
      <AccountCard />
      <QuickReplies s={s} set={set} />
      <Regional s={s} set={set} />
      <Blocked />
      <Security />
    </div></div>;
}

function Security() {
  const n = useNotice(); const [f, setF] = useState({ current_password: '', new_password: '', confirm: '' }); const [sessions, setSessions] = useState<Sess[]>([]); const [busy, setBusy] = useState(false);
  const load = () => apiFetch<{ sessions: Sess[] }>('/api/me/sessions').then(d => setSessions(d.sessions)).catch(() => undefined);
  useEffect(() => { void load(); }, []);
  async function change(e: React.FormEvent) { e.preventDefault(); if (f.new_password !== f.confirm) { n.fail(new Error('La confirmation ne correspond pas.')); return; }
    setBusy(true); try { const r = await apiFetch<{ message: string }>('/api/me/password', { method: 'POST', body: { current_password: f.current_password, new_password: f.new_password } }); n.ok(r.message); setF({ current_password: '', new_password: '', confirm: '' }); void load(); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  async function revoke(id: number) { try { await apiFetch(`/api/me/sessions/${id}`, { method: 'DELETE' }); void load(); } catch (e) { n.fail(e); } }
  return <div className="x-card"><h3><KeyRound size={15} style={{ verticalAlign: -2 }} /> Sécurité</h3><p className="sub">Mot de passe, appareils connectés et gestion du compte.</p><Alerts error={n.error} notice={n.notice} />
    <form className="x-form" onSubmit={change}>
      <label className="x-field">Mot de passe actuel<PasswordInput autoComplete="current-password" required value={f.current_password} onChange={e => setF({ ...f, current_password: e.target.value })} /></label>
      <label className="x-field">Nouveau mot de passe<PasswordInput autoComplete="new-password" required minLength={12} value={f.new_password} onChange={e => setF({ ...f, new_password: e.target.value })} /><small>12 caractères minimum, avec au moins une lettre et un chiffre.</small></label>
      <label className="x-field">Confirmation<PasswordInput autoComplete="new-password" required value={f.confirm} onChange={e => setF({ ...f, confirm: e.target.value })} /></label>
      <button className="x-btn" disabled={busy}>Modifier le mot de passe</button></form>
    <h4 style={{ margin: '18px 0 4px', fontSize: 13 }}>Appareils connectés</h4>
    <div className="x-list">{sessions.map(s => <div className="x-row" key={s.id}><Smartphone size={17} /><div className="grow"><b>{s.current ? 'Cet appareil' : 'Autre appareil'}</b><small>Connecté le {fmtDate(s.created_at)} · expire le {fmtDate(s.expires_at)}</small></div>{!s.current && <button className="x-btn sm danger" onClick={() => void revoke(s.id)}>Déconnecter</button>}</div>)}</div>
    </div>;
}

function Blocked() {
  const n = useNotice(); const [list, setList] = useState<{ id: number; name: string; created_at: string }[]>([]);
  const load = () => apiFetch<{ blocked: any[] }>('/api/chats/blocks').then(d => setList(d.blocked)).catch(() => undefined); useEffect(() => { void load(); }, []);
  async function unblock(id: number) { try { const r = await apiFetch<{ message: string }>(`/api/chats/blocks/${id}`, { method: 'DELETE' }); n.ok(r.message); await load(); } catch (e) { n.fail(e); } }
  return <div className="x-card"><h3><Ban size={15} style={{ verticalAlign: -2 }} /> Contacts bloqués</h3><p className="sub">Les personnes bloquées ne peuvent plus vous écrire en privé.</p><Alerts error={n.error} notice={n.notice} />
    {list.length === 0 ? <p className="sub">Aucun contact bloqué.</p> : <div className="x-list">{list.map(b => <div className="x-row" key={b.id}><div className="grow"><b data-no-i18n>{b.name}</b><small>depuis le {fmtDate(b.created_at, false)}</small></div><button className="x-btn sm" onClick={() => void unblock(b.id)}>Débloquer</button></div>)}</div>}</div>;
}

function AccountCard() {
  const n = useNotice(); const { refresh } = useMe(); const [f, setF] = useState({ name: '', email: '', country_code: '', phone: '', current_password: '' }); const [orig, setOrig] = useState(''); const [canDelete, setCanDelete] = useState(true); const [busy, setBusy] = useState(false);
  const dial = (iso?: string) => { const c = countryList.find(x => x.code === iso); return c?.callingCodes?.[0] ? `+${String(c.callingCodes[0]).replace('+', '')}` : ''; };
  useEffect(() => { apiFetch<{ account: any; can_delete: boolean }>('/api/me/account').then(d => { const a = d.account; setF({ name: a.name || '', email: a.email || '', country_code: a.country_code || a.phone_country_code || '', phone: a.national_phone || '', current_password: '' }); setOrig(a.email || ''); setCanDelete(d.can_delete); }).catch(n.fail); }, []);
  async function save(e: React.FormEvent) { e.preventDefault(); setBusy(true); n.clear(); try { const r = await apiFetch<{ message: string }>('/api/me/account', { method: 'PUT', body: f }); n.ok(r.message); setOrig(f.email); setF({ ...f, current_password: '' }); void refresh(); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  async function remove() {
    if (!(await confirmDialog('Supprimer définitivement votre compte ? Vous serez déconnecté(e). Le super-administrateur pourra le restaurer pendant 90 jours.', { confirmLabel: 'Continuer' }))) return;
    const pw = await promptDialog('Saisissez votre mot de passe pour confirmer la suppression :', { title: 'Confirmer la suppression', placeholder: 'Mot de passe', confirmLabel: 'Supprimer mon compte' }); if (!pw) return;
    try { const r = await apiFetch<{ message: string }>('/api/me/account', { method: 'DELETE', body: { password: pw } }); await alertDialog(r.message, { tone: 'success', title: 'Compte supprimé' }); localStorage.removeItem('g10_token'); localStorage.removeItem('g10_session'); window.location.assign('/login'); } catch (err) { n.fail(err); }
  }
  return <div className="x-card"><h3><UserCog size={15} style={{ verticalAlign: -2 }} /> Mon compte</h3><p className="sub">Vos informations personnelles et de contact.</p><Alerts error={n.error} notice={n.notice} />
    <form className="x-form" onSubmit={save}>
      <label className="x-field">Nom complet<input required minLength={2} maxLength={120} value={f.name} onChange={e => setF({ ...f, name: e.target.value })} /></label>
      <label className="x-field">Adresse e-mail<input type="email" required value={f.email} onChange={e => setF({ ...f, email: e.target.value })} /></label>
      {f.email.trim().toLowerCase() !== orig.toLowerCase() && orig && <label className="x-field">Mot de passe actuel (requis pour changer d’e-mail)<PasswordInput value={f.current_password} onChange={e => setF({ ...f, current_password: e.target.value })} autoComplete="current-password" /></label>}
      <label className="x-field">Pays<CountrySelect value={f.country_code} onChange={v => setF({ ...f, country_code: v })} options={countryList.map(c => ({ code: c.code, name: c.name, dial: dial(c.code) }))} /></label>
      <label className="x-field">Téléphone (sans l’indicatif)<span className="phone-field">{f.country_code && <span className="phone-prefix" data-no-i18n>{dial(f.country_code)}</span>}<input inputMode="tel" value={f.phone} onChange={e => setF({ ...f, phone: e.target.value.replace(/[^0-9 ()-]/g, '') })} /></span></label>
      <button className="x-btn primary" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer mon compte'}</button></form>
    <div style={{ marginTop: 16, borderTop: '1px solid var(--border)', paddingTop: 14 }}>{canDelete ? <button className="x-btn danger" onClick={() => void remove()}>Supprimer mon compte</button> : <small className="sub">Le compte du super-administrateur ne peut pas être supprimé.</small>}</div></div>;
}
function Regional({ s, set }: { s: UserSettings; set: (p: Partial<UserSettings>) => void }) {
  const sample = new Date(); const ex = () => `${fmtDateObj(sample, true)} · ${fmtNumber(1234567.89)}`;
  return <div className="x-card"><h3><Globe2 size={15} style={{ verticalAlign: -2 }} /> Région, formats et accessibilité</h3><p className="sub">Adaptez l’affichage à vos habitudes : dates, heures, nombres et jours de la semaine.</p>
    <div className="x-form cols">
      <label className="x-field">Format de date<select value={s.date_format} onChange={e => set({ date_format: e.target.value as UserSettings['date_format'] })}><option value="auto">Automatique (selon la langue)</option><option value="dmy">JJ/MM/AAAA</option><option value="mdy">MM/JJ/AAAA</option><option value="ymd">AAAA-MM-JJ</option></select></label>
      <label className="x-field">Format de l’heure<select value={s.time_format} onChange={e => set({ time_format: e.target.value as UserSettings['time_format'] })}><option value="auto">Automatique</option><option value="24h">24 heures</option><option value="12h">12 heures (AM/PM)</option></select></label>
      <label className="x-field">Premier jour de la semaine<select value={s.week_start} onChange={e => set({ week_start: e.target.value as UserSettings['week_start'] })}><option value="auto">Automatique</option><option value="mon">Lundi</option><option value="sun">Dimanche</option><option value="sat">Samedi</option></select></label>
      <label className="x-field">Format des nombres<select value={s.number_format} onChange={e => set({ number_format: e.target.value as UserSettings['number_format'] })}><option value="auto">Automatique</option><option value="fr">1 234 567,89</option><option value="en">1,234,567.89</option></select></label></div>
    <p className="x-alert" style={{ background: 'var(--soft)', margin: '12px 0' }} data-no-i18n>{ex()}</p>
    <h4 style={{ margin: '4px 0 8px', fontSize: 13 }}><Volume2 size={14} style={{ verticalAlign: -2 }} /> Sonnerie des notifications</h4>
    <div className="x-form cols"><label className="x-field">Sonnerie<select value={s.sound} onChange={e => { set({ sound: e.target.value }); playTone(e.target.value, s.volume); }}>{TONES.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
      <label className="x-field">Volume ({s.volume} %)<input type="range" min={0} max={100} value={s.volume} onChange={e => set({ volume: Number(e.target.value) })} /></label></div>
    <button type="button" className="x-btn sm" style={{ marginTop: 8 }} onClick={() => playTone(s.sound, s.volume)}><Volume2 size={14} /> Tester la sonnerie</button>
    <div className="x-list" style={{ marginTop: 12 }}>
      <div className="x-row"><div className="grow"><b>Réduire les animations</b><small>Désactive les transitions et mouvements.</small></div><Toggle checked={s.reduce_motion} label="Réduire les animations" onChange={v => set({ reduce_motion: v })} /></div>
      <div className="x-row"><div className="grow"><b>Contraste élevé</b><small>Renforce les contours et les couleurs de texte.</small></div><Toggle checked={s.high_contrast} label="Contraste élevé" onChange={v => set({ high_contrast: v })} /></div></div></div>;
}

function QuickReplies({ s, set }: { s: UserSettings; set: (p: Partial<UserSettings>) => void }) {
  const [draft, setDraft] = useState(''); const list = s.quick_replies || [];
  return <div className="x-card"><h3>Réponses rapides</h3><p className="sub">Des phrases prêtes à l’emploi, accessibles par le bouton « + » des discussions (jusqu’à 30).</p>
    <div className="x-list qr-list">{list.map((r, i) => <div className="x-row" key={i}><input value={r} maxLength={300} onChange={e => set({ quick_replies: list.map((x, j) => (j === i ? e.target.value : x)) })} aria-label={`Réponse rapide ${i + 1}`} /><button className="x-btn sm danger" aria-label="Supprimer" onClick={() => set({ quick_replies: list.filter((_, j) => j !== i) })}><Trash2 size={13} /></button></div>)}</div>
    <form style={{ display: 'flex', gap: 8, marginTop: 10 }} onSubmit={e => { e.preventDefault(); const v = draft.trim(); if (v && list.length < 30) { set({ quick_replies: [...list, v] }); setDraft(''); } }}><input className="x-input" style={{ flex: 1 }} value={draft} maxLength={300} onChange={e => setDraft(e.target.value)} placeholder="Ex. Je vous réponds dans un instant" aria-label="Nouvelle réponse rapide" /><button className="x-btn primary" disabled={!draft.trim()}>Ajouter</button></form></div>;
}
