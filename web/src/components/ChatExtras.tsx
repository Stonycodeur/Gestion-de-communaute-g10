import { useEffect, useRef, useState } from 'react';
import { BarChart3, Calendar, Camera, CircleCheck, Coffee, FileText, Flame, Frown, Hand, Headphones, Heart, HeartHandshake, Image as ImageIcon, Laugh, Lightbulb, MapPin, PartyPopper, Plus, Smile, Star, StickyNote, ThumbsUp, UserRound, Zap, X, ExternalLink } from 'lucide-react';
import { apiFetch } from '../lib/api';
import { alertDialog, confirmDialog } from '../lib/dialog';
import { Alerts, Modal, fmtDate, useNotice } from './ui';
import UserAvatar from './Avatar';

/* ---------------- Stickers vectoriels intégrés ---------------- */
export const STICKERS: [string, string, string, any][] = [['bravo', 'Bravo', '#16a34a', ThumbsUp], ['merci', 'Merci', '#db2777', Heart], ['bonjour', 'Bonjour', '#f59e0b', Hand], ['felicitations', 'Félicitations', '#7c3aed', PartyPopper], ['ok', 'D’accord', '#0d9488', CircleCheck], ['idee', 'Bonne idée', '#eab308', Lightbulb], ['rire', 'Haha', '#ea580c', Laugh], ['triste', 'Triste', '#64748b', Frown], ['cafe', 'Café ?', '#92400e', Coffee], ['feu', 'Génial', '#dc2626', Flame], ['etoile', 'Top', '#2563eb', Star], ['soutien', 'Courage', '#0891b2', HeartHandshake]];
export function StickerArt({ k, size = 96 }: { k?: string; size?: number }) {
  const s = STICKERS.find(x => x[0] === k) || STICKERS[0]; const Ic = s[3];
  return <span className="sticker" style={{ width: size, background: `linear-gradient(145deg, ${s[2]}, color-mix(in srgb, ${s[2]} 65%, #000))` }} aria-label={s[1]}><Ic size={size * 0.46} strokeWidth={2.2} /><b>{s[1]}</b></span>;
}

