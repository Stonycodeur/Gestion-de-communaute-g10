import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, Clock, Download, FolderUp, Hand, Lock, MessageSquare, Mic, MicOff, MonitorUp, Paperclip, PhoneOff, Pin, Settings as Cog, ShieldCheck, Users, Video, VideoOff, X } from 'lucide-react';
import { apiFetch, getToken, fileToBase64 } from '../lib/api';
import { confirmDialog, alertDialog } from '../lib/dialog';
import { downloadBlob, fetchBlob } from '../lib/files';
import { playTone } from '../lib/sound';
import UserAvatar from '../components/Avatar';
import { Modal, Toggle, bytes, fmtDate } from '../components/ui';

type Info = { meeting: { id: number; title: string; description: string | null; starts_at: string; ends_at: string | null; status: string }; can_join: boolean; reason: string | null; is_host: boolean; display_name: string; room_code: string; ice: RTCIceServer[]; external_url: string | null };
type Person = { id: number; name: string; is_host: boolean; state: { mic: boolean; cam: boolean; hand?: boolean; screen?: boolean } };
type Chat = { id: number; user_id: number; name: string; body: string; created_at: string; to_user: number | null; to_name: string | null; attachment_name: string | null; attachment_size: number | null };
type Signal = { id: number; from_user: number; kind: 'offer' | 'answer' | 'ice' | 'bye' | 'host-mute'; payload: string };
type Prefs = { mirror: boolean; layout: 'grid' | 'speaker'; fit: 'cover' | 'contain'; names: boolean; autoMute: boolean; autoCamOff: boolean; echo: boolean; noise: boolean; sounds: boolean; mic: string; cam: string; speaker: string; hd: boolean };
const DEFAULT_PREFS: Prefs = { mirror: true, layout: 'grid', fit: 'cover', names: true, autoMute: false, autoCamOff: false, echo: true, noise: true, sounds: true, mic: '', cam: '', speaker: '', hd: true };
const loadPrefs = (): Prefs => { try { return { ...DEFAULT_PREFS, ...JSON.parse(localStorage.getItem('g10_room_prefs') || '{}') }; } catch { return DEFAULT_PREFS; } };

