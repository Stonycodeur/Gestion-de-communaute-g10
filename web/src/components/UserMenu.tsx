import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CircleUserRound, CreditCard, Download, LogOut, Moon, Palette, RefreshCw, Settings as Cog, Sun, UserRound, ChevronDown, Volume2, Trash2, Upload } from 'lucide-react';
import { apiFetch } from '../lib/api';
import { useMe, type UserSettings } from '../lib/me';
import { useBrand } from '../lib/brand';
import { canInstall, installApp, isStandalone, onInstallChange } from '../lib/pwa';
import { TONES, clearCustomTone, getCustomTone, playTone, setCustomTone } from '../lib/sound';
import { alertDialog } from '../lib/dialog';
import { useI18n } from '../lib/i18n';
import UserAvatar from './Avatar';
import { Modal, Toggle } from './ui';

/** Menu flottant du compte (photo en haut à droite) : profil, personnalisation, installation, thème, déconnexion. */
export default function UserMenu({ name, role, onLogout }: { name: string; role: string; onLogout: () => void }) {
  const nav = useNavigate(); const { me, can, settings, applySettings, refresh } = useMe(); const brand = useBrand(); const [open, setOpen] = useState(false); const [perso, setPerso] = useState(false); const [, tick] = useState(0); const box = useRef<HTMLDivElement>(null);
  const admin = !!me && (['admin', 'super_admin', 'moderator'].includes(me.role) || (me as any).admin_space); const space = admin ? 'admin' : 'member'; const dark = document.documentElement.dataset.theme === 'dark';
  useEffect(() => { const h = (e: MouseEvent) => { if (box.current && !box.current.contains(e.target as Node)) setOpen(false); }; document.addEventListener('mousedown', h); return onInstallChange(() => tick(n => n + 1)) && (() => document.removeEventListener('mousedown', h)); }, []);
  const go = (p: string) => { setOpen(false); nav(`/${space}/${p}`); };
  const saveTheme = () => { const next = dark ? 'light' : 'dark'; applySettings({ ...settings, theme: next }); void apiFetch('/api/me/settings', { method: 'PUT', body: { settings: { theme: next } } }).catch(() => undefined); setOpen(false); };
  async function sync() { setOpen(false); await refresh(); window.dispatchEvent(new Event('g10-sync')); await alertDialog('Vos données ont été actualisées.', { tone: 'success', title: 'Synchronisation' }); window.location.reload(); }
  async function install() {
    setOpen(false); if (isStandalone()) { await alertDialog('L’application est déjà installée sur cet appareil.', { tone: 'success', title: 'Installer l’application' }); return; }
    if (canInstall()) { await installApp(); return; }
    const links = [brand.android && `Android : ${brand.android}`, brand.ios && `iPhone / iPad : ${brand.ios}`, brand.web && `Application : ${brand.web}`].filter(Boolean).join('\n');
    await alertDialog((links ? links + '\n\n' : '') + 'Pour installer depuis le navigateur : Chrome / Edge → menu ⋮ → « Installer l’application » ; Safari (iPhone) → Partager → « Sur l’écran d’accueil ».', { title: 'Installer l’application' });
  }
  const items: [JSX.Element, string, () => void, string?][] = [
    [<UserRound size={17} />, 'Mon profil', () => go('profile')], ...(can('cards.view_own') ? [[<CreditCard size={17} />, 'Ma carte membre', () => go('card')] as [JSX.Element, string, () => void]] : []),
    [<Cog size={17} />, 'Mes paramètres et mon compte', () => go('settings')], [<Palette size={17} />, 'Personnaliser', () => { setOpen(false); setPerso(true); }], [<RefreshCw size={17} />, 'Synchronisation', () => void sync()],
    [<Download size={17} />, 'Installer l’application', () => void install()], [dark ? <Sun size={17} /> : <Moon size={17} />, dark ? 'Thème clair' : 'Thème sombre', saveTheme], [<LogOut size={17} />, 'Déconnexion', () => { setOpen(false); onLogout(); }, 'danger']];
  return <div className="um" ref={box}><button className="um-trigger" onClick={() => setOpen(o => !o)} aria-haspopup="menu" aria-expanded={open}><UserAvatar id={me?.id} name={name} size={38} /><span className="um-who"><b data-no-i18n>{name}</b><small>{role}</small></span><ChevronDown size={15} className="um-chev" /></button>
    {open && <div className="um-pop" role="menu"><div className="um-head"><UserAvatar id={me?.id} name={name} size={44} /><div><b data-no-i18n>{name}</b><small data-no-i18n>{me?.email}</small></div></div>
      {items.map(([ic, l, fn, cls]) => <button key={l} role="menuitem" className={cls || ''} onClick={fn}>{ic}<span>{l}</span></button>)}</div>}
    {perso && <PersonalizeModal onClose={() => setPerso(false)} />}</div>;
}