/* ---------------- Emojis ---------------- */
const EMO: [string, string, string][] = [
  ['Visages', '😀', '😀 😃 😄 😁 😆 😅 😂 🤣 🥲 ☺️ 😊 😇 🙂 🙃 😉 😌 😍 🥰 😘 😗 😙 😚 😋 😛 😝 😜 🤪 🤨 🧐 🤓 😎 🥸 🤩 🥳 😏 😒 😞 😔 😟 😕 🙁 ☹️ 😣 😖 😫 😩 🥺 😢 😭 😤 😠 😡 🤬 🤯 😳 🥵 🥶 😱 😨 😰 😥 😓 🤗 🤔 🫣 🤭 🫢 🤫 🫠 🤥 😶 😐 😑 😬 🙄 😯 😦 😧 😮 😲 🥱 😴 🤤 😪 😵 🤐 🥴 🤢 🤮 🤧 😷 🤒 🤕'],
  ['Gestes', '👍', '👍 👎 👌 🤌 🤏 ✌️ 🤞 🫰 🤟 🤘 🤙 👈 👉 👆 👇 ☝️ ✋ 🤚 🖐️ 🖖 👋 🤝 🙏 ✍️ 💪 🦾 👏 🙌 🫶 👐 🤲 🤜 🤛 ✊ 👊 🫵 🫱 🫲'],
  ['Cœurs', '❤️', '❤️ 🧡 💛 💚 💙 💜 🖤 🤍 🤎 💔 ❤️‍🔥 💕 💞 💓 💗 💖 💘 💝 💟 ♥️ 😻 💌 💋'],
  ['Nature', '🌍', '🌍 🌎 🌏 🌱 🌿 🍀 🌸 🌼 🌻 🌹 🌲 🌳 🌴 🌵 🍁 🍂 ☀️ 🌤️ ⛅ 🌧️ ⛈️ ❄️ 🌈 🔥 💧 🌊 ⭐ 🌟 ✨ 🌙 🐶 🐱 🦁 🐘 🦒 🐢 🐦 🦋 🐝'],
  ['Nourriture', '🍕', '🍎 🍌 🍉 🍇 🍓 🍍 🥭 🥑 🥕 🌽 🍞 🧀 🍗 🍖 🍔 🍟 🍕 🌮 🍝 🍚 🍲 🍣 🍰 🍪 🍫 🍿 ☕ 🍵 🥤 🍺 🍷 🥂'],
  ['Activités', '⚽', '⚽ 🏀 🏈 ⚾ 🎾 🏐 🏓 🥊 🎯 🎮 🎲 🎵 🎶 🎤 🎧 🎸 🎹 🥁 🎬 🎨 📚 🏆 🥇 🥈 🥉 🎉 🎊 🎁 🎈'],
  ['Voyage', '🚗', '🚗 🚕 🚌 🚑 🚒 🚓 🛵 🚲 ✈️ 🚀 🚁 ⛵ 🚢 🚂 🏠 🏢 🏫 🏥 ⛪ 🕌 🗼 🗽 ⛺ 🏖️ 🏝️ 🗺️ 🧭'],
  ['Objets', '💡', '📱 💻 ⌨️ 🖥️ 🖨️ 📷 📞 📺 ⏰ 💡 🔋 🔌 💰 💳 📦 📌 📎 ✂️ 🔒 🔑 🔧 🔨 📝 📅 📊 📈 ✅ ❌ ⚠️ ❓ ❗ 💯'],
];
export function EmojiPanel({ onEmoji, onSticker, onGif }: { onEmoji: (e: string) => void; onSticker: (k: string) => void; onGif: (f: File) => void }) {
  const [tab, setTab] = useState<'emoji' | 'gif' | 'sticker'>('emoji'); const [cat, setCat] = useState(0); const [recent, setRecent] = useState<string[]>(() => { try { return JSON.parse(localStorage.getItem('g10_recent_emoji') || '[]'); } catch { return []; } });
  const pick = (e: string) => { const r = [e, ...recent.filter(x => x !== e)].slice(0, 16); setRecent(r); localStorage.setItem('g10_recent_emoji', JSON.stringify(r)); onEmoji(e); };
  return <div className="ep"><div className="ep-body">
    {tab === 'emoji' && <><div className="ep-cats">{EMO.map(([l, ic], i) => <button key={l} className={cat === i ? 'on' : ''} onClick={() => setCat(i)} title={l} aria-label={l}>{ic}</button>)}</div>
      {recent.length > 0 && cat === 0 && <><h5>Récents</h5><div className="ep-grid">{recent.map(e => <button key={e} onClick={() => pick(e)}>{e}</button>)}</div></>}
      <h5>{EMO[cat][0]}</h5><div className="ep-grid">{EMO[cat][2].split(' ').map((e, i) => <button key={i} onClick={() => pick(e)}>{e}</button>)}</div></>}
    {tab === 'gif' && <div className="ep-gif"><p>Envoyez un GIF animé enregistré sur votre appareil.</p><label className="x-btn primary" style={{ cursor: 'pointer' }}><ImageIcon size={15} /> Choisir un GIF<input type="file" hidden accept="image/gif" onChange={e => { const f = e.target.files?.[0]; if (f) onGif(f); e.target.value = ''; }} /></label><small>La recherche de GIF en ligne nécessite un fournisseur externe (GIPHY ou Tenor) et une clé API : elle n’est pas activée.</small></div>}
    {tab === 'sticker' && <div className="ep-stick">{STICKERS.map(s => <button key={s[0]} onClick={() => onSticker(s[0])} aria-label={s[1]}><StickerArt k={s[0]} size={84} /></button>)}</div>}</div>
    <div className="ep-tabs"><button className={tab === 'emoji' ? 'on' : ''} onClick={() => setTab('emoji')} aria-label="Emojis"><Smile size={18} /></button><button className={tab === 'gif' ? 'on' : ''} onClick={() => setTab('gif')}>GIF</button><button className={tab === 'sticker' ? 'on' : ''} onClick={() => setTab('sticker')} aria-label="Stickers"><StickyNote size={18} /></button></div></div>;
}

/* ---------------- Menu « + » ---------------- */
export type AttachKind = 'document' | 'media' | 'camera' | 'audio' | 'contact' | 'poll' | 'event' | 'location' | 'quick';
export function AttachMenu({ onPick }: { onPick: (k: AttachKind) => void }) {
  const [open, setOpen] = useState(false); const box = useRef<HTMLDivElement>(null);
  useEffect(() => { const h = (e: MouseEvent) => { if (box.current && !box.current.contains(e.target as Node)) setOpen(false); }; document.addEventListener('mousedown', h); return () => document.removeEventListener('mousedown', h); }, []);
  const items: [AttachKind, string, any, string][] = [['document', 'Document', FileText, '#7c3aed'], ['media', 'Photos et vidéos', ImageIcon, '#2563eb'], ['camera', 'Caméra', Camera, '#db2777'], ['audio', 'Audio', Headphones, '#ea580c'], ['contact', 'Contact', UserRound, '#0891b2'], ['poll', 'Sondage', BarChart3, '#f59e0b'], ['event', 'Événement', Calendar, '#e11d48'], ['location', 'Localisation', MapPin, '#16a34a'], ['quick', 'Réponses rapides', Zap, '#eab308']];
  return <div className="am" ref={box}><button type="button" className="x-icon" onClick={() => setOpen(o => !o)} aria-label="Joindre" aria-expanded={open}><Plus size={22} style={{ transform: open ? 'rotate(45deg)' : 'none', transition: 'transform .15s' }} /></button>
    {open && <div className="am-pop" role="menu">{items.map(([k, l, Ic, c]) => <button key={k} role="menuitem" onClick={() => { setOpen(false); onPick(k); }}><Ic size={19} color={c} /><span>{l}</span></button>)}</div>}</div>;
}

