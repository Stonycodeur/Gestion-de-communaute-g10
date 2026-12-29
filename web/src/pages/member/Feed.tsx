import { useCallback, useEffect, useState } from 'react';
import { Flag, Heart, MessageCircle, Paperclip, Send, Trash2, X, FileText } from 'lucide-react';
import { apiFetch, fileToBase64 } from '../../lib/api';
import { fetchBlob } from '../../lib/files';
import { openFile } from '../../components/FileViewer';
import { bytes } from '../../components/ui';
import { useMe } from '../../lib/me';
import { alertDialog, confirmDialog, promptDialog } from '../../lib/dialog';
import UserAvatar from '../../components/Avatar';
import { Alerts, Empty, PageHead, fmtDate, useNotice } from '../../components/ui';

type Att = { id: number; name: string; mime: string; size: number };
type Post = { attachments?: Att[]; id: number; author_id: number; author_name: string; body: string; status: string; created_at: string; likes: number; liked: boolean; comments: number; mine: boolean };
type Comment = { id: number; author_id: number; author_name: string; body: string; created_at: string };

export default function Feed() {
  const { me, can } = useMe(); const n = useNotice(); const [posts, setPosts] = useState<Post[]>([]); const [loading, setLoading] = useState(true); const [text, setText] = useState(''); const [busy, setBusy] = useState(false); const [open, setOpen] = useState<number | null>(null); const [files, setFiles] = useState<File[]>([]);
  const load = useCallback(async () => { try { setPosts((await apiFetch<{ posts: Post[] }>('/api/posts')).posts); } catch (e) { n.fail(e); } finally { setLoading(false); } }, []);
  useEffect(() => { void load(); const t = window.setInterval(() => { if (!document.hidden) void load(); }, 30000); return () => window.clearInterval(t); }, [load]);
  async function publish(e: React.FormEvent) { e.preventDefault(); if (!text.trim() && !files.length) return; setBusy(true); try { const attachments = await Promise.all(files.map(async x => ({ name: x.name, data: await fileToBase64(x) }))); const r = await apiFetch<{ message: string }>('/api/posts', { method: 'POST', body: { body: text, attachments } }); setText(''); setFiles([]); n.ok(r.message); await load(); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  async function like(p: Post) { setPosts(ps => ps.map(x => x.id === p.id ? { ...x, liked: !x.liked, likes: x.likes + (x.liked ? -1 : 1) } : x)); await apiFetch(`/api/posts/${p.id}/like`, { method: 'POST' }).catch(() => load()); }
  async function remove(p: Post) { if (!(await confirmDialog('Supprimer cette publication ?', { confirmLabel: 'Supprimer' }))) return; try { await apiFetch(`/api/posts/${p.id}`, { method: 'DELETE' }); await load(); } catch (e) { n.fail(e); } }
  async function report(p: Post) { const reason = await promptDialog('Pourquoi signalez-vous cette publication ?', { title: 'Signaler', placeholder: 'Ex. insulte, spam, arnaque…', confirmLabel: 'Signaler' }); if (!reason || reason.trim().length < 3) return; try { const r = await apiFetch<{ message: string }>('/api/moderation/report', { method: 'POST', body: { entity_type: 'post', entity_id: p.id, reason } }); await alertDialog(r.message, { tone: 'success', title: 'Signalement' }); } catch (e) { n.fail(e); } }
  return <div className="x-page" style={{ maxWidth: 760, margin: '0 auto', width: '100%' }}>
    <PageHead title="Fil communautaire" sub="Partagez des nouvelles, posez une question, échangez avec la communauté. Les contenus sont analysés automatiquement." />
    <Alerts error={n.error} notice={n.notice} />
    <form className="x-card" onSubmit={publish}><div style={{ display: 'flex', gap: 12 }}><UserAvatar id={me?.id} name={me?.name || '?'} size={42} /><textarea className="x-input" rows={3} maxLength={5000} value={text} onChange={e => setText(e.target.value)} placeholder="Quoi de neuf dans la communauté ?" aria-label="Nouvelle publication" style={{ flex: 1 }} /></div>
      {files.length > 0 && <div className="feed-files">{files.map((x, i) => <span key={i} className="x-chip"><FileText size={13} /> <span data-no-i18n>{x.name}</span> <small>{bytes(x.size)}</small><button type="button" aria-label="Retirer" onClick={() => setFiles(files.filter((_, j) => j !== i))}><X size={12} /></button></span>)}</div>}
      <div className="x-head-actions" style={{ justifyContent: 'space-between', marginTop: 10 }}><label className="x-btn" style={{ cursor: 'pointer' }}><Paperclip size={15} /> Joindre<input type="file" multiple hidden accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip" onChange={e => { const l = Array.from(e.target.files || []); const ok = l.filter(x => x.size <= 15 * 1024 * 1024); if (ok.length < l.length) void alertDialog('Un fichier dépasse 15 Mo : il a été ignoré.', { tone: 'error' }); setFiles([...files, ...ok].slice(0, 6)); e.target.value = ''; }} /></label><span style={{ display: 'flex', gap: 10, alignItems: 'center' }}><small style={{ color: 'var(--muted)' }}>{text.length}/5000</small><button className="x-btn primary" disabled={busy || (!text.trim() && !files.length)}><Send size={15} /> Publier</button></span></div></form>
    {loading ? <Empty>Chargement…</Empty> : posts.length === 0 ? <Empty icon={<MessageCircle size={30} />}>Aucune publication. Lancez la conversation !</Empty> : posts.map(p => <article className="x-card" key={p.id} style={p.status === 'pending' ? { opacity: .75, borderStyle: 'dashed' } : undefined}>
      <div style={{ display: 'flex', gap: 12, alignItems: 'center' }}><UserAvatar id={p.author_id} name={p.author_name} size={40} /><div style={{ flex: 1, minWidth: 0 }}><b data-no-i18n>{p.author_name}</b><small style={{ display: 'block', color: 'var(--muted)' }}>{fmtDate(p.created_at)}{p.status === 'pending' ? ' · en attente de validation' : ''}</small></div>
        {(p.mine || can('posts.moderate')) && <button className="x-icon" aria-label="Supprimer" onClick={() => void remove(p)}><Trash2 size={16} /></button>}{!p.mine && <button className="x-icon" aria-label="Signaler" onClick={() => void report(p)}><Flag size={16} /></button>}</div>
      {p.body && <p data-no-i18n style={{ margin: '12px 0', whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', lineHeight: 1.65, fontSize: 14 }}>{p.body}</p>}{(p.attachments || []).length > 0 && <div className="feed-media">{p.attachments!.map(a => <PostMedia key={a.id} a={a} />)}</div>}
      <div style={{ display: 'flex', gap: 8 }}><button className={`x-btn sm ${p.liked ? 'primary' : ''}`} onClick={() => void like(p)} disabled={p.status !== 'published'}><Heart size={14} fill={p.liked ? 'currentColor' : 'none'} /> {p.likes}</button><button className="x-btn sm" onClick={() => setOpen(open === p.id ? null : p.id)} disabled={p.status !== 'published'}><MessageCircle size={14} /> {p.comments}</button></div>
      {open === p.id && <Comments postId={p.id} onCount={() => void load()} />}</article>)}</div>;
}
function Comments({ postId, onCount }: { postId: number; onCount: () => void }) {
  const { me, can } = useMe(); const n = useNotice(); const [list, setList] = useState<Comment[]>([]); const [text, setText] = useState('');
  const load = useCallback(async () => { try { setList((await apiFetch<{ comments: Comment[] }>(`/api/posts/${postId}/comments`)).comments); } catch (e) { n.fail(e); } }, [postId]); useEffect(() => { void load(); }, [load]);
  async function add(e: React.FormEvent) { e.preventDefault(); if (!text.trim()) return; try { const r = await apiFetch<{ message: string }>(`/api/posts/${postId}/comments`, { method: 'POST', body: { body: text } }); setText(''); n.ok(r.message); await load(); onCount(); } catch (err) { n.fail(err); } }
  return <div style={{ marginTop: 12, borderTop: '1px solid var(--border)', paddingTop: 12, display: 'grid', gap: 10 }}><Alerts error={n.error} notice={n.notice} />
    {list.map(c => <div key={c.id} style={{ display: 'flex', gap: 10 }}><UserAvatar id={c.author_id} name={c.author_name} size={30} /><div style={{ background: 'var(--soft)', borderRadius: 12, padding: '8px 12px', flex: 1, minWidth: 0 }}><b style={{ fontSize: 12 }} data-no-i18n>{c.author_name}</b><p data-no-i18n style={{ margin: '2px 0 0', fontSize: 13, overflowWrap: 'anywhere' }}>{c.body}</p></div>
      {(c.author_id === me?.id || can('posts.moderate')) && <button className="x-icon" aria-label="Supprimer le commentaire" onClick={async () => { if (await confirmDialog('Supprimer ce commentaire ?')) { await apiFetch(`/api/comments/${c.id}`, { method: 'DELETE' }).catch(n.fail); await load(); onCount(); } }}><Trash2 size={14} /></button>}</div>)}
    <form onSubmit={add} style={{ display: 'flex', gap: 8 }}><input className="x-input" value={text} maxLength={1500} onChange={e => setText(e.target.value)} placeholder="Écrire un commentaire…" aria-label="Commentaire" /><button className="x-btn primary sm" disabled={!text.trim()}><Send size={14} /></button></form></div>;
}

function PostMedia({ a }: { a: Att }) {
  const [src, setSrc] = useState('');
  useEffect(() => { let alive = true; let u = ''; if (/^(image|video|audio)\//.test(a.mime)) fetchBlob(`/api/posts/attachments/${a.id}`).then(r => { if (alive) { u = URL.createObjectURL(r.blob); setSrc(u); } }).catch(() => undefined); return () => { alive = false; if (u) URL.revokeObjectURL(u); }; }, [a.id]);
  if (a.mime.startsWith('image/')) return src ? <img className="feed-img" src={src} alt={a.name} onClick={() => openFile({ url: `/api/posts/attachments/${a.id}`, title: a.name, name: a.name })} /> : <div className="feed-img ph" />;
  if (a.mime.startsWith('video/')) return src ? <video className="feed-img" src={src} controls preload="metadata" /> : <div className="feed-img ph" />;
  if (a.mime.startsWith('audio/')) return src ? <audio src={src} controls style={{ width: '100%' }} /> : null;
  return <button type="button" className="x-chip feed-file" onClick={() => openFile({ url: `/api/posts/attachments/${a.id}`, title: a.name, name: a.name })}><FileText size={14} /> <span data-no-i18n>{a.name}</span> <small>{bytes(a.size)}</small></button>;
}