/** Salle de réunion intégrée : visioconférence WebRTC en maillage, signalisation via l'API G10 (aucun service externe de salle). */
export default function RoomPage() {
  const { code = '' } = useParams(); const nav = useNavigate();
  const [info, setInfo] = useState<Info | null>(null); const [error, setError] = useState(''); const [stage, setStage] = useState<'lobby' | 'live'>('lobby'); const [prefs, setPrefs] = useState<Prefs>(loadPrefs); const [showSettings, setShowSettings] = useState(false);
  const [mic, setMic] = useState(!loadPrefs().autoMute); const [cam, setCam] = useState(!loadPrefs().autoCamOff); const [screen, setScreen] = useState(false); const [hand, setHand] = useState(false);
  const [people, setPeople] = useState<Person[]>([]); const [me, setMe] = useState(0); const [isHost, setIsHost] = useState(false); const [pinned, setPinned] = useState<number | null>(null);
  const [streams, setStreams] = useState<Record<number, MediaStream>>({}); const [panel, setPanel] = useState<'' | 'chat' | 'people'>(''); const [chat, setChat] = useState<Chat[]>([]); const [unseen, setUnseen] = useState(0);
  const local = useRef<MediaStream | null>(null); const camTrack = useRef<MediaStreamTrack | null>(null); const screenTrack = useRef<MediaStreamTrack | null>(null); const screenStream = useRef<MediaStream | null>(null);
  const pcs = useRef<Record<number, RTCPeerConnection>>({}); const pendingIce = useRef<Record<number, RTCIceCandidateInit[]>>({});
  const since = useRef(0); const chatSince = useRef(0); const timer = useRef(0); const iceRef = useRef<RTCIceServer[]>([]); const live = useRef(false); const stateRef = useRef({ mic: true, cam: true, hand: false, screen: false }); const prefsRef = useRef(prefs); prefsRef.current = prefs; const panelRef = useRef(panel); panelRef.current = panel; const known = useRef<Set<number>>(new Set());
  const localVideo = useRef<HTMLVideoElement>(null); const lobbyVideo = useRef<HTMLVideoElement>(null);
  const savePrefs = (p: Prefs) => { setPrefs(p); localStorage.setItem('g10_room_prefs', JSON.stringify(p)); };

  useEffect(() => {
    if (!getToken()) { sessionStorage.setItem('g10_next', `/room/${code}`); nav('/login', { replace: true }); return; }
    apiFetch<Info>(`/api/meetings/room/${code}`).then(d => { setInfo(d); iceRef.current = d.ice; }).catch(e => setError(e instanceof Error ? e.message : 'Salle inaccessible.'));
  }, [code, nav]);

  const acquire = useCallback(async (force = false) => {
    if (local.current && !force) return local.current;
    if (!navigator.mediaDevices?.getUserMedia) throw new Error('Votre navigateur ne permet pas l’accès à la caméra et au micro (une connexion sécurisée https est requise hors localhost).');
    const p = prefsRef.current; const audio: MediaTrackConstraints = { echoCancellation: p.echo, noiseSuppression: p.noise, ...(p.mic ? { deviceId: { exact: p.mic } } : {}) };
    const video: MediaTrackConstraints = { width: { ideal: p.hd ? 1280 : 640 }, height: { ideal: p.hd ? 720 : 360 }, ...(p.cam ? { deviceId: { exact: p.cam } } : {}) };
    let s: MediaStream; try { s = await navigator.mediaDevices.getUserMedia({ audio, video }); } catch { try { s = await navigator.mediaDevices.getUserMedia({ audio: true }); setCam(false); } catch { throw new Error('Autorisez le micro (et la caméra) dans votre navigateur pour rejoindre la réunion.'); } }
    local.current?.getTracks().forEach(t => t.stop()); local.current = s; camTrack.current = s.getVideoTracks()[0] || null;
    s.getAudioTracks().forEach(t => { t.enabled = mic; }); s.getVideoTracks().forEach(t => { t.enabled = cam; }); return s;
  }, [mic, cam]);
  useEffect(() => { if (stage === 'lobby' && info?.can_join) void acquire().then(s => { if (lobbyVideo.current) lobbyVideo.current.srcObject = s; }).catch(e => setError(e.message)); }, [stage, info, acquire]);
  // l'aperçu local montre l'écran partagé quand il est actif (sinon la caméra)
  useEffect(() => { if (stage === 'live' && localVideo.current) localVideo.current.srcObject = screen && screenStream.current ? screenStream.current : local.current; }, [stage, screen]);

  const send = useCallback((to: number, kind: string, payload: unknown) => apiFetch(`/api/rooms/${code}/signal`, { method: 'POST', body: { to, kind, payload: JSON.stringify(payload) } }).catch(() => undefined), [code]);
  const closePeer = useCallback((id: number) => { pcs.current[id]?.close(); delete pcs.current[id]; delete pendingIce.current[id]; setStreams(s => { const n = { ...s }; delete n[id]; return n; }); }, []);
  const negotiate = useCallback(async (id: number) => { const pc = pcs.current[id]; if (!pc || pc.signalingState !== 'stable') return; const offer = await pc.createOffer(); await pc.setLocalDescription(offer); await send(id, 'offer', pc.localDescription); }, [send]);
  const makePeer = useCallback((id: number) => {
    if (pcs.current[id]) return pcs.current[id];
    const pc = new RTCPeerConnection({ iceServers: iceRef.current }); pcs.current[id] = pc;
    local.current?.getAudioTracks().forEach(t => pc.addTrack(t, local.current!)); const vt = screenTrack.current || camTrack.current; if (vt) pc.addTrack(vt, screenStream.current || local.current!);
    pc.onicecandidate = e => { if (e.candidate) void send(id, 'ice', e.candidate.toJSON()); };
    pc.ontrack = e => setStreams(s => ({ ...s, [id]: e.streams[0] || new MediaStream([e.track]) }));
    pc.onconnectionstatechange = () => { if (pc.connectionState === 'failed') pc.restartIce?.(); };
    return pc;
  }, [send]);
  const callPeer = useCallback(async (id: number) => { const pc = makePeer(id); const offer = await pc.createOffer(); await pc.setLocalDescription(offer); await send(id, 'offer', pc.localDescription); }, [makePeer, send]);

  const handleSignal = useCallback(async (s: Signal) => {
    const id = s.from_user; let data: any = {}; try { data = JSON.parse(s.payload); } catch { /* ignoré */ }
    if (s.kind === 'host-mute') { local.current?.getAudioTracks().forEach(t => { t.enabled = false; }); setMic(false); stateRef.current.mic = false; void apiFetch(`/api/rooms/${code}/state`, { method: 'POST', body: stateRef.current }); return; }
    if (s.kind === 'bye') { closePeer(id); return; }
    if (s.kind === 'offer') { const pc = makePeer(id); await pc.setRemoteDescription(data); for (const c of pendingIce.current[id] || []) await pc.addIceCandidate(c).catch(() => undefined); pendingIce.current[id] = []; const ans = await pc.createAnswer(); await pc.setLocalDescription(ans); await send(id, 'answer', pc.localDescription); }
    else if (s.kind === 'answer') { const pc = pcs.current[id]; if (pc && pc.signalingState === 'have-local-offer') { await pc.setRemoteDescription(data); for (const c of pendingIce.current[id] || []) await pc.addIceCandidate(c).catch(() => undefined); pendingIce.current[id] = []; } }
    else if (s.kind === 'ice') { const pc = pcs.current[id]; if (pc?.remoteDescription) await pc.addIceCandidate(data).catch(() => undefined); else (pendingIce.current[id] ||= []).push(data); }
  }, [makePeer, send, closePeer, code]);

  const leave = useCallback(async (silent = false) => {
    live.current = false; window.clearTimeout(timer.current); Object.keys(pcs.current).forEach(k => { void send(Number(k), 'bye', {}); pcs.current[Number(k)]?.close(); }); pcs.current = {};
    local.current?.getTracks().forEach(t => t.stop()); local.current = null; screenStream.current?.getTracks().forEach(t => t.stop()); screenStream.current = null; screenTrack.current = null;
    await apiFetch(`/api/rooms/${code}/leave`, { method: 'POST' }).catch(() => undefined); if (!silent) nav(-1);
  }, [code, nav, send]);
  useEffect(() => () => { if (live.current) void leave(true); }, [leave]);

  const poll = useCallback(async () => {
    if (!live.current) return;
    try {
      const d = await apiFetch<any>(`/api/rooms/${code}/poll?since=${since.current}&chat=${chatSince.current}`);
      if (d.left || d.kicked || d.ended) { await alertDialog(d.ended ? 'La réunion est terminée.' : d.kicked ? 'L’organisateur vous a retiré de la réunion.' : 'Vous avez quitté la salle.', { title: 'Réunion' }); await leave(); return; }
      const list = d.participants as Person[]; setPeople(list); const ids = new Set<number>(list.map(p => p.id));
      if (prefsRef.current.sounds) { list.forEach(p => { if (!known.current.has(p.id) && p.id !== me && known.current.size) playTone('soft', 40); }); }
      known.current = ids; Object.keys(pcs.current).map(Number).forEach(id => { if (!ids.has(id)) closePeer(id); });
      for (const s of d.signals as Signal[]) { since.current = Math.max(since.current, s.id); await handleSignal(s); }
      if (d.chat.length) { chatSince.current = d.chat[d.chat.length - 1].id; setChat(c => [...c, ...d.chat]); if (panelRef.current !== 'chat') { setUnseen(u => u + d.chat.length); if (prefsRef.current.sounds && d.chat.some((c: Chat) => c.user_id !== me)) playTone('pop', 45); } }
    } catch { /* réseau instable : on réessaie */ }
    if (live.current) timer.current = window.setTimeout(poll, 1000);
  }, [code, handleSignal, closePeer, leave, me]);
  const pollRef = useRef(poll); pollRef.current = poll;

  async function join() {
    try {
      const stream = await acquire(); stream.getAudioTracks().forEach(t => { t.enabled = mic; }); stream.getVideoTracks().forEach(t => { t.enabled = cam; }); stateRef.current = { mic, cam, hand: false, screen: false };
      const d = await apiFetch<any>(`/api/rooms/${code}/enter`, { method: 'POST', body: { mic, cam } }); setMe(d.me); setIsHost(d.is_host); setPeople(d.participants); since.current = 0; iceRef.current = d.ice || iceRef.current; known.current = new Set((d.participants as Person[]).map(p => p.id));
      live.current = true; setStage('live');
      for (const p of d.participants as Person[]) if (p.id !== d.me) await callPeer(p.id);   // le dernier arrivé appelle les présents
      timer.current = window.setTimeout(() => void pollRef.current(), 600);
    } catch (e) { setError(e instanceof Error ? e.message : 'Impossible de rejoindre la salle.'); }
  }
  const pushState = (patch: Partial<typeof stateRef.current>) => { stateRef.current = { ...stateRef.current, ...patch }; void apiFetch(`/api/rooms/${code}/state`, { method: 'POST', body: stateRef.current }).catch(() => undefined); };
  const toggleMic = () => { const v = !mic; local.current?.getAudioTracks().forEach(t => { t.enabled = v; }); setMic(v); if (stage === 'live') pushState({ mic: v }); };
  const toggleCam = () => { if (!camTrack.current) { void alertDialog('Aucune caméra disponible ou autorisée.', { tone: 'error' }); return; } const v = !cam; camTrack.current.enabled = v; setCam(v); if (stage === 'live') pushState({ cam: v }); };

  /** Partage d'écran : le flux partagé remplace (ou ajoute) la piste vidéo envoyée à chaque participant. */
  async function startScreen() {
    if (!(navigator.mediaDevices as any)?.getDisplayMedia) { await alertDialog('Le partage d’écran n’est pas disponible sur ce navigateur (utilisez Chrome, Edge, Firefox ou Safari récents, en https).', { tone: 'error' }); return; }
    try {
      const ds: MediaStream = await (navigator.mediaDevices as any).getDisplayMedia({ video: { frameRate: { ideal: 15, max: 30 } }, audio: false, selfBrowserSurface: 'exclude', surfaceSwitching: 'include', monitorTypeSurfaces: 'include' });
      const track = ds.getVideoTracks()[0]; screenStream.current = ds; screenTrack.current = track; track.onended = () => { void stopScreen(); };
      for (const [k, pc] of Object.entries(pcs.current)) {
        const sender = pc.getSenders().find(s => s.track?.kind === 'video') || pc.getTransceivers().find(t => t.receiver.track.kind === 'video' && !t.sender.track)?.sender;
        if (sender) await sender.replaceTrack(track); else { pc.addTrack(track, ds); await negotiate(Number(k)); }
      }
      setScreen(true); pushState({ screen: true });
    } catch (e) { if ((e as Error).name !== 'NotAllowedError' && (e as Error).name !== 'AbortError') await alertDialog('Le partage d’écran a échoué : ' + (e as Error).message, { tone: 'error' }); }
  }
  async function stopScreen() {
    screenStream.current?.getTracks().forEach(t => t.stop()); screenStream.current = null; screenTrack.current = null;
    for (const pc of Object.values(pcs.current)) { const sender = pc.getSenders().find(s => s.track?.kind === 'video' || (!s.track && pc.getTransceivers().some(t => t.sender === s && t.receiver.track.kind === 'video'))); if (sender) await sender.replaceTrack(camTrack.current).catch(() => undefined); }
    setScreen(false); pushState({ screen: false });
  }
  const toggleScreen = () => void (screen ? stopScreen() : startScreen());
  const toggleHand = () => { const v = !hand; setHand(v); pushState({ hand: v }); };
  async function host(action: 'mute' | 'kick' | 'end', user_id?: number) { if (action !== 'mute' && !(await confirmDialog(action === 'end' ? 'Terminer la réunion pour tous les participants ?' : 'Retirer ce participant de la réunion ?', { danger: true }))) return; try { await apiFetch(`/api/rooms/${code}/host`, { method: 'POST', body: { action, user_id } }); if (action === 'end') await leave(); } catch (e) { await alertDialog(e instanceof Error ? e.message : 'Action impossible.', { tone: 'error' }); } }
  async function quit() { if (await confirmDialog('Quitter la réunion ?', { confirmLabel: 'Quitter', danger: false })) await leave(); }
  async function applyDevices(next: Prefs) { savePrefs(next); prefsRef.current = next; try { const s = await acquire(true); const at = s.getAudioTracks()[0]; const vt = s.getVideoTracks()[0]; for (const pc of Object.values(pcs.current)) { pc.getSenders().forEach(sd => { if (sd.track?.kind === 'audio' && at) void sd.replaceTrack(at); if (sd.track?.kind === 'video' && vt && !screenTrack.current) void sd.replaceTrack(vt); }); } if (stage === 'lobby' && lobbyVideo.current) lobbyVideo.current.srcObject = s; else if (localVideo.current && !screen) localVideo.current.srcObject = s; } catch (e) { await alertDialog(e instanceof Error ? e.message : 'Changement de périphérique impossible.', { tone: 'error' }); } }

  const others = useMemo(() => people.filter(p => p.id !== me), [people, me]); const count = people.length || 1; const back = () => { void leave(true); nav(-1); };
  const presenter = others.find(p => p.state.screen)?.id ?? null; const focus = pinned ?? presenter ?? (others[0]?.id ?? null);

  if (error && stage === 'lobby' && !info) return <div className="room-page"><div className="room-msg"><ShieldCheck size={40} /><h2>Accès impossible</h2><p>{error}</p><button className="x-btn primary" onClick={() => nav(-1)}>Retour</button></div></div>;
  if (!info) return <div className="room-page"><div className="room-msg"><p>Ouverture de la salle…</p></div></div>;
  if (!info.can_join) return <div className="room-page"><div className="room-msg"><Clock size={40} /><h2>{info.meeting.title}</h2><p>{info.reason}</p><button className="x-btn primary" onClick={() => nav(-1)}>Retour aux réunions</button></div></div>;

  if (stage === 'lobby') return <div className="room-page"><header className="room-bar"><button className="x-btn sm" onClick={back}><ArrowLeft size={14} /> Retour</button><div className="grow"><b>{info.meeting.title}</b><small>{fmtDate(info.meeting.starts_at)}</small></div><button className="x-btn sm" onClick={() => setShowSettings(true)}><Cog size={14} /> Paramètres</button></header>
    <div className="room-lobby"><div className="room-preview"><video ref={lobbyVideo} autoPlay muted playsInline className={prefs.mirror ? '' : 'nomirror'} />{!cam && <div className="room-off"><UserAvatar name={info.display_name} size={84} /></div>}
      <div className="room-ctl"><button className={`rb ${mic ? '' : 'off'}`} onClick={toggleMic} aria-label="Micro">{mic ? <Mic size={20} /> : <MicOff size={20} />}</button><button className={`rb ${cam ? '' : 'off'}`} onClick={toggleCam} aria-label="Caméra">{cam ? <Video size={20} /> : <VideoOff size={20} />}</button></div></div>
      <div className="room-join"><h2>{info.meeting.title}</h2>{info.meeting.description && <p>{info.meeting.description}</p>}<p className="room-note">Votre image et votre voix sont transmises directement aux autres participants, sans service de visioconférence externe.</p>
        {error && <p className="x-alert err">{error}</p>}<button className="x-btn primary big" onClick={() => void join()}>Rejoindre la réunion</button>{info.is_host && <small>Vous êtes l’organisateur.</small>}</div></div>
    {showSettings && <RoomSettings prefs={prefs} onChange={applyDevices} onClose={() => setShowSettings(false)} />}</div>;

  const cols = prefs.layout === 'speaker' ? 1 : count <= 1 ? 1 : count <= 4 ? 2 : count <= 9 ? 3 : 4; const selfTile = <div className="tile" key="me"><video ref={localVideo} autoPlay muted playsInline className={screen || !prefs.mirror ? 'nomirror' : ''} style={{ objectFit: screen ? 'contain' : prefs.fit }} />{!cam && !screen && <div className="room-off"><UserAvatar name={info.display_name} size={72} /></div>}{prefs.names && <span className="tag" data-no-i18n>{info.display_name} (vous){!mic && <MicOff size={12} />}{hand && <Hand size={12} />}{screen && <MonitorUp size={12} />}</span>}</div>;
  const tiles = others.map(p => <Tile key={p.id} p={p} stream={streams[p.id]} prefs={prefs} pinned={focus === p.id && prefs.layout === 'speaker'} onPin={() => setPinned(pinned === p.id ? null : p.id)} speaker={prefs.speaker} />);
  return <div className="room-page live"><header className="room-bar"><div className="grow"><b>{info.meeting.title}</b><small>{count} participant(s){screen ? ' · vous partagez votre écran' : presenter ? ' · partage d’écran en cours' : ''}</small></div><button className="x-btn sm" onClick={() => setShowSettings(true)}><Cog size={14} /> Paramètres</button></header>
    <div className="room-main">{prefs.layout === 'speaker' && others.length ? <div className="room-speaker"><div className="room-stage">{tiles.find(t => t.props.p.id === focus) || tiles[0]}</div><div className="room-strip">{selfTile}{tiles.filter(t => t.props.p.id !== (focus ?? others[0]?.id))}</div></div>
      : <div className="room-grid" style={{ gridTemplateColumns: `repeat(${cols},minmax(0,1fr))` }}>{selfTile}{tiles}</div>}
      {panel && <aside className="room-side"><header><b>{panel === 'chat' ? 'Discussion de la réunion' : 'Participants'}</b><button className="x-icon" onClick={() => setPanel('')} aria-label="Fermer"><X size={16} /></button></header>
        {panel === 'chat' ? <ChatPanel code={code} me={me} chat={chat} people={others} /> : <div className="room-people">{people.map(p => <div key={p.id}><UserAvatar id={p.id} name={p.name} size={32} /><span data-no-i18n>{p.name}{p.id === me ? ' (vous)' : ''}{p.is_host ? ' · organisateur' : ''}</span>{p.state.hand && <Hand size={14} />}{p.state.screen && <MonitorUp size={14} />}{!p.state.mic && <MicOff size={14} />}{isHost && p.id !== me && <><button className="x-btn sm" onClick={() => void host('mute', p.id)}>Couper le micro</button><button className="x-btn sm danger" onClick={() => void host('kick', p.id)}>Retirer</button></>}</div>)}</div>}</aside>}</div>
    <footer className="room-ctl live"><button className={`rb ${mic ? '' : 'off'}`} onClick={toggleMic} aria-label="Micro">{mic ? <Mic size={20} /> : <MicOff size={20} />}</button><button className={`rb ${cam ? '' : 'off'}`} onClick={toggleCam} aria-label="Caméra">{cam ? <Video size={20} /> : <VideoOff size={20} />}</button>
      <button className={`rb ${screen ? 'on' : ''}`} onClick={toggleScreen} aria-label="Partager l’écran"><MonitorUp size={20} /></button><button className={`rb ${hand ? 'on' : ''}`} onClick={toggleHand} aria-label="Lever la main"><Hand size={20} /></button>
      <button className={`rb ${panel === 'chat' ? 'on' : ''}`} onClick={() => { setPanel(panel === 'chat' ? '' : 'chat'); setUnseen(0); }} aria-label="Discussion"><MessageSquare size={20} />{unseen > 0 && <i>{unseen}</i>}</button><button className={`rb ${panel === 'people' ? 'on' : ''}`} onClick={() => setPanel(panel === 'people' ? '' : 'people')} aria-label="Participants"><Users size={20} /></button>
      <button className="rb leave" onClick={() => void quit()} aria-label="Quitter la réunion"><PhoneOff size={20} /></button>{isHost && <button className="x-btn danger sm" onClick={() => void host('end')}>Terminer pour tous</button>}</footer>
    {showSettings && <RoomSettings prefs={prefs} onChange={applyDevices} onClose={() => setShowSettings(false)} />}</div>;
}

