import { confirmDialog } from '../../lib/dialog';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Archive, ArrowLeft, Ban, BellOff, Check, CheckCheck, Copy, CornerUpLeft, Flag, Info, Lock, MessageCirclePlus, Mic, Pause, Paperclip, Pencil, Pin, PinOff, Play, Search, Send, Square, Star, Trash2, Users, X } from 'lucide-react';
import { GroupGlyph, GROUP_ICONS, REACTIONS, ReactionGlyph } from '../../components/Icon';
import UserAvatar from '../../components/Avatar';
import { openFile } from '../../components/FileViewer';
import { fetchBlob, downloadBlob } from '../../lib/files';
import { alertDialog, promptDialog } from '../../lib/dialog';
import { parseServerDate } from '../../components/ui';
import { API, apiFetch, authHeaders, fileToBase64 } from '../../lib/api';
import { useMe } from '../../lib/me';
import { useNavigate } from 'react-router-dom';
import { AttachMenu, CameraModal, ContactModal, EmojiPanel, EventModal, PollModal, QuickRepliesModal, RichMessage, shareLocation, type AttachKind } from '../../components/ChatExtras';
import { Smile } from 'lucide-react';
import { Alerts, Empty, Modal, Toggle, useNotice } from '../../components/ui';

type ChatRow = { id: number; type: 'direct' | 'group'; name: string; icon: string | null; color: string; unread: number; muted: boolean; archived: number; pinned: number; member_count: number; my_role: string; is_frozen: number; last: { text: string; at: string; sender_name: string; sender_id: number; system: boolean } | null; updated_at: string; direct_user_id: number | null };
type Reaction = { emoji: string; count: number; mine: boolean };
type Msg = { id: number;  sender_id: number; sender_name: string; kind: 'text' | 'system' | 'image' | 'file' | 'audio' | 'video' | 'contact' | 'poll' | 'event' | 'location' | 'sticker'; data?: any; deleted: boolean; body: string | null; created_at: string; edited_at: string | null; reply: { id: number; sender_name: string; text: string } | null; attachment: { name: string; mime: string; url: string; duration?: number | null } | null; reactions: Reaction[]; starred: boolean; seen: boolean };
type Member = { id: number; name: string; role: 'admin' | 'member'; profession: string | null };
type Info = { chat: { id: number; type: 'direct' | 'group'; title: string | null; description: string | null; icon: string | null; color: string; only_admins_send: boolean; only_admins_edit: boolean; members_can_add: boolean; disappear_after: number | null; is_frozen: boolean; created_by: number; created_by_name: string; created_at: string; pinned_message_id: number | null; invite_code: string | null }; members: Member[]; me: { role: string | null; is_member: boolean; is_admin: boolean; is_group_admin: boolean; is_moderator: boolean; muted_until: string | null; archived: boolean; pinned: boolean } };
type Person = { id: number; name: string; profession: string | null; city: string | null };
const EMOJIS = Object.keys(REACTIONS);
const ICONS = Object.keys(GROUP_ICONS);
const COLORS = ['#6366f1', '#0d9488', '#f59e0b', '#ef4444', '#ec4899', '#0ea5e9', '#84cc16', '#8b5cf6'];
const hhmm = (v: string) => parseServerDate(v).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
const dayLabel = (v: string) => { const d = parseServerDate(v); const t = new Date(); const y = new Date(Date.now() - 864e5); const same = (a: Date, b: Date) => a.toDateString() === b.toDateString(); return same(d, t) ? 'Aujourd’hui' : same(d, y) ? 'Hier' : d.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' }); };
const short = (v: string) => { const d = parseServerDate(v); return d.toDateString() === new Date().toDateString() ? hhmm(v) : d.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' }); };
const initials = (s: string) => s.trim().slice(0, 1).toUpperCase();
const nameColor = (id: number) => COLORS[id % COLORS.length];

function Avatar({ name, icon, color, size = 44, userId }: { name: string; icon?: string | null; color?: string; size?: number; userId?: number | null }) {
  if (userId) return <UserAvatar id={userId} name={name} size={size} />;
  const has = !!icon && !!GROUP_ICONS[icon];
  return <span className="ch-av" style={{ width: size, height: size, background: color || '#6366f1', fontSize: size * .42 }}>{has ? <GroupGlyph name={icon} size={Math.round(size * .5)} /> : initials(name)}</span>;
}
function AuthImg({ url, alt, onClick }: { url: string; alt: string; onClick?: () => void }) {
  const [src, setSrc] = useState('');
  useEffect(() => { let alive = true; let obj = ''; fetch(`${API}${url}`, { headers: authHeaders() }).then(r => r.blob()).then(b => { if (alive) { obj = URL.createObjectURL(b); setSrc(obj); } }).catch(() => undefined); return () => { alive = false; if (obj) URL.revokeObjectURL(obj); }; }, [url]);
  return src ? <img src={src} alt={alt} onClick={onClick} className="ch-img" /> : <span className="ch-img ph" />;
}

export default function Chat() {
  const { me } = useMe(); const uid = me?.id || 0; const n = useNotice(); const [params, setParams] = useSearchParams();
  const [chats, setChats] = useState<ChatRow[]>([]); const [loaded, setLoaded] = useState(false); const [filter, setFilter] = useState<'all' | 'unread' | 'groups' | 'archived'>('all'); const [q, setQ] = useState('');
  const activeId = Number(params.get('chat')) || 0; const joinCode = params.get('join'); const [creating, setCreating] = useState(false);
  const loadChats = useCallback(async () => { try { setChats((await apiFetch<{ chats: ChatRow[] }>('/api/chats')).chats); } catch (e) { n.fail(e); } finally { setLoaded(true); } }, []);
  useEffect(() => { void loadChats(); const t = window.setInterval(() => { if (!document.hidden) void loadChats(); }, 8000); return () => window.clearInterval(t); }, [loadChats]);
  const open = (id: number) => setParams(id ? { chat: String(id) } : {});
  const shown = useMemo(() => chats.filter(c => (filter === 'archived' ? c.archived : !c.archived) && (filter !== 'unread' || c.unread > 0) && (filter !== 'groups' || c.type === 'group') && c.name.toLowerCase().includes(q.toLowerCase())), [chats, filter, q]);
  const unreadTotal = chats.filter(c => !c.archived).reduce((s, c) => s + (c.muted ? 0 : c.unread), 0);
  const active = chats.find(c => c.id === activeId);

  return <div className={`ch-root ${activeId ? 'has-active' : ''}`}>
    <aside className="ch-list">
      <header><h2>Discussions{unreadTotal > 0 && <em>{unreadTotal}</em>}</h2><button className="x-btn primary sm" onClick={() => setCreating(true)}><MessageCirclePlus size={15} /> Nouveau</button></header>
      <div className="x-search"><Search size={15} /><input value={q} onChange={e => setQ(e.target.value)} placeholder="Rechercher une discussion…" aria-label="Rechercher" /></div>
      <div className="ch-filters">{([['all', 'Toutes'], ['unread', 'Non lues'], ['groups', 'Groupes'], ['archived', 'Archivées']] as const).map(([k, l]) => <button key={k} className={filter === k ? 'on' : ''} onClick={() => setFilter(k)}>{l}</button>)}</div>
      <Alerts error={n.error} />
      <div className="ch-items">{!loaded ? <Empty>Chargement…</Empty> : shown.length === 0 ? <Empty icon={<Users size={28} />}>{chats.length === 0 ? 'Aucune discussion. Créez un groupe ou écrivez à un membre.' : 'Aucune discussion ne correspond.'}</Empty> :
        shown.map(c => <button key={c.id} className={`ch-item ${c.id === activeId ? 'on' : ''}`} onClick={() => open(c.id)}>
          <Avatar name={c.name} icon={c.icon} color={c.type === 'group' ? c.color : '#64748b'} userId={c.type === 'direct' ? c.direct_user_id : null} />
          <span className="ch-item-main"><span className="ch-item-top"><b>{c.pinned ? <Pin size={11} /> : null}{c.name}</b><small>{c.last ? short(c.last.at) : ''}</small></span>
            <span className="ch-item-bot"><span>{c.last ? `${c.type === 'group' && !c.last.system && c.last.sender_id !== uid ? c.last.sender_name.split(' ')[0] + ' : ' : c.last?.sender_id === uid && !c.last.system ? 'Vous : ' : ''}${c.last.text}` : 'Nouvelle discussion'}</span>
              {c.muted && <BellOff size={12} />}{c.unread > 0 && <em className={c.muted ? 'muted' : ''}>{c.unread > 99 ? '99+' : c.unread}</em>}</span></span></button>)}</div>
    </aside>
    <section className="ch-pane">
      {activeId && active ? <Conversation key={activeId} chat={active} uid={uid} onBack={() => open(0)} onChanged={loadChats} onOpen={open} chats={chats} />
        : activeId && loaded ? <Empty icon={<Lock size={30} />}>Discussion introuvable ou accès retiré.</Empty> :
        <div className="ch-welcome"><MessageCirclePlus size={44} /><h3>Vos discussions G10</h3><p>Sélectionnez une discussion, ou créez un groupe : vous en serez l’administrateur et pourrez nommer d’autres administrateurs.</p><button className="x-btn primary" onClick={() => setCreating(true)}>Nouvelle discussion</button></div>}
    </section>
    {creating && <NewChat onClose={() => setCreating(false)} onCreated={id => { setCreating(false); void loadChats(); open(id); }} />}
    {joinCode && <JoinInvite code={joinCode} onClose={() => { const p = new URLSearchParams(params); p.delete('join'); setParams(p); }} onJoined={id => { void loadChats(); setParams({ chat: String(id) }); }} />}
  </div>;
}

function JoinInvite({ code, onClose, onJoined }: { code: string; onClose: () => void; onJoined: (id: number) => void }) {
  const n = useNotice(); const [g, setG] = useState<{ title: string; description: string | null; member_count: number; icon: string | null; color: string } | null>(null);
  useEffect(() => { apiFetch<{ group: any }>(`/api/chats/invite/${encodeURIComponent(code)}`).then(d => setG(d.group)).catch(n.fail); }, [code]);
  async function join() { try { const r = await apiFetch<{ id: number }>('/api/chats/join', { method: 'POST', body: { code } }); onJoined(r.id); } catch (e) { n.fail(e); } }
  return <Modal title="Invitation à rejoindre un groupe" onClose={onClose}><Alerts error={n.error} />{g && <div style={{ textAlign: 'center', display: 'grid', gap: 10, justifyItems: 'center' }}><Avatar name={g.title} icon={g.icon} color={g.color} size={72} /><h3 style={{ margin: 0 }}>{g.title}</h3><small>{g.member_count} participant(s)</small>{g.description && <p>{g.description}</p>}<button className="x-btn primary" onClick={() => void join()}>Rejoindre le groupe</button></div>}</Modal>;
}

function NewChat({ onClose, onCreated }: { onClose: () => void; onCreated: (id: number) => void }) {
  const { can } = useMe(); const n = useNotice(); const canGroup = can('groups.create'); const [mode, setMode] = useState<'direct' | 'group'>('direct'); const [q, setQ] = useState(''); const [people, setPeople] = useState<Person[]>([]); const [sel, setSel] = useState<Person[]>([]); const [busy, setBusy] = useState(false);
  const [g, setG] = useState({ title: '', description: '', icon: 'globe', color: COLORS[0], only_admins_send: false, only_admins_edit: true, members_can_add: false });
  useEffect(() => { const t = window.setTimeout(() => apiFetch<{ people: Person[] }>(`/api/chats/people?q=${encodeURIComponent(q)}`).then(d => setPeople(d.people)).catch(n.fail), 150); return () => window.clearTimeout(t); }, [q]);
  async function direct(p: Person) { try { const r = await apiFetch<{ id: number }>('/api/chats/direct', { method: 'POST', body: { user_id: p.id } }); onCreated(r.id); } catch (e) { n.fail(e); } }
  async function createGroup(e: React.FormEvent) { e.preventDefault(); setBusy(true); try { const r = await apiFetch<{ id: number }>('/api/chats/group', { method: 'POST', body: { ...g, member_ids: sel.map(s => s.id) } }); onCreated(r.id); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  const toggle = (p: Person) => setSel(s => s.some(x => x.id === p.id) ? s.filter(x => x.id !== p.id) : [...s, p]);
  return <Modal title="Nouvelle discussion" onClose={onClose}><Alerts error={n.error} />
    <div className="x-seg" style={{ marginBottom: 12 }}><button className={mode === 'direct' ? 'on' : ''} onClick={() => setMode('direct')}>Message privé</button>{canGroup && <button className={mode === 'group' ? 'on' : ''} onClick={() => setMode('group')}>Nouveau groupe</button>}</div>
    {mode === 'group' && <form className="x-form" onSubmit={createGroup} style={{ marginBottom: 12 }}>
      <div style={{ display: 'flex', gap: 12, alignItems: 'center' }}><Avatar name={g.title || 'G'} icon={g.icon} color={g.color} size={56} /><label className="x-field" style={{ flex: 1 }}>Nom du groupe<input required minLength={2} maxLength={100} value={g.title} onChange={e => setG({ ...g, title: e.target.value })} /></label></div>
      <label className="x-field">Description<textarea rows={2} maxLength={500} value={g.description} onChange={e => setG({ ...g, description: e.target.value })} /></label>
      <div className="x-field">Icône<div className="x-swatches">{ICONS.map(i => <button type="button" key={i} aria-label={i} className={g.icon === i ? 'on' : ''} style={{ background: 'var(--soft)', color: 'var(--ink)', display: 'grid', placeItems: 'center' }} onClick={() => setG({ ...g, icon: i })}><GroupGlyph name={i} size={16} /></button>)}</div></div>
      <div className="x-field">Couleur<div className="x-swatches">{COLORS.map(c => <button type="button" key={c} aria-label={c} className={g.color === c ? 'on' : ''} style={{ background: c }} onClick={() => setG({ ...g, color: c })} />)}</div></div>
      <label className="x-field row"><span>Seuls les admins peuvent envoyer des messages</span><Toggle checked={g.only_admins_send} onChange={v => setG({ ...g, only_admins_send: v })} /></label>
      <label className="x-field row"><span>Les membres peuvent ajouter des participants</span><Toggle checked={g.members_can_add} onChange={v => setG({ ...g, members_can_add: v })} /></label>
      <small className="x-chip">Vous serez administrateur du groupe. Participants sélectionnés : {sel.length}</small>
      <button className="x-btn primary" disabled={busy}>{busy ? 'Création…' : `Créer le groupe${sel.length ? ` (${sel.length + 1} participants)` : ''}`}</button></form>}
    <div className="x-search" style={{ marginBottom: 8 }}><Search size={15} /><input value={q} onChange={e => setQ(e.target.value)} placeholder="Rechercher un membre…" aria-label="Rechercher un membre" /></div>
    <div className="ch-people">{people.map(p => { const on = sel.some(s => s.id === p.id); return <button key={p.id} className={on ? 'on' : ''} onClick={() => mode === 'direct' ? void direct(p) : toggle(p)}><Avatar name={p.name} color={nameColor(p.id)} size={36} userId={p.id} /><span><b>{p.name}</b><small>{[p.profession, p.city].filter(Boolean).join(' · ') || 'Membre'}</small></span>{mode === 'group' && on && <Check size={16} />}</button>; })}{people.length === 0 && <Empty>Aucun membre trouvé.</Empty>}</div></Modal>;
}

function Conversation({ chat, uid, onBack, onChanged, onOpen, chats }: { chat: ChatRow; uid: number; onBack: () => void; onChanged: () => void; onOpen: (id: number) => void; chats: ChatRow[] }) {
  const n = useNotice(); const [msgs, setMsgs] = useState<Msg[]>([]); const [meta, setMeta] = useState({ can_send: true, blocked_by_me: false, blocked_me: false, muted: false, frozen: false, only_admins_send: false, pinned: null as null | { id: number; text: string; sender_name: string }, has_more: false });
  const [text, setText] = useState(''); const [replyTo, setReplyTo] = useState<Msg | null>(null); const [editing, setEditing] = useState<Msg | null>(null); const [file, setFile] = useState<File | null>(null); const [emojiOpen, setEmojiOpen] = useState(false); const [modal, setModal] = useState<AttachKind | null>(null); const docRef = useRef<HTMLInputElement>(null); const mediaRef = useRef<HTMLInputElement>(null); const audioRef = useRef<HTMLInputElement>(null); const navTo = useNavigate(); const { settings: mySettings } = useMe(); const [sending, setSending] = useState(false);
  const [menu, setMenu] = useState<Msg | null>(null); const [info, setInfo] = useState<Info | null>(null); const [showInfo, setShowInfo] = useState(false); const [search, setSearch] = useState<string | null>(null); const [fwd, setFwd] = useState<Msg | null>(null);
  const [starredOnly, setStarredOnly] = useState(false); const scroller = useRef<HTMLDivElement>(null); const stick = useRef(true); const ta = useRef<HTMLTextAreaElement>(null);

  const loadInfo = useCallback(async () => { try { setInfo(await apiFetch<Info>(`/api/chats/${chat.id}`)); } catch { /* ignoré */ } }, [chat.id]);
  const loadMsgs = useCallback(async (silent = true) => {
    try { const qs = new URLSearchParams({ limit: '80', ...(search ? { q: search } : {}), ...(starredOnly ? { starred: '1' } : {}) });
      const d = await apiFetch<any>(`/api/chats/${chat.id}/messages?${qs}`); setMsgs(d.messages); setMeta({ can_send: d.can_send, blocked_by_me: d.blocked_by_me, blocked_me: d.blocked_me, muted: d.muted, frozen: d.frozen, only_admins_send: d.only_admins_send, pinned: d.pinned, has_more: d.has_more });
    } catch (e) { if (!silent) n.fail(e); }
  }, [chat.id, search, starredOnly]);
  useEffect(() => { void loadInfo(); void loadMsgs(false); const t = window.setInterval(() => { if (!document.hidden) void loadMsgs(); }, 3000); return () => window.clearInterval(t); }, [loadInfo, loadMsgs]);
  useEffect(() => { if (document.hidden) return; void apiFetch(`/api/chats/${chat.id}/read`, { method: 'POST' }).then(onChanged).catch(() => undefined); }, [msgs.length, chat.id]);
  useEffect(() => { const el = scroller.current; if (el && stick.current) el.scrollTop = el.scrollHeight; }, [msgs]);
  async function older() { const first = msgs[0]; if (!first) return; try { const d = await apiFetch<any>(`/api/chats/${chat.id}/messages?limit=80&before=${first.id}`); setMsgs(m => [...d.messages, ...m]); setMeta(x => ({ ...x, has_more: d.has_more })); } catch (e) { n.fail(e); } }

  async function send() {
    if (sending || (!text.trim() && !file)) return; setSending(true); n.clear();
    try {
      if (editing) { await apiFetch(`/api/chats/${chat.id}/messages/${editing.id}`, { method: 'PATCH', body: { body: text } }); setEditing(null); }
      else { if (file && file.size > (file.type.startsWith('video/') ? 25 : 5) * 1024 * 1024) throw new Error(file.type.startsWith('video/') ? 'La vidéo dépasse 25 Mo.' : 'La pièce jointe dépasse 5 Mo.'); await apiFetch(`/api/chats/${chat.id}/messages`, { method: 'POST', body: { body: text, reply_to_id: replyTo?.id, attachment: file ? { name: file.name, mime: file.type, data: await fileToBase64(file) } : undefined } }); }
      setText(''); setReplyTo(null); setFile(null); stick.current = true; await loadMsgs(); onChanged(); if (ta.current) ta.current.style.height = 'auto';
    } catch (e) { n.fail(e); } finally { setSending(false); }
  }
  const act = async (fn: () => Promise<unknown>, after?: () => void) => { try { await fn(); await loadMsgs(); after?.(); } catch (e) { n.fail(e); } finally { setMenu(null); } };
  const canEdit = (m: Msg) => m.sender_id === uid && !m.deleted && m.kind !== 'system' && Date.now() - new Date(m.created_at.replace(' ', 'T')).getTime() < 15 * 60 * 1000 && !m.attachment;
  const canDelete = (m: Msg) => !m.deleted && m.kind !== 'system' && (m.sender_id === uid && Date.now() - new Date(m.created_at.replace(' ', 'T')).getTime() < 48 * 3600 * 1000 || !!info?.me.is_admin);
  const title = info?.chat.type === 'group' ? info.chat.title || chat.name : chat.name; const isGroup = chat.type === 'group'; const myName = (id: number) => id === uid;
  const members = info?.members.length ?? chat.member_count;
  let lastDay = '';

  return <div className="ch-conv">
    <header className="ch-head"><button className="x-icon ch-back" onClick={onBack} aria-label="Retour"><ArrowLeft size={20} /></button>
      <button className="ch-head-main" onClick={() => setShowInfo(true)}><Avatar name={title} icon={isGroup ? info?.chat.icon ?? chat.icon : null} color={isGroup ? info?.chat.color ?? chat.color : '#64748b'} size={40} userId={!isGroup ? chat.direct_user_id : null} /><span><b>{title}</b><small>{isGroup ? `${members} participant(s)${chat.is_frozen || meta.frozen ? ' · verrouillé' : ''}` : 'Discussion privée'}</small></span></button>
      <button className="x-icon" onClick={() => setSearch(s => s === null ? '' : null)} aria-label="Rechercher dans la discussion"><Search size={19} /></button><button className="x-icon" onClick={() => setShowInfo(true)} aria-label="Informations"><Info size={19} /></button></header>
    {search !== null && <div className="ch-searchbar"><Search size={15} /><input autoFocus value={search} onChange={e => setSearch(e.target.value)} placeholder="Rechercher dans cette discussion…" /><button className={`x-btn sm ${starredOnly ? 'primary' : ''}`} onClick={() => setStarredOnly(v => !v)}><Star size={13} /> Favoris</button><button className="x-icon" onClick={() => { setSearch(null); setStarredOnly(false); }}><X size={16} /></button></div>}
    {meta.pinned && <button className="ch-pinned" onClick={() => document.getElementById(`m${meta.pinned!.id}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' })}><Pin size={13} /><span><b>{meta.pinned.sender_name}</b> {meta.pinned.text}</span></button>}
    <div className="ch-msgs" ref={scroller} onScroll={e => { const el = e.currentTarget; stick.current = el.scrollHeight - el.scrollTop - el.clientHeight < 90; }}>
      {meta.has_more && <button className="x-btn sm" style={{ alignSelf: 'center' }} onClick={() => void older()}>Messages précédents</button>}
      {msgs.length === 0 && <Empty>{search || starredOnly ? 'Aucun message trouvé.' : 'Aucun message. Écrivez le premier !'}</Empty>}
      {msgs.map(m => { const day = dayLabel(m.created_at); const sep = day !== lastDay; lastDay = day; const mine = myName(m.sender_id);
        return <div key={m.id} id={`m${m.id}`} className="ch-row">{sep && <div className="ch-day"><span>{day}</span></div>}
          {m.kind === 'system' ? <div className="ch-sys"><span>{m.body}</span></div> :
            <div className={`ch-msg ${mine ? 'mine' : ''}`}><div className="ch-bubble" onContextMenu={e => { e.preventDefault(); setMenu(m); }}>
              {isGroup && !mine && <b className="ch-from" style={{ color: nameColor(m.sender_id) }}>{m.sender_name}</b>}
              {m.reply && <button className="ch-quote" onClick={() => document.getElementById(`m${m.reply!.id}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' })}><b>{m.reply.sender_name}</b><span>{m.reply.text}</span></button>}
              {m.deleted ? <i className="ch-deleted"><Ban size={13} style={{ verticalAlign: -2 }} /> Ce message a été supprimé</i> : <>
                {m.attachment && (m.kind === 'image' ? <AuthImg url={m.attachment.url} alt={m.attachment.name} onClick={() => openFile({ url: m.attachment!.url, title: m.attachment!.name, name: m.attachment!.name })} /> : m.kind === 'audio' ? <AudioPlayer url={m.attachment.url} seconds={m.attachment.duration} /> : m.kind === 'video' ? <AuthVideo url={m.attachment.url} /> :
                  <button className="ch-file" onClick={() => openFile({ url: m.attachment!.url, title: m.attachment!.name, name: m.attachment!.name })}><Paperclip size={15} /> {m.attachment.name}</button>)}
                {m.body && ['text', 'image', 'file', 'audio', 'video'].includes(m.kind) && <p>{m.body}</p>}{['sticker', 'contact', 'event', 'location', 'poll'].includes(m.kind) && <RichMessage m={m} onVote={i => void act(() => apiFetch(`/api/chats/${chat.id}/messages/${m.id}/vote`, { method: 'POST', body: { option: i } }))} onOpenEvent={id => navTo(`/member/events?open=${id}`)} onWrite={uid => void apiFetch<{ id: number }>('/api/chats/direct', { method: 'POST', body: { user_id: uid } }).then(r => navTo(`/member/groups?chat=${r.id}`)).catch(e => n.fail(e))} />}</>}
              <span className="ch-time">{m.starred && <Star size={10} fill="currentColor" />}{m.edited_at && !m.deleted ? 'modifié · ' : ''}{hhmm(m.created_at)}{mine && !m.deleted && (m.seen ? <CheckCheck size={14} className="seen" /> : <Check size={14} />)}</span>
              {!m.deleted && <button className="ch-more" aria-label="Actions" onClick={() => setMenu(m)}>⋯</button>}</div>
              {m.reactions.length > 0 && <div className="ch-reacts">{m.reactions.map(r => <button key={r.emoji} className={r.mine ? 'on' : ''} onClick={() => void act(() => apiFetch(`/api/chats/${chat.id}/messages/${m.id}/react`, { method: 'POST', body: { emoji: r.mine ? null : r.emoji } }))}><ReactionGlyph k={r.emoji} size={13} /> {r.count}</button>)}</div>}</div>}</div>; })}
    </div>
    <Alerts error={n.error} />
    {replyTo && <div className="ch-ctx"><CornerUpLeft size={15} /><span><b>{replyTo.sender_name}</b> {replyTo.body || 'Pièce jointe'}</span><button className="x-icon" onClick={() => setReplyTo(null)}><X size={15} /></button></div>}
    {editing && <div className="ch-ctx"><Pencil size={15} /><span>Modification du message</span><button className="x-icon" onClick={() => { setEditing(null); setText(''); }}><X size={15} /></button></div>}
    {file && <div className="ch-ctx"><Paperclip size={15} /><span>{file.name}</span><button className="x-icon" onClick={() => setFile(null)}><X size={15} /></button></div>}
    {!meta.can_send ? <div className="ch-locked"><Lock size={15} /> {meta.blocked_by_me ? 'Vous avez bloqué ce contact.' : meta.blocked_me ? 'Ce contact n’est pas joignable.' : meta.muted ? 'Vous êtes temporairement en sourdine (sanction de modération).' : meta.frozen ? 'Ce groupe est verrouillé par l’administration.' : 'Seuls les administrateurs peuvent envoyer des messages.'}
        {meta.blocked_by_me && chat.direct_user_id && <button className="x-btn sm" onClick={() => void apiFetch(`/api/chats/blocks/${chat.direct_user_id}`, { method: 'DELETE' }).then(() => loadMsgs())}>Débloquer</button>}</div> :
      <div className="ch-compose">
        <AttachMenu onPick={k => { setEmojiOpen(false); if (k === 'document') docRef.current?.click(); else if (k === 'media') mediaRef.current?.click(); else if (k === 'audio') audioRef.current?.click(); else if (k === 'location') void shareLocation(chat.id).then(ok => { if (ok) void loadMsgs(); }); else setModal(k); }} />
        <button type="button" className="x-icon" aria-label="Emojis, GIF et stickers" onClick={() => setEmojiOpen(o => !o)}><Smile size={21} /></button>
        <input ref={docRef} type="file" hidden accept=".pdf,.docx,.xlsx,.txt,.doc,.xls,.ppt,.pptx,.csv,.zip" onChange={e => { setFile(e.target.files?.[0] || null); e.target.value = ''; }} />
        <input ref={mediaRef} type="file" hidden accept="image/*,video/mp4,video/webm,video/quicktime" onChange={e => { setFile(e.target.files?.[0] || null); e.target.value = ''; }} />
        <input ref={audioRef} type="file" hidden accept="audio/*" onChange={e => { setFile(e.target.files?.[0] || null); e.target.value = ''; }} />
        {emojiOpen && <EmojiPanel onEmoji={e => { setText(t => t + e); ta.current?.focus(); }} onSticker={async k => { setEmojiOpen(false); try { await apiFetch(`/api/chats/${chat.id}/rich`, { method: 'POST', body: { kind: 'sticker', data: { key: k } } }); stick.current = true; await loadMsgs(); onChanged(); } catch (e) { n.fail(e); } }} onGif={f => { setEmojiOpen(false); setFile(f); }} />}
        <textarea ref={ta} rows={1} value={text} placeholder="Écrire un message…" maxLength={4000} aria-label="Message" onChange={e => { setText(e.target.value); e.target.style.height = 'auto'; e.target.style.height = Math.min(120, e.target.scrollHeight) + 'px'; }}
          onKeyDown={e => { if (e.key === 'Enter' && !e.shiftKey && !('ontouchstart' in window)) { e.preventDefault(); void send(); } else if (e.key === 'Escape') { setEditing(null); setReplyTo(null); } }} />
        {text.trim() || file ? <button className="ch-send" onClick={() => void send()} disabled={sending} aria-label="Envoyer"><Send size={19} /></button> : <VoiceRecorder onSend={async (blob, sec) => { try { await apiFetch(`/api/chats/${chat.id}/messages`, { method: 'POST', body: { body: '', attachment: { name: 'message-vocal.webm', mime: blob.type || 'audio/webm', data: await fileToBase64(blob), duration: sec } } }); stick.current = true; await loadMsgs(); onChanged(); } catch (e) { n.fail(e); } }} />}</div>}

    {modal === 'camera' && <CameraModal onClose={() => setModal(null)} onShot={f => setFile(f)} />}
      {modal === 'contact' && <ContactModal chatId={chat.id} onClose={() => setModal(null)} onSent={() => { stick.current = true; void loadMsgs(); onChanged(); }} />}
      {modal === 'poll' && <PollModal chatId={chat.id} onClose={() => setModal(null)} onSent={() => { stick.current = true; void loadMsgs(); onChanged(); }} />}
      {modal === 'event' && <EventModal chatId={chat.id} onClose={() => setModal(null)} onSent={() => { stick.current = true; void loadMsgs(); onChanged(); }} />}
      {modal === 'quick' && <QuickRepliesModal replies={mySettings.quick_replies || []} onClose={() => setModal(null)} onPick={t => { setText(x => (x ? x + ' ' : '') + t); ta.current?.focus(); }} onManage={() => { setModal(null); navTo('/member/settings'); }} />}
      {menu && <Modal title="Actions sur le message" onClose={() => setMenu(null)}><div className="ch-menu">
      <div className="ch-menu-react">{EMOJIS.map(e => <button key={e} aria-label={REACTIONS[e].label} onClick={() => void act(() => apiFetch(`/api/chats/${chat.id}/messages/${menu.id}/react`, { method: 'POST', body: { emoji: e } }))}><ReactionGlyph k={e} size={24} /></button>)}</div>
      <button onClick={() => { setReplyTo(menu); setMenu(null); ta.current?.focus(); }}><CornerUpLeft size={16} /> Répondre</button>
      {menu.body && <button onClick={() => { void navigator.clipboard?.writeText(menu.body || ''); setMenu(null); }}><Copy size={16} /> Copier</button>}
      {menu.body && <button onClick={() => { setFwd(menu); setMenu(null); }}><Send size={16} /> Transférer</button>}
      <button onClick={() => void act(() => apiFetch(`/api/chats/${chat.id}/messages/${menu.id}/star`, { method: 'POST' }))}><Star size={16} /> {menu.starred ? 'Retirer des favoris' : 'Ajouter aux favoris'}</button>
      {canEdit(menu) && <button onClick={() => { setEditing(menu); setText(menu.body || ''); setMenu(null); ta.current?.focus(); }}><Pencil size={16} /> Modifier</button>}
      {info?.me.is_admin && isGroup && <button onClick={() => void act(() => apiFetch(`/api/chats/${chat.id}`, { method: 'PATCH', body: { pinned_message_id: meta.pinned?.id === menu.id ? null : menu.id } }))}>{meta.pinned?.id === menu.id ? <><PinOff size={16} /> Désépingler</> : <><Pin size={16} /> Épingler en haut</>}</button>}
      {menu.sender_id !== uid && <button onClick={async () => { const reason = await promptDialog('Pourquoi signalez-vous ce message ?', { title: 'Signaler un message', placeholder: 'Ex. insulte, spam, arnaque…', confirmLabel: 'Signaler' }); setMenu(null); if (reason && reason.trim().length >= 3) { try { const r = await apiFetch<{ message: string }>('/api/moderation/report', { method: 'POST', body: { entity_type: 'chat_message', entity_id: menu.id, reason } }); await alertDialog(r.message, { tone: 'success', title: 'Signalement' }); } catch (e) { n.fail(e); } } }}><Flag size={16} /> Signaler</button>}
      {canDelete(menu) && <button className="danger" onClick={async () => { if (await confirmDialog('Supprimer ce message pour tout le monde ?')) void act(() => apiFetch(`/api/chats/${chat.id}/messages/${menu.id}`, { method: 'DELETE' })); }}><Trash2 size={16} /> Supprimer pour tous</button>}</div></Modal>}
    {fwd && <Modal title="Transférer vers…" onClose={() => setFwd(null)}><div className="ch-people">{chats.filter(c => !c.is_frozen).map(c => <button key={c.id} onClick={async () => { try { await apiFetch(`/api/chats/${c.id}/messages`, { method: 'POST', body: { body: `↪ Transféré :\n${fwd.body}` } }); setFwd(null); n.ok('Message transféré.'); onChanged(); } catch (e) { n.fail(e); setFwd(null); } }}><Avatar name={c.name} icon={c.icon} color={c.color} size={34} /><span><b>{c.name}</b></span></button>)}</div></Modal>}
    {showInfo && info && <InfoPanel info={info} chat={chat} uid={uid} onClose={() => setShowInfo(false)} onReload={() => { void loadInfo(); void loadMsgs(); onChanged(); }} onLeft={() => { setShowInfo(false); onChanged(); onBack(); }} onOpen={onOpen} />}
  </div>;
}

function InfoPanel({ info, chat, uid, onClose, onReload, onLeft, onOpen }: { info: Info; chat: ChatRow; uid: number; onClose: () => void; onReload: () => void; onLeft: () => void; onOpen: (id: number) => void }) {
  const n = useNotice(); const c = info.chat; const me = info.me; const isGroup = c.type === 'group'; const [edit, setEdit] = useState<null | { title: string; description: string }>(null); const [adding, setAdding] = useState(false);
  const patch = async (body: object, msg?: string) => { try { await apiFetch(`/api/chats/${c.id}`, { method: 'PATCH', body }); if (msg) n.ok(msg); onReload(); } catch (e) { n.fail(e); } };
  const call = async (fn: () => Promise<{ message?: string }>, done?: () => void) => { try { const r = await fn(); if (r.message) n.ok(r.message); onReload(); done?.(); } catch (e) { n.fail(e); } };
  const prefs = (body: object) => call(() => apiFetch(`/api/chats/${c.id}/prefs`, { method: 'POST', body }));
  const muted = !!me.muted_until && new Date(me.muted_until.replace(' ', 'T')).getTime() > Date.now(); const inviteLink = c.invite_code ? `${window.location.origin}/member/groups?join=${c.invite_code}` : '';
  const canEditInfo = me.is_admin || (me.is_member && !c.only_admins_edit);
  return <div className="ch-info-bg" onMouseDown={e => { if (e.target === e.currentTarget) onClose(); }}><aside className="ch-info" role="dialog" aria-label="Informations">
    <header><b>{isGroup ? 'Infos du groupe' : 'Infos du contact'}</b><button className="x-icon" onClick={onClose} aria-label="Fermer"><X size={18} /></button></header>
    <div className="ch-info-body"><Alerts error={n.error} notice={n.notice} />
      <div className="ch-info-id"><Avatar name={c.title || chat.name} icon={isGroup ? c.icon : null} color={isGroup ? c.color : '#64748b'} size={84} userId={!isGroup ? chat.direct_user_id : null} />
        {edit ? <div className="x-form" style={{ width: '100%' }}><input className="x-input" value={edit.title} maxLength={100} onChange={e => setEdit({ ...edit, title: e.target.value })} aria-label="Nom" /><textarea className="x-input" rows={3} maxLength={500} value={edit.description} onChange={e => setEdit({ ...edit, description: e.target.value })} aria-label="Description" />
          <div style={{ display: 'flex', gap: 8 }}><button className="x-btn primary sm" onClick={() => void patch({ title: edit.title, description: edit.description }, 'Informations mises à jour.').then(() => setEdit(null))}>Enregistrer</button><button className="x-btn sm" onClick={() => setEdit(null)}>Annuler</button></div></div>
          : <><h3>{c.title || chat.name}</h3>{isGroup && <small>Créé par {c.created_by_name} · {new Date(c.created_at.replace(' ', 'T')).toLocaleDateString('fr-FR')}</small>}{c.description && <p>{c.description}</p>}
            {isGroup && canEditInfo && <button className="x-btn sm" onClick={() => setEdit({ title: c.title || '', description: c.description || '' })}><Pencil size={13} /> Modifier</button>}</>}</div>

      {me.is_member && <div className="x-card"><div className="x-row"><BellOff size={17} /><div className="grow"><b>Mettre en silence</b><small>{muted ? `Jusqu’au ${new Date(me.muted_until!.replace(' ', 'T')).toLocaleString('fr-FR')}` : 'Notifications actives'}</small></div>
        <select className="x-input" style={{ width: 'auto' }} value={muted ? 'on' : ''} onChange={e => void prefs({ mute: e.target.value === '' ? null : e.target.value })} aria-label="Silence"><option value="">Non</option>{muted && <option value="on" disabled>Actif</option>}<option value="8h">8 heures</option><option value="1w">1 semaine</option><option value="always">Toujours</option></select></div>
        <div className="x-row"><Pin size={17} /><div className="grow"><b>Épingler la discussion</b></div><Toggle checked={me.pinned} label="Épingler" onChange={v => void prefs({ pinned: v })} /></div>
        <div className="x-row"><Archive size={17} /><div className="grow"><b>Archiver</b></div><Toggle checked={me.archived} label="Archiver" onChange={v => void prefs({ archived: v }).then(() => v && onLeft())} /></div></div>}

      {isGroup && me.is_admin && <div className="x-card"><h3>Paramètres du groupe</h3>
        <div className="x-row"><div className="grow"><b>Seuls les admins envoient des messages</b></div><Toggle checked={c.only_admins_send} label="Seuls les admins envoient" onChange={v => void patch({ only_admins_send: v })} /></div>
        <div className="x-row"><div className="grow"><b>Seuls les admins modifient les infos</b><small>Nom, description et icône</small></div><Toggle checked={c.only_admins_edit} label="Seuls les admins modifient" onChange={v => void patch({ only_admins_edit: v })} /></div>
        <div className="x-row"><div className="grow"><b>Les membres peuvent ajouter des participants</b></div><Toggle checked={c.members_can_add} label="Membres peuvent ajouter" onChange={v => void patch({ members_can_add: v })} /></div>
        <div className="x-row"><div className="grow"><b>Messages éphémères</b><small>Les messages disparaissent après la durée choisie</small></div>
          <select className="x-input" style={{ width: 'auto' }} value={c.disappear_after ?? ''} onChange={e => void patch({ disappear_after: e.target.value ? Number(e.target.value) : null })} aria-label="Messages éphémères"><option value="">Désactivés</option><option value={86400}>24 heures</option><option value={604800}>7 jours</option><option value={7776000}>90 jours</option></select></div>
        {inviteLink && <div className="x-row"><div className="grow"><b>Lien d’invitation</b><small style={{ wordBreak: 'break-all' }}>{inviteLink}</small></div>
          <button className="x-btn sm" onClick={() => { void navigator.clipboard?.writeText(inviteLink); n.ok('Lien copié.'); }}><Copy size={13} /></button><button className="x-btn sm" onClick={() => void call(() => apiFetch(`/api/chats/${c.id}/invite/reset`, { method: 'POST' }))}>Réinitialiser</button></div>}</div>}

      {isGroup && <div className="x-card"><div className="x-row" style={{ paddingTop: 0 }}><div className="grow"><h3 style={{ margin: 0 }}>{info.members.length} participant(s)</h3></div>{(me.is_admin || (me.is_member && c.members_can_add)) && <button className="x-btn sm primary" onClick={() => setAdding(true)}><Users size={13} /> Ajouter</button>}</div>
        <div className="x-list">{info.members.map(m => <div className="x-row" key={m.id}><Avatar name={m.name} color={nameColor(m.id)} size={36} /><div className="grow"><b>{m.name}{m.id === uid ? ' (vous)' : ''}</b><small>{m.profession || 'Membre'}</small></div>
          {m.role === 'admin' && <span className="x-badge info">Admin{m.id === c.created_by ? ' · créateur' : ''}</span>}
          {me.is_admin && m.id !== uid && <div className="acts">
            <button className="x-btn sm" onClick={() => void call(() => apiFetch(`/api/chats/${c.id}/members/${m.id}`, { method: 'PATCH', body: { role: m.role === 'admin' ? 'member' : 'admin' } }))}>{m.role === 'admin' ? 'Retirer admin' : 'Nommer admin'}</button>
            <button className="x-btn sm danger" aria-label={`Retirer ${m.name}`} onClick={async () => { if (await confirmDialog(`Retirer ${m.name} du groupe ?`)) void call(() => apiFetch(`/api/chats/${c.id}/members/${m.id}`, { method: 'DELETE' })); }}><X size={13} /></button></div>}</div>)}</div></div>}

      {isGroup && me.is_moderator && <div className="x-card"><h3>Administration de la communauté</h3><p className="sub">Actions réservées à la gouvernance globale.</p>
        <button className="x-btn" onClick={() => void call(() => apiFetch(`/api/admin/chats/${c.id}/freeze`, { method: 'POST', body: { frozen: !c.is_frozen } }))}><Lock size={14} /> {c.is_frozen ? 'Déverrouiller le groupe' : 'Verrouiller le groupe'}</button></div>}

      {isGroup && me.is_member && <button className="x-btn danger" onClick={async () => { if (await confirmDialog('Quitter ce groupe ?')) void call(() => apiFetch(`/api/chats/${c.id}/leave`, { method: 'POST' }), onLeft); }}>Quitter le groupe</button>}
      {isGroup && (me.is_group_admin || me.is_moderator) && <button className="x-btn danger" onClick={async () => { if (await confirmDialog('Supprimer définitivement ce groupe pour tous ? (restaurable 90 jours par le super-administrateur)')) void call(() => apiFetch(`/api/chats/${c.id}`, { method: 'DELETE' }), onLeft); }}><Trash2 size={14} /> Supprimer le groupe</button>}
      {!isGroup && chat.direct_user_id && <button className="x-btn danger" onClick={async () => { if (await confirmDialog(`Bloquer ${chat.name} ? Vous ne recevrez plus ses messages privés.`, { confirmLabel: 'Bloquer' })) void call(() => apiFetch('/api/chats/blocks', { method: 'POST', body: { user_id: chat.direct_user_id } })); }}><Ban size={14} /> Bloquer ce contact</button>}
    </div>
    {adding && <AddMembers chatId={c.id} existing={info.members.map(m => m.id)} onClose={() => setAdding(false)} onAdded={() => { setAdding(false); onReload(); }} />}
  </aside></div>;
}

function AddMembers({ chatId, existing, onClose, onAdded }: { chatId: number; existing: number[]; onClose: () => void; onAdded: () => void }) {
  const n = useNotice(); const [q, setQ] = useState(''); const [people, setPeople] = useState<Person[]>([]); const [sel, setSel] = useState<number[]>([]);
  useEffect(() => { const t = window.setTimeout(() => apiFetch<{ people: Person[] }>(`/api/chats/people?q=${encodeURIComponent(q)}`).then(d => setPeople(d.people.filter(p => !existing.includes(p.id)))).catch(n.fail), 150); return () => window.clearTimeout(t); }, [q]);
  async function add() { try { await apiFetch(`/api/chats/${chatId}/members`, { method: 'POST', body: { user_ids: sel } }); onAdded(); } catch (e) { n.fail(e); } }
  return <Modal title="Ajouter des participants" onClose={onClose}><Alerts error={n.error} /><div className="x-search" style={{ marginBottom: 8 }}><Search size={15} /><input value={q} onChange={e => setQ(e.target.value)} placeholder="Rechercher un membre…" /></div>
    <div className="ch-people">{people.map(p => <button key={p.id} className={sel.includes(p.id) ? 'on' : ''} onClick={() => setSel(s => s.includes(p.id) ? s.filter(x => x !== p.id) : [...s, p.id])}><Avatar name={p.name} color={nameColor(p.id)} size={36} userId={p.id} /><span><b>{p.name}</b><small>{p.profession || 'Membre'}</small></span>{sel.includes(p.id) && <Check size={16} />}</button>)}{people.length === 0 && <Empty>Aucun membre à ajouter.</Empty>}</div>
    <button className="x-btn primary" style={{ marginTop: 12 }} disabled={!sel.length} onClick={() => void add()}>Ajouter ({sel.length})</button></Modal>;
}

function VoiceRecorder({ onSend }: { onSend: (b: Blob, seconds: number) => Promise<void> }) {
  const [rec, setRec] = useState(false); const [sec, setSec] = useState(0); const mr = useRef<MediaRecorder | null>(null); const chunks = useRef<Blob[]>([]); const t0 = useRef(0); const timer = useRef(0); const cancel = useRef(false);
  useEffect(() => () => { window.clearInterval(timer.current); mr.current?.stream.getTracks().forEach(x => x.stop()); }, []);
  async function start() {
    if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === 'undefined') { await alertDialog('L’enregistrement vocal n’est pas disponible sur ce navigateur (une connexion sécurisée https est requise hors localhost).', { tone: 'error' }); return; }
    try { const s = await navigator.mediaDevices.getUserMedia({ audio: true }); const type = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'].find(x => MediaRecorder.isTypeSupported(x)); const r = new MediaRecorder(s, type ? { mimeType: type } : undefined); mr.current = r; chunks.current = []; cancel.current = false;
      r.ondataavailable = e => { if (e.data.size) chunks.current.push(e.data); };
      r.onstop = () => { s.getTracks().forEach(x => x.stop()); window.clearInterval(timer.current); setRec(false); const dur = Math.max(1, Math.round((Date.now() - t0.current) / 1000)); if (!cancel.current && chunks.current.length) void onSend(new Blob(chunks.current, { type: r.mimeType || 'audio/webm' }), dur); };
      r.start(); t0.current = Date.now(); setSec(0); setRec(true); timer.current = window.setInterval(() => { const s2 = Math.round((Date.now() - t0.current) / 1000); setSec(s2); if (s2 >= 180) r.stop(); }, 500);
    } catch { await alertDialog('Autorisez l’accès au micro dans votre navigateur pour enregistrer un message vocal.', { tone: 'error' }); }
  }
  if (!rec) return <button className="ch-send" onClick={() => void start()} aria-label="Enregistrer un message vocal"><Mic size={19} /></button>;
  return <div className="ch-rec"><span className="dot" /><b>{Math.floor(sec / 60)}:{String(sec % 60).padStart(2, '0')}</b><button className="x-icon" onClick={() => { cancel.current = true; mr.current?.stop(); }} aria-label="Annuler"><Trash2 size={18} /></button><button className="ch-send" onClick={() => mr.current?.stop()} aria-label="Envoyer le message vocal"><Square size={16} /></button></div>;
}
function AudioPlayer({ url, seconds }: { url: string; seconds?: number | null }) {
  const [src, setSrc] = useState(''); const [playing, setPlaying] = useState(false); const [pos, setPos] = useState(0); const [dur, setDur] = useState(seconds || 0); const a = useRef<HTMLAudioElement>(null);
  useEffect(() => { let alive = true; let obj = ''; fetchBlob(url).then(d => { if (alive) { obj = URL.createObjectURL(d.blob); setSrc(obj); } }).catch(() => undefined); return () => { alive = false; if (obj) URL.revokeObjectURL(obj); }; }, [url]);
  const fmt = (s: number) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
  return <div className="ch-audio"><audio ref={a} src={src} preload="metadata" onTimeUpdate={e => setPos(e.currentTarget.currentTime)} onLoadedMetadata={e => { if (isFinite(e.currentTarget.duration)) setDur(e.currentTarget.duration); }} onEnded={() => { setPlaying(false); setPos(0); }} />
    <button onClick={() => { const el = a.current; if (!el || !src) return; if (playing) { el.pause(); setPlaying(false); } else { void el.play(); setPlaying(true); } }} aria-label={playing ? 'Pause' : 'Lecture'}>{playing ? <Pause size={16} /> : <Play size={16} />}</button>
    <div className="bar" onClick={e => { const el = a.current; if (!el || !dur) return; const r = e.currentTarget.getBoundingClientRect(); el.currentTime = ((e.clientX - r.left) / r.width) * dur; }}><i style={{ width: `${dur ? Math.min(100, pos * 100 / dur) : 0}%` }} /></div><small>{fmt(playing || pos ? pos : dur)}</small></div>;
}

function AuthVideo({ url }: { url: string }) {
  const [src, setSrc] = useState(''); useEffect(() => { let alive = true; let u = ''; fetchBlob(url).then(r => { if (alive) { u = URL.createObjectURL(r.blob); setSrc(u); } }).catch(() => undefined); return () => { alive = false; if (u) URL.revokeObjectURL(u); }; }, [url]);
  return src ? <video src={src} controls preload="metadata" className="ch-video" /> : <div className="ch-video ph" />;
}