/* ---------------- Fenêtres : caméra, contact, sondage, événement, réponses rapides ---------------- */
export function CameraModal({ onClose, onShot }: { onClose: () => void; onShot: (f: File) => void }) {
  const v = useRef<HTMLVideoElement>(null); const stream = useRef<MediaStream | null>(null); const [err, setErr] = useState('');
  useEffect(() => { navigator.mediaDevices?.getUserMedia({ video: { facingMode: 'user' } }).then(s => { stream.current = s; if (v.current) v.current.srcObject = s; }).catch(() => setErr('Autorisez l’accès à la caméra dans votre navigateur (connexion https requise hors localhost).')); return () => stream.current?.getTracks().forEach(t => t.stop()); }, []);
  function shot() { const el = v.current; if (!el) return; const c = document.createElement('canvas'); c.width = el.videoWidth; c.height = el.videoHeight; c.getContext('2d')!.drawImage(el, 0, 0); c.toBlob(b => { if (b) { onShot(new File([b], `photo-${Date.now()}.jpg`, { type: 'image/jpeg' })); onClose(); } }, 'image/jpeg', 0.9); }
  return <Modal title="Prendre une photo" onClose={onClose}>{err ? <p className="x-alert err">{err}</p> : <><video ref={v} autoPlay playsInline muted style={{ width: '100%', borderRadius: 12, background: '#000', transform: 'scaleX(-1)' }} /><button className="x-btn primary" style={{ marginTop: 12, width: '100%' }} onClick={shot}><Camera size={16} /> Prendre la photo</button></>}</Modal>;
}
export function ContactModal({ chatId, onClose, onSent }: { chatId: number; onClose: () => void; onSent: () => void }) {
  const n = useNotice(); const [q, setQ] = useState(''); const [people, setPeople] = useState<{ id: number; name: string }[]>([]);
  useEffect(() => { const t = window.setTimeout(() => apiFetch<{ people: any[] }>(`/api/chats/people?q=${encodeURIComponent(q)}`).then(d => setPeople(d.people)).catch(n.fail), 150); return () => window.clearTimeout(t); }, [q]);
  async function send(id: number) { try { await apiFetch(`/api/chats/${chatId}/rich`, { method: 'POST', body: { kind: 'contact', data: { user_id: id } } }); onSent(); onClose(); } catch (e) { n.fail(e); } }
  return <Modal title="Partager un contact" onClose={onClose}><Alerts error={n.error} /><div className="x-search" style={{ marginBottom: 10 }}><input value={q} onChange={e => setQ(e.target.value)} placeholder="Rechercher un membre…" aria-label="Rechercher" /></div><div className="ch-people">{people.map(p => <button key={p.id} onClick={() => void send(p.id)}><UserAvatar id={p.id} name={p.name} size={34} /><span><b data-no-i18n>{p.name}</b></span></button>)}</div></Modal>;
}
export function PollModal({ chatId, onClose, onSent }: { chatId: number; onClose: () => void; onSent: () => void }) {
  const n = useNotice(); const [question, setQuestion] = useState(''); const [opts, setOpts] = useState(['', '']);
  async function send(e: React.FormEvent) { e.preventDefault(); try { await apiFetch(`/api/chats/${chatId}/rich`, { method: 'POST', body: { kind: 'poll', data: { question, options: opts.filter(o => o.trim()) } } }); onSent(); onClose(); } catch (err) { n.fail(err); } }
  return <Modal title="Créer un sondage" onClose={onClose}><form className="x-form" onSubmit={send}><Alerts error={n.error} /><label className="x-field">Question<input required minLength={3} maxLength={200} value={question} onChange={e => setQuestion(e.target.value)} /></label>
    {opts.map((o, i) => <label key={i} className="x-field">Option {i + 1}<input maxLength={100} value={o} onChange={e => setOpts(opts.map((x, j) => (j === i ? e.target.value : x)))} /></label>)}
    {opts.length < 8 && <button type="button" className="x-btn" onClick={() => setOpts([...opts, ''])}><Plus size={14} /> Ajouter une option</button>}<button className="x-btn primary">Envoyer le sondage</button></form></Modal>;
}
export function EventModal({ chatId, onClose, onSent }: { chatId: number; onClose: () => void; onSent: () => void }) {
  const n = useNotice(); const [events, setEvents] = useState<{ id: number; title: string; starts_at: string }[]>([]);
  useEffect(() => { apiFetch<{ events: any[] }>('/api/events?scope=upcoming').then(d => setEvents(d.events)).catch(n.fail); }, []);
  async function send(id: number) { try { await apiFetch(`/api/chats/${chatId}/rich`, { method: 'POST', body: { kind: 'event', data: { event_id: id } } }); onSent(); onClose(); } catch (e) { n.fail(e); } }
  return <Modal title="Partager un événement" onClose={onClose}><Alerts error={n.error} />{events.length === 0 ? <p className="sub">Aucun événement à venir.</p> : <div className="ch-people">{events.map(e => <button key={e.id} onClick={() => void send(e.id)}><Calendar size={18} /><span><b>{e.title}</b><small>{fmtDate(e.starts_at)}</small></span></button>)}</div>}</Modal>;
}
export function QuickRepliesModal({ replies, onClose, onPick, onManage }: { replies: string[]; onClose: () => void; onPick: (t: string) => void; onManage: () => void }) {
  return <Modal title="Réponses rapides" onClose={onClose}>{replies.length === 0 ? <p className="sub">Vous n’avez pas encore de réponse rapide. Créez-en dans vos paramètres.</p> : <div className="ch-people">{replies.map((r, i) => <button key={i} onClick={() => { onPick(r); onClose(); }}><Zap size={16} color="#eab308" /><span data-no-i18n>{r}</span></button>)}</div>}<button className="x-btn" style={{ marginTop: 12 }} onClick={onManage}>Gérer mes réponses rapides</button></Modal>;
}
export async function shareLocation(chatId: number): Promise<boolean> {
  if (!navigator.geolocation) { await alertDialog('La localisation n’est pas disponible sur ce navigateur.', { tone: 'error' }); return false; }
  if (!(await confirmDialog('Partager votre position actuelle dans cette discussion ?', { confirmLabel: 'Partager', danger: false }))) return false;
  return new Promise(res => navigator.geolocation.getCurrentPosition(async p => { try { await apiFetch(`/api/chats/${chatId}/rich`, { method: 'POST', body: { kind: 'location', data: { lat: p.coords.latitude, lng: p.coords.longitude, label: 'Ma position' } } }); res(true); } catch (e) { await alertDialog(e instanceof Error ? e.message : 'Envoi impossible.', { tone: 'error' }); res(false); } }, async () => { await alertDialog('Autorisez l’accès à votre position dans le navigateur.', { tone: 'error' }); res(false); }, { enableHighAccuracy: true, timeout: 12000 }));
}