function Tile({ p, stream, prefs, onPin, pinned, speaker }: { p: Person; stream?: MediaStream; prefs: Prefs; onPin: () => void; pinned: boolean; speaker: string }) {
  const ref = useRef<HTMLVideoElement>(null); useEffect(() => { if (ref.current && stream && ref.current.srcObject !== stream) ref.current.srcObject = stream; }, [stream]);
  useEffect(() => { const el = ref.current as any; if (el?.setSinkId && speaker) void el.setSinkId(speaker).catch(() => undefined); }, [speaker, stream]);
  const noVideo = !stream || (!p.state.cam && !p.state.screen);
  return <div className="tile"><video ref={ref} autoPlay playsInline className="nomirror" style={{ objectFit: p.state.screen ? 'contain' : prefs.fit }} />{noVideo && <div className="room-off"><UserAvatar id={p.id} name={p.name} size={72} /></div>}
    {prefs.names && <span className="tag" data-no-i18n>{p.name}{!p.state.mic && <MicOff size={12} />}{p.state.hand && <Hand size={12} />}{p.state.screen && <MonitorUp size={12} />}</span>}
    <button className={`tile-pin ${pinned ? 'on' : ''}`} onClick={onPin} aria-label="Épingler ce participant"><Pin size={13} /></button></div>;
}

