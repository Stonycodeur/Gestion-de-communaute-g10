import { useEffect, useState } from 'react';
import { Globe2 } from 'lucide-react';
import { API, assetUrl } from './api';

export type Brand = { name: string; logo: string; favicon: string; primary: string; ios: string; android: string; web: string };
const EMPTY: Brand = { name: '', logo: '', favicon: '', primary: '', ios: '', android: '', web: '' };
let cache: Brand | null = null; const listeners = new Set<(b: Brand) => void>();
/** Identité de la communauté (nom, logo) réglée par l'administration. */
export async function loadBrand(): Promise<Brand> {
  try { const r = await fetch(`${API}/api/public/status`); const d = await r.json(); const s = d.settings || {};
    cache = { name: s.community_name || s.site_title || '', logo: s.logo_path || '', favicon: s.favicon_path || '', primary: s.brand_primary || '', ios: s.ios_app_url || '', android: s.android_app_url || '', web: s.mobile_app_url || '' }; } catch { cache = cache || EMPTY; }
  listeners.forEach(l => l(cache!)); return cache!;
}
export const refreshBrand = () => void loadBrand();
export function useBrand(): Brand { const [b, setB] = useState<Brand>(cache || EMPTY); useEffect(() => { listeners.add(setB); if (!cache) void loadBrand(); else setB(cache); return () => { listeners.delete(setB); }; }, []); return b; }
/** Logo + nom de la communauté pour la barre latérale (jamais écrits en dur). */
export function BrandMark() {
  const b = useBrand(); const img = b.logo || b.favicon; const name = b.name || 'Communauté';
  return <><span className="brand-mark">{img ? <img src={assetUrl(img)} alt="" /> : <Globe2 size={18} />}</span><span className="brand-name" data-no-i18n title={name}>{name}</span></>;
}