/* ---------------- Affichage des messages enrichis ---------------- */
export function RichMessage({ m, onVote, onOpenEvent, onWrite }: { m: { id: number; kind: string; data?: any }; onVote: (idx: number) => void; onOpenEvent: (id: number) => void; onWrite: (userId: number) => void }) {
  const d = m.data || {};
  if (m.kind === 'sticker') return <StickerArt k={d.key} />;
  if (m.kind === 'contact') return <div className="rm-card"><UserAvatar id={d.user_id} name={d.name || '?'} size={42} /><div><b data-no-i18n>{d.name}</b><small data-no-i18n>{[d.profession, d.city].filter(Boolean).join(' · ') || 'Membre de la communauté'}</small></div><button className="x-btn sm" onClick={() => onWrite(d.user_id)}>Écrire</button></div>;
  if (m.kind === 'event') return <button className="rm-card rm-click" onClick={() => onOpenEvent(d.event_id)}><span className="rm-ic" style={{ background: '#e11d48' }}><Calendar size={20} /></span><div><b>{d.title}</b><small>{fmtDate(d.starts_at)}{d.location ? ` · ${d.location}` : ''}</small></div><ExternalLink size={15} /></button>;
  if (m.kind === 'location') return <a className="rm-card rm-click" href={`https://www.openstreetmap.org/?mlat=${d.lat}&mlon=${d.lng}#map=16/${d.lat}/${d.lng}`} target="_blank" rel="noreferrer"><span className="rm-ic" style={{ background: '#16a34a' }}><MapPin size={20} /></span><div><b>{d.label || 'Localisation'}</b><small data-no-i18n>{Number(d.lat).toFixed(5)}, {Number(d.lng).toFixed(5)}</small></div><ExternalLink size={15} /></a>;
  if (m.kind === 'poll') { const total = (d.options || []).reduce((s: number, o: any) => s + o.votes, 0); return <div className="rm-poll"><b><BarChart3 size={15} /> <span data-no-i18n>{d.question}</span></b>{(d.options || []).map((o: any, i: number) => <button key={i} className={d.my_vote === i ? 'on' : ''} onClick={() => onVote(i)}><i style={{ width: total ? `${(o.votes * 100) / total}%` : 0 }} /><span data-no-i18n>{o.label}</span><em>{o.votes}</em></button>)}<small>{total} vote(s)</small></div>; }
  return null;
}