/** Discussion de la réunion : publique ou privée (à un participant), avec envoi de fichiers et de dossiers. */
function ChatPanel({ code, me, chat, people }: { code: string; me: number; chat: Chat[]; people: Person[] }) {
  const [msg, setMsg] = useState(''); const [to, setTo] = useState(0); const [busy, setBusy] = useState(false); const box = useRef<HTMLDivElement>(null);
  useEffect(() => { box.current?.scrollTo({ top: box.current.scrollHeight }); }, [chat.length]);
  async function post(body: object) { try { await apiFetch(`/api/rooms/${code}/chat`, { method: 'POST', body: { ...body, to_user: to || undefined } }); } catch (err) { await alertDialog(err instanceof Error ? err.message : 'Envoi impossible.', { tone: 'error' }); } }
  async function sendText(e: React.FormEvent) { e.preventDefault(); const b = msg.trim(); if (!b) return; setMsg(''); await post({ body: b }); }
  async function sendFiles(list: FileList | null) {
    if (!list?.length) return; const files = Array.from(list).slice(0, 15); setBusy(true);
    for (const f of files) { if (f.size > 10 * 1024 * 1024) { await alertDialog(`« ${f.name} » dépasse 10 Mo : fichier ignoré.`, { tone: 'error' }); continue; } const rel = (f as File & { webkitRelativePath?: string }).webkitRelativePath || f.name; await post({ body: '', file: { name: rel.replace(/\//g, ' / '), data: await fileToBase64(f) } }); }
    setBusy(false);
  }
  async function dl(c: Chat) { try { const r = await fetchBlob(`/api/rooms/${code}/file/${c.id}`); downloadBlob(r.blob, c.attachment_name || 'fichier'); } catch (e) { await alertDialog(e instanceof Error ? e.message : 'Téléchargement impossible.', { tone: 'error' }); } }
  return <><div className="room-chat" ref={box}>{chat.map(c => <div key={c.id} className={`${c.user_id === me ? 'mine' : ''} ${c.to_user && c.user_id !== me ? 'priv' : ''}`} onClick={() => { if (c.to_user && c.user_id !== me) setTo(c.user_id); }} title={c.to_user && c.user_id !== me ? 'Cliquer pour répondre en privé' : undefined}><b data-no-i18n>{c.name}{c.to_user ? <em> {c.user_id === me ? `→ ${c.to_name}` : '(privé : cliquez pour répondre)'}</em> : null}</b>
      {c.attachment_name && <button className="room-file" onClick={() => void dl(c)}><Download size={13} /> <span data-no-i18n>{c.attachment_name}</span><small>{c.attachment_size ? bytes(c.attachment_size) : ''}</small></button>}{c.body && <p data-no-i18n>{c.body}</p>}</div>)}{!chat.length && <p className="room-note">Aucun message.</p>}</div>
    <form onSubmit={sendText}><select value={to} onChange={e => setTo(Number(e.target.value))} aria-label="Destinataire" data-no-i18n><option value={0}>Tout le monde</option>{people.map(p => <option key={p.id} value={p.id}>Privé : {p.name}</option>)}</select>
      {to > 0 && <small className="room-note"><Lock size={11} /> Seul {people.find(p => p.id === to)?.name} verra ce message.</small>}
      <div className="room-send"><input value={msg} onChange={e => setMsg(e.target.value)} placeholder={to ? 'Message privé…' : 'Message à tous…'} maxLength={1000} aria-label="Message" />
        <label className="x-icon" aria-label="Envoyer des fichiers" title="Fichiers"><Paperclip size={17} /><input type="file" multiple hidden onChange={e => { void sendFiles(e.target.files); e.target.value = ''; }} /></label>
        <label className="x-icon" aria-label="Envoyer un dossier" title="Dossier"><FolderUp size={17} /><input type="file" hidden {...({ webkitdirectory: '', directory: '' } as object)} multiple onChange={e => { void sendFiles(e.target.files); e.target.value = ''; }} /></label>
        <button className="x-btn primary sm" disabled={busy}>Envoyer</button></div></form></>;
}

function RoomSettings({ prefs, onChange, onClose }: { prefs: Prefs; onChange: (p: Prefs) => void; onClose: () => void }) {
  const [devs, setDevs] = useState<MediaDeviceInfo[]>([]); useEffect(() => { navigator.mediaDevices?.enumerateDevices().then(setDevs).catch(() => undefined); }, []);
  const opts = (kind: MediaDeviceKind) => devs.filter(d => d.kind === kind).map(d => <option key={d.deviceId} value={d.deviceId}>{d.label || `Appareil ${d.deviceId.slice(0, 5)}`}</option>);
  const set = (p: Partial<Prefs>) => onChange({ ...prefs, ...p });
  return <Modal title="Paramètres de la réunion" onClose={onClose} wide><div className="x-form cols">
    <label className="x-field">Microphone<select value={prefs.mic} onChange={e => set({ mic: e.target.value })} data-no-i18n><option value="">Par défaut</option>{opts('audioinput')}</select></label>
    <label className="x-field">Caméra<select value={prefs.cam} onChange={e => set({ cam: e.target.value })} data-no-i18n><option value="">Par défaut</option>{opts('videoinput')}</select></label>
    <label className="x-field">Haut-parleur<select value={prefs.speaker} onChange={e => set({ speaker: e.target.value })} data-no-i18n><option value="">Par défaut</option>{opts('audiooutput')}</select><small>Non pris en charge par tous les navigateurs.</small></label>
    <label className="x-field">Disposition<select value={prefs.layout} onChange={e => set({ layout: e.target.value as Prefs['layout'] })}><option value="grid">Grille</option><option value="speaker">Orateur (grand plan + vignettes)</option></select></label>
    <label className="x-field">Cadrage des vidéos<select value={prefs.fit} onChange={e => set({ fit: e.target.value as Prefs['fit'] })}><option value="cover">Remplir la vignette</option><option value="contain">Image entière</option></select></label>
    <label className="x-field">Qualité vidéo<select value={prefs.hd ? 'hd' : 'sd'} onChange={e => set({ hd: e.target.value === 'hd' })}><option value="hd">Haute définition (720p)</option><option value="sd">Économie de données (360p)</option></select></label></div>
    <div className="x-list" style={{ marginTop: 12 }}>
      {([['mirror', 'Effet miroir sur ma vidéo', 'Votre aperçu est inversé comme un miroir (les autres vous voient normalement).'], ['names', 'Afficher les noms sur les vignettes', ''], ['echo', 'Annulation d’écho', 'Réduit l’écho si vous n’utilisez pas de casque.'], ['noise', 'Suppression du bruit de fond', ''], ['sounds', 'Sons de la réunion', 'Signal quand quelqu’un arrive ou écrit.'], ['autoMute', 'Micro coupé à l’entrée', ''], ['autoCamOff', 'Caméra coupée à l’entrée', '']] as const).map(([k, l, d]) =>
        <div className="x-row" key={k}><div className="grow"><b>{l}</b>{d && <small>{d}</small>}</div><Toggle checked={!!prefs[k]} label={l} onChange={v => set({ [k]: v } as Partial<Prefs>)} /></div>)}</div></Modal>;
}
