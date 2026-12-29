import { useEffect, useState } from 'react';
import { API, authHeaders, getToken } from '../lib/api';

const cache = new Map<number, string | null>(); const inflight = new Map<number, Promise<string | null>>(); const listeners = new Set<() => void>();
const COLORS = ['#4f53b7', '#0d9488', '#d97706', '#dc2626', '#9333ea', '#0284c7', '#65a30d', '#db2777'];
/** À appeler après un changement de photo de profil pour rafraîchir tous les avatars affichés. */
export function invalidateAvatar(id?: number) { if (id) cache.delete(id); else cache.clear(); listeners.forEach(l => l()); }
function load(id: number): Promise<string | null> {
  if (cache.has(id)) return Promise.resolve(cache.get(id) ?? null); if (inflight.has(id)) return inflight.get(id)!;
  const p = fetch(`${API}/api/users/${id}/avatar`, { headers: authHeaders() }).then(async r => (r.ok ? URL.createObjectURL(await r.blob()) : null)).catch(() => null).then(u => { cache.set(id, u); inflight.delete(id); return u; });
  inflight.set(id, p); return p;
}
export const initialsOf = (name: string) => { const p = name.trim().split(/\s+/).filter(Boolean); return ((p[0]?.[0] || '?') + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase(); };

/** Photo du membre, ou ses initiales à défaut. */
export default function UserAvatar({ id, name, size = 36, className = '' }: { id?: number; name: string; size?: number; className?: string }) {
  const [src, setSrc] = useState<string | null>(id && cache.has(id) ? cache.get(id)! : null); const [tick, setTick] = useState(0);
  useEffect(() => { const l = () => setTick(t => t + 1); listeners.add(l); return () => { listeners.delete(l); }; }, []);
  useEffect(() => { let alive = true; if (!id || !getToken()) { setSrc(null); return; } void load(id).then(u => alive && setSrc(u)); return () => { alive = false; }; }, [id, tick]);
  return <span className={`uav ${className}`} data-no-i18n style={{ width: size, height: size, fontSize: size * 0.4, background: src ? 'var(--soft)' : COLORS[(id || name.length) % COLORS.length] }} aria-label={name} role="img">
    {src ? <img src={src} alt="" /> : initialsOf(name)}</span>;
}
