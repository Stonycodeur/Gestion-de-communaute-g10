/**
 * Base de l'API.
 *  - Développement : requêtes relatives (/api) → le serveur Vite les relaie vers PHP (aucun problème de CORS, quelle que soit l'adresse d'accès).
 *  - Production    : VITE_API_URL si renseignée (API sur un autre domaine), sinon le même domaine (reverse proxy / .htaccess).
 */
const env = import.meta.env;
export const API: string = (env.DEV && env.VITE_API_DIRECT !== '1' ? '' : (env.VITE_API_URL || '')).replace(/\/$/, '');

export const getToken = () => localStorage.getItem('g10_token') || '';
export const authHeaders = (): Record<string, string> => ({ Authorization: `Bearer ${getToken()}` });
const OFFLINE = 'Impossible de joindre le serveur G10. Vérifiez votre connexion ; en développement, assurez-vous que l’API PHP est démarrée (npm run dev).';

/** Appel JSON authentifié. Lève une Error avec le message de l'API ; déconnecte si la session a expiré. */
export async function apiFetch<T = any>(url: string, opts: { method?: string; body?: unknown } = {}): Promise<T> {
  let res: Response;
  try {
    res = await fetch(`${API}${url}`, { method: opts.method || 'GET', headers: { 'Content-Type': 'application/json', ...authHeaders() }, body: opts.body === undefined ? undefined : JSON.stringify(opts.body) });
  } catch { throw new Error(OFFLINE); }
  const text = await res.text(); let data: any = {};
  try { data = text ? JSON.parse(text) : {}; } catch { if (res.status >= 500) throw new Error(res.status === 502 || res.status === 504 ? OFFLINE : 'Le serveur a rencontré une erreur. Réessayez dans un instant.'); }
  if (res.status === 401 && getToken()) { localStorage.removeItem('g10_token'); localStorage.removeItem('g10_session'); window.location.assign('/login'); }
  if (!res.ok) throw new Error(data.message || (res.status === 502 || res.status === 504 ? OFFLINE : `Erreur ${res.status}`));
  return data as T;
}

export const fileToBase64 = (file: Blob): Promise<string> =>
  new Promise((resolve, reject) => { const r = new FileReader(); r.onload = () => resolve(String(r.result).split(',')[1] || ''); r.onerror = () => reject(new Error('Lecture du fichier impossible.')); r.readAsDataURL(file); });

/** URL d'un fichier public téléversé (favicon, image de connexion, fond de carte) : toujours servi sous /api/uploads. */
export const assetUrl = (p?: string | null): string => !p ? '' : /^(https?:|data:|blob:)/.test(p) ? p : p.startsWith('/uploads/') ? `${API}/api${p}` : `${API}${p}`;
