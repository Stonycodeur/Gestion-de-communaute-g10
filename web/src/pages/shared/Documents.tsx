import { confirmDialog } from '../../lib/dialog';
import { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { Download, Eye, FileText, Send, Share2, Trash2 } from 'lucide-react';
import { openFile } from '../../components/FileViewer';
import DataActions from '../../components/DataActions';
import { downloadBlob, fetchBlob, shareBlob } from '../../lib/files';
import { Modal } from '../../components/ui';
import { API, apiFetch, authHeaders, fileToBase64 } from '../../lib/api';

type Doc = { id: number; title: string; category: string | null; visibility: string; created_at: string; uploaded_by_name: string | null };
const VIS: Record<string, string> = { public: 'Public', members: 'Membres', private: 'Administrateurs' };

export default function DocumentsModule({ admin }: { admin: boolean }) {
  const [docs, setDocs] = useState<Doc[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(''); const [notice, setNotice] = useState(''); const [busy, setBusy] = useState(false);
  const [form, setForm] = useState({ title: '', category: '', visibility: 'members' });
  const [file, setFile] = useState<File | null>(null);
  const loc = useLocation(); const [term, setTerm] = useState(() => new URLSearchParams(window.location.search).get('q') || '');
  useEffect(() => { const q = new URLSearchParams(loc.search).get('q'); if (q !== null) setTerm(q); }, [loc.search]);

  async function load() {
    try { setDocs((await apiFetch<{ documents: Doc[] }>('/api/documents')).documents); setError(''); }
    catch (e) { setError(e instanceof Error ? e.message : 'Chargement impossible.'); }
    finally { setLoading(false); }
  }
  useEffect(() => { void load(); }, []);

  async function upload(e: React.FormEvent) {
    e.preventDefault(); setError(''); setNotice('');
    if (!file) { setError('Sélectionnez un fichier.'); return; }
    if (file.size > 10 * 1024 * 1024) { setError('Le fichier dépasse 10 Mo.'); return; }
    setBusy(true);
    try {
      const d = await apiFetch<{ message: string }>('/api/admin/documents', { method: 'POST', body: { ...form, mime: file.type, file: await fileToBase64(file) } });
      setNotice(d.message); setForm({ title: '', category: '', visibility: 'members' }); setFile(null); (e.target as HTMLFormElement).reset(); await load();
    } catch (err) { setError(err instanceof Error ? err.message : 'Envoi impossible.'); } finally { setBusy(false); }
  }
  async function remove(d: Doc) {
    if (!await confirmDialog(`Supprimer « ${d.title} » ?`)) return;
    try { const r = await apiFetch<{ message: string }>(`/api/admin/documents/${d.id}`, { method: 'DELETE' }); setNotice(r.message); await load(); }
    catch (err) { setError(err instanceof Error ? err.message : 'Suppression impossible.'); }
  }
  const urlOf = (d: Doc) => `/api/documents/${d.id}/download`;
  async function download(d: Doc) { try { const f = await fetchBlob(urlOf(d)); downloadBlob(f.blob, f.name !== 'fichier' ? f.name : d.title); } catch (err) { setError(err instanceof Error ? err.message : 'Téléchargement impossible.'); } }
  async function share(d: Doc) { try { const f = await fetchBlob(urlOf(d)); const r = await shareBlob(f.blob, f.name, d.title); if (r === 'unsupported') { downloadBlob(f.blob, f.name); setNotice('Partage direct indisponible : le fichier a été téléchargé pour que vous puissiez le transmettre.'); } } catch (err) { setError(err instanceof Error ? err.message : 'Partage impossible.'); } }
  const [fwd, setFwd] = useState<Doc | null>(null); const [chats, setChats] = useState<{ id: number; name: string }[]>([]);
  async function forward(d: Doc) { setFwd(d); try { setChats((await apiFetch<{ chats: any[] }>('/api/chats')).chats.filter(c => !c.is_frozen)); } catch (e) { setError(e instanceof Error ? e.message : 'Chargement impossible.'); } }
  async function sendTo(c: { id: number; name: string }) { if (!fwd) return; try { await apiFetch(`/api/chats/${c.id}/messages`, { method: 'POST', body: { body: '', document_id: fwd.id } }); setNotice(`Document envoyé dans « ${c.name} ».`); setFwd(null); } catch (e) { setError(e instanceof Error ? e.message : 'Envoi impossible.'); setFwd(null); } }

  return <div className="members-module">
    {admin && <div className="panel"><div className="panel-heading"><div><h3>Publier un document</h3><p>PDF, JPG, PNG, DOCX ou XLSX - 10 Mo maximum</p></div></div>
      <form className="profile-form" onSubmit={upload}>
        <label>Titre</label><input value={form.title} onChange={e => setForm({ ...form, title: e.target.value })} required minLength={2} maxLength={190} />
        <label>Catégorie</label><input value={form.category} onChange={e => setForm({ ...form, category: e.target.value })} maxLength={100} placeholder="Statuts, procès-verbaux, guides…" />
        <label>Visibilité</label><select value={form.visibility} onChange={e => setForm({ ...form, visibility: e.target.value })}>
          {Object.entries(VIS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
        <label>Fichier</label><input type="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" onChange={e => setFile(e.target.files?.[0] || null)} required />
        <button className="primary" disabled={busy}>{busy ? 'Envoi…' : 'Publier'}</button>
      </form></div>}
    <div className="panel"><div className="panel-heading"><div><h3>Documents</h3><p>{docs.length} document{docs.length > 1 ? 's' : ''} disponible{docs.length > 1 ? 's' : ''}</p></div><DataActions title="Liste des documents" filename="documents-g10" rows={docs} columns={[{ label: 'Titre', get: d => d.title }, { label: 'Catégorie', get: d => d.category }, { label: 'Visibilité', get: d => VIS[d.visibility] || d.visibility }, { label: 'Publié par', get: d => d.uploaded_by_name }, { label: 'Date', get: d => d.created_at }]} /></div>
      {error && <div className="error">{error}</div>}{notice && <div className="success">{notice}</div>}
      <input className="x-input" style={{ marginBottom: 12 }} placeholder="Filtrer les documents…" value={term} onChange={e => setTerm(e.target.value)} aria-label="Filtrer les documents" />
      {loading ? <p className="empty-state">Chargement…</p> : docs.length === 0 ? <p className="empty-state">Aucun document pour le moment.</p> :
        <div className="branches-list">{docs.filter(d => `${d.title} ${d.category || ''}`.toLowerCase().includes(term.toLowerCase())).map(d => <article className="branch-row" key={d.id}>
          <div><b><FileText size={14} /> {d.title}</b><p>{d.category || 'Sans catégorie'} · {VIS[d.visibility] || d.visibility} · {new Date(d.created_at).toLocaleDateString('fr-FR')}</p></div>
          <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', justifyContent: 'flex-end' }}><button className="secondary" onClick={() => openFile({ url: urlOf(d), title: d.title, onForward: () => void forward(d) })}><Eye size={15} /> Voir</button><button className="secondary" onClick={() => void download(d)}><Download size={15} /> Télécharger</button><button className="secondary" onClick={() => void share(d)} aria-label="Partager"><Share2 size={15} /></button><button className="secondary" onClick={() => void forward(d)} aria-label="Envoyer à une discussion"><Send size={15} /></button>
            {admin && <button className="secondary" onClick={() => void remove(d)} aria-label={`Supprimer ${d.title}`}><Trash2 size={15} /></button>}</div>
        </article>)}</div>}
    </div>
    {fwd && <Modal title={`Envoyer « ${fwd.title} » à…`} onClose={() => setFwd(null)}><div className="ch-people">{chats.length === 0 ? <p className="empty-state">Aucune discussion disponible.</p> : chats.map(c => <button key={c.id} onClick={() => void sendTo(c)}><span><b>{c.name}</b></span><Send size={15} /></button>)}</div></Modal>}</div>;
}
