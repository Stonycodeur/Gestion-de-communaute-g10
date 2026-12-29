import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { apiFetch, getToken } from './api';
import { setFormats } from '../components/ui';

export type UserSettings = {
  theme: 'light' | 'dark' | 'system'; accent: string; density: 'comfortable' | 'compact' | 'airy'; font_size: 'sm' | 'md' | 'lg';
  language: string; timezone: string; start_page: string; date_format: 'auto' | 'dmy' | 'mdy' | 'ymd'; time_format: 'auto' | '24h' | '12h'; week_start: 'auto' | 'mon' | 'sun' | 'sat'; number_format: 'auto' | 'fr' | 'en'; sound: string; volume: number; radius: 'sharp' | 'normal' | 'round'; font_scale: number; sidebar: 'adaptive' | 'icons'; quick_replies: string[]; reduce_motion: boolean; high_contrast: boolean;
  notifications: Record<'system' | 'events' | 'groups' | 'support' | 'community' | 'email', boolean>;
  privacy: { allow_dm: 'everyone' | 'nobody'; show_online: boolean; profile_visibility: 'public' | 'members' | 'private' };
};
export const DEFAULT_SETTINGS: UserSettings = {
  theme: 'system', accent: '#4f53b7', density: 'comfortable', font_size: 'md', language: 'fr', timezone: 'Africa/Tunis', start_page: 'home', date_format: 'auto', time_format: 'auto', week_start: 'auto', number_format: 'auto', sound: 'chime', volume: 70, radius: 'normal', font_scale: 100, sidebar: 'adaptive', quick_replies: [], reduce_motion: false, high_contrast: false,
  notifications: { system: true, events: true, groups: true, support: true, community: true, email: true },
  privacy: { allow_dm: 'everyone', show_online: true, profile_visibility: 'members' },
};
export type Me = { id: number; name: string; email: string; role: string; admin_space?: boolean; must_change_password?: boolean; membership_active: boolean; permissions: string[]; settings?: Partial<UserSettings> };

type Ctx = { me: Me | null; can: (perm: string) => boolean; isSuper: boolean; settings: UserSettings; refresh: () => Promise<void>; applySettings: (s: UserSettings) => void };
const MeContext = createContext<Ctx>({ me: null, can: () => false, isSuper: false, settings: DEFAULT_SETTINGS, refresh: async () => undefined, applySettings: () => undefined });
export const useMe = () => useContext(MeContext);

const merge = (s?: Partial<UserSettings>): UserSettings => ({ ...DEFAULT_SETTINGS, ...(s || {}), notifications: { ...DEFAULT_SETTINGS.notifications, ...(s?.notifications || {}) }, privacy: { ...DEFAULT_SETTINGS.privacy, ...(s?.privacy || {}) } });

/** Applique réellement les préférences : thème, couleur d'accent, densité, taille du texte. */
export function applyAppearance(s: UserSettings) {
  const root = document.documentElement;
  const dark = s.theme === 'dark' || (s.theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
  root.dataset.theme = dark ? 'dark' : 'light';
  localStorage.setItem('g10_theme', dark ? 'dark' : 'light');
  root.style.setProperty('--accent', s.accent);
  root.dataset.density = s.density; root.dataset.font = s.font_size; root.dataset.radius = s.radius || 'normal'; root.dataset.sidebar = s.sidebar || 'adaptive'; root.style.setProperty('--fs', String((s.font_scale || 100) / 100)); root.dataset.motion = s.reduce_motion ? 'reduce' : 'full'; root.dataset.contrast = s.high_contrast ? 'high' : 'normal'; setFormats(s);
  root.lang = s.language;
}

export function MeProvider({ children }: { children: ReactNode }) {
  const [me, setMe] = useState<Me | null>(null);
  const [settings, setSettings] = useState<UserSettings>(DEFAULT_SETTINGS);
  const refresh = useCallback(async () => {
    if (!getToken()) return;
    try { const d = await apiFetch<{ user: Me }>('/api/auth/me'); setMe(d.user); const s = merge(d.user.settings); setSettings(s); applyAppearance(s); } catch { /* session gérée par apiFetch */ }
  }, []);
  useEffect(() => { void refresh(); }, [refresh]);
  useEffect(() => { // thème « système » : suit le réglage de l'appareil en direct
    const mq = window.matchMedia('(prefers-color-scheme: dark)'); const h = () => { if (settings.theme === 'system') applyAppearance(settings); };
    mq.addEventListener('change', h); return () => mq.removeEventListener('change', h);
  }, [settings]);
  const value = useMemo<Ctx>(() => ({
    me, settings, refresh, isSuper: me?.role === 'super_admin',
    can: (perm: string) => !!me && (me.role === 'super_admin' || me.permissions.includes(perm)),
    applySettings: (s: UserSettings) => { setSettings(s); applyAppearance(s); },
  }), [me, settings, refresh]);
  return <MeContext.Provider value={value}>{children}</MeContext.Provider>;
}