/** Personnalisation de l'espace de l'utilisateur : indépendante des réglages généraux de la communauté. */
function PersonalizeModal({ onClose }: { onClose: () => void }) {
  const { settings, applySettings } = useMe(); const { lang, languages, setLang } = useI18n(); const timer = useRef(0); const [custom, setCustom] = useState<string>(''); const pend = useRef<Partial<UserSettings>>({});
  useEffect(() => { void getCustomTone().then(c => setCustom(c?.name || '')); }, []);
  const set = (patch: Partial<UserSettings>) => { applySettings({ ...settings, ...patch }); pend.current = { ...pend.current, ...patch }; window.clearTimeout(timer.current); timer.current = window.setTimeout(() => { void apiFetch('/api/me/settings', { method: 'PUT', body: { settings: pend.current } }).catch(() => undefined); pend.current = {}; }, 350); };
  const reset = () => set({ theme: 'system', accent: '#4f53b7', density: 'comfortable', radius: 'normal', font_scale: 100, sidebar: 'adaptive', high_contrast: false, reduce_motion: false });
  const Seg = ({ v, onChange, opts }: { v: string; onChange: (x: string) => void; opts: [string, string][] }) => <div className="pz-seg">{opts.map(([k, l]) => <button key={k} className={v === k ? 'on' : ''} onClick={() => onChange(k)}>{l}</button>)}</div>;
  const ACC: string[] = ['#4f53b7', '#0d9488', '#2563eb', '#7c3aed', '#db2777', '#dc2626', '#ea580c', '#d97706', '#16a34a', '#0891b2', '#475569'];
  async function pickTone(f: File | undefined) { if (!f) return; if (!f.type.startsWith('audio/')) { await alertDialog('Choisissez un fichier audio (mp3, wav, ogg, m4a…).', { tone: 'error' }); return; } if (f.size > 7 * 1024 * 1024) { await alertDialog('Le fichier dépasse 7 Mo.', { tone: 'error' }); return; } await setCustomTone(f); setCustom(f.name); set({ sound: 'custom' }); playTone('custom', settings.volume); }
  return <Modal title="Personnaliser" onClose={onClose} wide><div className="pz">
    <div className="pz-preview"><button className="x-btn primary">Aperçu</button><button className="x-btn">Secondaire</button><span className="x-badge ok">OK</span><span className="x-badge warn">Alerte</span></div>
    <div className="pz-row"><label>Mode</label><Seg v={settings.theme} onChange={v => set({ theme: v as UserSettings['theme'] })} opts={[['system', 'Auto'], ['light', 'Clair'], ['dark', 'Sombre']]} /></div>
    <div className="pz-row"><label>Couleur d’accent</label><div className="pz-sw">{ACC.map(c => <button key={c} aria-label={c} className={settings.accent === c ? 'on' : ''} style={{ background: c }} onClick={() => set({ accent: c })} />)}<label className="pz-custom" title="Couleur personnalisée"><input type="color" value={/^#[0-9a-f]{6}$/i.test(settings.accent) ? settings.accent : '#4f53b7'} onChange={e => set({ accent: e.target.value })} /></label></div></div>
    <div className="pz-row"><label>Densité</label><Seg v={settings.density} onChange={v => set({ density: v as UserSettings['density'] })} opts={[['compact', 'Compacte'], ['comfortable', 'Confortable'], ['airy', 'Aérée']]} /></div>
    <div className="pz-row"><label>Arrondis</label><Seg v={settings.radius} onChange={v => set({ radius: v as UserSettings['radius'] })} opts={[['sharp', 'Droits'], ['normal', 'Normaux'], ['round', 'Très ronds']]} /></div>
    <div className="pz-row"><label>Taille du texte</label><div className="pz-range"><input type="range" min={80} max={130} step={5} value={settings.font_scale} onChange={e => set({ font_scale: Number(e.target.value) })} aria-label="Taille du texte" /><span>{settings.font_scale} %</span></div></div>
    <div className="pz-row"><label>Menu latéral</label><Seg v={settings.sidebar} onChange={v => set({ sidebar: v as UserSettings['sidebar'] })} opts={[['adaptive', 'Adaptatif'], ['icons', 'Icônes seules']]} /></div>
    <div className="pz-row"><label>Contraste</label><Seg v={settings.high_contrast ? 'high' : 'normal'} onChange={v => set({ high_contrast: v === 'high' })} opts={[['normal', 'Normal'], ['high', 'Élevé']]} /></div>
    <div className="pz-row"><label>Animations</label><Seg v={settings.reduce_motion ? 'reduced' : 'full'} onChange={v => set({ reduce_motion: v === 'reduced' })} opts={[['full', 'Activées'], ['reduced', 'Réduites']]} /></div>
    <div className="pz-row"><label>Sonnerie des notifications</label><div className="pz-tone"><div className="pz-tone-top"><select value={settings.sound} onChange={e => { set({ sound: e.target.value }); playTone(e.target.value, settings.volume); }}>{TONES.map(([k, l]) => <option key={k} value={k}>{l}</option>)}{custom && <option value="custom">Ma sonnerie : {custom}</option>}</select>
      <input type="range" min={0} max={100} value={settings.volume} onChange={e => set({ volume: Number(e.target.value) })} aria-label="Volume" /><button className="x-btn sm" onClick={() => playTone(settings.sound, settings.volume)}><Volume2 size={14} /> Écouter</button></div>
      <div className="pz-tone-top"><label className="x-btn sm" style={{ cursor: 'pointer' }}><Upload size={14} /> Choisir un son sur mon appareil (7 Mo max.)<input type="file" accept="audio/*" hidden onChange={e => { void pickTone(e.target.files?.[0]); e.target.value = ''; }} /></label>
        {custom && <button className="x-btn sm danger" onClick={async () => { await clearCustomTone(); setCustom(''); if (settings.sound === 'custom') set({ sound: 'chime' }); }}><Trash2 size={14} /> Retirer</button>}{custom && <small>Sonnerie : {custom}</small>}</div></div></div>
    {languages.length > 1 && <div className="pz-row"><label>Langue</label><select className="x-input" style={{ width: 'auto' }} data-no-i18n value={lang} onChange={e => { void setLang(e.target.value); set({ language: e.target.value }); }}>{languages.map(l => <option key={l.code} value={l.code}>{l.native_name || l.name}</option>)}</select></div>}
    <div className="pz-foot"><button className="x-btn" onClick={reset}><RefreshCw size={15} /> Réinitialiser</button><button className="x-btn primary" onClick={onClose}>Terminé</button></div></div></Modal>;
}
