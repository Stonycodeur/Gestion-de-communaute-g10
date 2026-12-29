import { useState } from 'react';
import { ImagePlus, Trash2 } from 'lucide-react';
import { apiFetch, assetUrl, fileToBase64 } from '../lib/api';
import { refreshBrand, useBrand } from '../lib/brand';
import { Alerts, useNotice } from './ui';

/** Logo de la communauté : affiché dans la barre latérale de tous les espaces à la place du texte écrit en dur. */
export default function LogoUpload() {
  const b = useBrand(); const n = useNotice(); const [busy, setBusy] = useState(false);
  async function pick(f?: File) { if (!f) return; setBusy(true); n.clear(); try { const r = await apiFetch<{ message: string }>('/api/admin/logo', { method: 'POST', body: { image: await fileToBase64(f) } }); n.ok(r.message); refreshBrand(); } catch (e) { n.fail(e); } finally { setBusy(false); } }
  async function remove() { setBusy(true); try { const r = await apiFetch<{ message: string }>('/api/admin/logo', { method: 'DELETE' }); n.ok(r.message); refreshBrand(); } catch (e) { n.fail(e); } finally { setBusy(false); } }
  return <div className="x-card" style={{ marginBottom: 14 }}><h3>Logo de la communauté</h3><p className="sub">Il remplace l’icône dans la barre latérale ; le nom affiché à côté est le « nom de la communauté » ci-dessous. PNG, JPG ou WEBP, 2 Mo maximum.</p><Alerts error={n.error} notice={n.notice} />
    <div className="logo-up"><span className="logo-prev">{b.logo ? <img src={assetUrl(b.logo)} alt="Logo actuel" /> : <ImagePlus size={22} />}</span>
      <label className="x-btn" style={{ cursor: 'pointer' }}><ImagePlus size={15} /> {busy ? 'Envoi…' : 'Choisir un logo'}<input type="file" hidden accept="image/png,image/jpeg,image/webp" onChange={e => { void pick(e.target.files?.[0]); e.target.value = ''; }} /></label>
      {b.logo && <button className="x-btn danger" onClick={() => void remove()} disabled={busy}><Trash2 size={15} /> Retirer</button>}</div></div>;
}
