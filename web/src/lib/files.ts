import { API, authHeaders } from './api';

/** Accès aux fichiers protégés (preuves, documents, pièces jointes) : visualiser, télécharger, imprimer, partager. */
export async function fetchBlob(url: string): Promise<{ blob: Blob; name: string }> {
  const r = await fetch(url.startsWith('http') ? url : `${API}${url}`, { headers: authHeaders() });
  if (!r.ok) { let m = 'Fichier indisponible.'; try { m = (await r.json()).message || m; } catch { /* corps non JSON */ } throw new Error(m); }
  const cd = r.headers.get('Content-Disposition') || ''; const name = /filename="?([^";]+)"?/i.exec(cd)?.[1] || 'fichier';
  return { blob: await r.blob(), name };
}
export function downloadBlob(blob: Blob, name: string) { const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name; document.body.appendChild(a); a.click(); a.remove(); window.setTimeout(() => URL.revokeObjectURL(a.href), 4000); }
export function printBlob(blob: Blob) {
  const url = URL.createObjectURL(blob); const f = document.createElement('iframe'); f.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0'; f.src = url; document.body.appendChild(f);
  f.onload = () => { try { f.contentWindow?.focus(); f.contentWindow?.print(); } catch { window.open(url, '_blank'); } window.setTimeout(() => { f.remove(); URL.revokeObjectURL(url); }, 60000); };
}
export async function shareBlob(blob: Blob, name: string, title: string): Promise<'shared' | 'unsupported'> {
  const file = new File([blob], name, { type: blob.type });
  if (navigator.canShare?.({ files: [file] })) { try { await navigator.share({ files: [file], title }); return 'shared'; } catch (e) { if ((e as Error).name === 'AbortError') return 'shared'; } }
  return 'unsupported';
}
export const extOf = (name: string) => (name.split('.').pop() || '').toLowerCase();
