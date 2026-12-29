import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { API, getToken } from './api';
import en from '../i18n/en.json';
import { setUiLocale, setCommunityTimezone } from '../components/ui';

export type Lang = { code: string; name: string; native_name: string | null; direction: 'ltr' | 'rtl'; is_default: number };
const BUILTIN: Record<string, Record<string, string>> = { en };
const PATTERNS: [RegExp, Record<string, string>][] = [
  [/^(\d+) participant\(s\)$/, { en: '$1 participant(s)' }], [/^(\d+) non lues?$/, { en: '$1 unread' }], [/^(\d+) inscrit\(s\)$/, { en: '$1 registered' }], [/^(\d+) invités? · (\d+) présents?$/, { en: '$1 invited · $2 present' }],
  [/^(\d+) documents? disponibles?$/, { en: '$1 document(s) available' }], [/^Il y a (\d+) min$/, { en: '$1 min ago' }], [/^Il y a (\d+) h$/, { en: '$1 h ago' }], [/^Il y a (\d+) j$/, { en: '$1 d ago' }], [/^(\d+) jour\(s\) restant\(s\)$/, { en: '$1 day(s) left' }],
  [/^À l’instant$/, { en: 'Just now' }], [/^(\d+) résultats?$/, { en: '$1 result(s)' }],
];
/** Textes d'origine (français) conservés entre deux changements de langue pour pouvoir revenir en arrière. */
const textOrig = new WeakMap<Text, string>(), textSet = new WeakMap<Text, string>(); const attrOrig = new WeakMap<Element, Record<string, [string, string]>>();
const SKIP_TAGS = new Set(['SCRIPT', 'STYLE', 'TEXTAREA', 'CODE', 'PRE', 'NOSCRIPT']); const ATTRS = ['placeholder', 'aria-label', 'title', 'alt'];

type Ctx = { lang: string; languages: Lang[]; dir: 'ltr' | 'rtl'; setLang: (code: string) => Promise<void>; t: (s: string) => string; reload: () => Promise<void> };
const I18nContext = createContext<Ctx>({ lang: 'fr', languages: [], dir: 'ltr', setLang: async () => undefined, t: s => s, reload: async () => undefined });
export const useI18n = () => useContext(I18nContext);
const LOCALES: Record<string, string> = { fr: 'fr-FR', en: 'en-GB', ar: 'ar', es: 'es-ES', pt: 'pt-PT', de: 'de-DE', it: 'it-IT', 'pt-br': 'pt-BR' };

export function I18nProvider({ children }: { children: ReactNode }) {
  const [lang, setLangState] = useState(() => localStorage.getItem('g10_lang') || ''); const [languages, setLanguages] = useState<Lang[]>([]); const [dict, setDict] = useState<Record<string, string>>({});
  const dictRef = useRef(dict); dictRef.current = dict; const langRef = useRef(lang); langRef.current = lang;
  const load = useCallback(async (code: string) => {
    try { const r = await fetch(`${API}/api/public/i18n?lang=${encodeURIComponent(code)}`); const d = await r.json();
      setLanguages(d.languages || []); const active = d.lang || d.default || 'fr'; setLangState(active); setDict({ ...(BUILTIN[active] || {}), ...(d.dict || {}) }); setUiLocale(LOCALES[active] || active); setCommunityTimezone(d.community_timezone);
      const L = (d.languages || []).find((x: Lang) => x.code === active); document.documentElement.lang = active; document.documentElement.dir = L?.direction === 'rtl' ? 'rtl' : 'ltr';
    } catch { setDict(BUILTIN[code] || {}); }
  }, []);
  useEffect(() => { void load(localStorage.getItem('g10_lang') || ''); }, [load]);
  const setLang = useCallback(async (code: string) => {
    localStorage.setItem('g10_lang', code); await load(code);
    if (getToken()) fetch(`${API}/api/me/settings`, { method: 'PUT', headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${getToken()}` }, body: JSON.stringify({ settings: { language: code } }) }).catch(() => undefined);
  }, [load]);

  /* ---- Traduction du DOM : textes et attributs, instantanée, sans rechargement ---- */
  const t = useCallback((s: string) => translate(s, langRef.current, dictRef.current), []);
  useEffect(() => {
    const ok = (el: Element | null) => !!el && !SKIP_TAGS.has(el.tagName) && !el.closest('[data-no-i18n]');
    const doText = (n: Text) => { if (!ok(n.parentElement)) return; const cur = n.data; let base: string; if (textSet.has(n) && textSet.get(n) === cur) base = textOrig.get(n)!; else { base = cur; textOrig.set(n, cur); textSet.delete(n); }
      const tr = translate(base, lang, dict); if (tr !== cur) { n.data = tr; textSet.set(n, tr); } };
    const doEl = (el: Element) => { if (!ok(el)) return; const rec = attrOrig.get(el) || {}; for (const a of ATTRS) { const cur = el.getAttribute(a); if (cur === null) continue; let base = cur; if (rec[a] && rec[a][1] === cur) base = rec[a][0]; const tr = translate(base, lang, dict); rec[a] = [base, tr]; if (tr !== cur) el.setAttribute(a, tr); } attrOrig.set(el, rec); };
    const walk = (root: Node) => { if (root.nodeType === 3) { doText(root as Text); return; } if (root.nodeType !== 1) return; const el = root as Element; if (!ok(el)) return; doEl(el);
      const tw = document.createTreeWalker(el, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT); let n: Node | null = tw.nextNode(); while (n) { if (n.nodeType === 3) doText(n as Text); else doEl(n as Element); n = tw.nextNode(); } };
    walk(document.body); let queue: Node[] = []; let raf = 0;
    const flush = () => { raf = 0; const q = queue; queue = []; q.forEach(walk); };
    const mo = new MutationObserver(ms => { for (const m of ms) { if (m.type === 'childList') m.addedNodes.forEach(x => queue.push(x)); else queue.push(m.target); } if (!raf) raf = requestAnimationFrame(flush); });
    mo.observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS });
    return () => { mo.disconnect(); if (raf) cancelAnimationFrame(raf); };
  }, [lang, dict]);

  const dir = languages.find(l => l.code === lang)?.direction === 'rtl' ? 'rtl' : 'ltr';
  const value = useMemo<Ctx>(() => ({ lang: lang || 'fr', languages, dir, setLang, t, reload: () => load(lang || '') }), [lang, languages, dir, setLang, t, load]);
  return <I18nContext.Provider value={value}>{children}</I18nContext.Provider>;
}

function translate(base: string, lang: string, dict: Record<string, string>): string {
  if (!lang || lang === 'fr') return base; const m = /^(\s*)([\s\S]*?)(\s*)$/.exec(base); if (!m || !m[2]) return base; const core = m[2].replace(/\s+/g, ' ');
  let tr = dict[core]; if (tr === undefined) { for (const [re, map] of PATTERNS) { const r = re.exec(core); if (r && map[lang]) { tr = map[lang].replace(/\$(\d)/g, (_, i) => r[Number(i)] ?? ''); break; } } }
  return tr === undefined ? base : m[1] + tr + m[3];
}

/** Sélecteur de langue (pages publiques et en-tête). */
export function LanguageSwitcher({ compact }: { compact?: boolean }) {
  const { lang, languages, setLang } = useI18n(); if (languages.length < 2) return null;
  return <select className={`lang-switch ${compact ? 'compact' : ''}`} data-no-i18n value={lang} onChange={e => void setLang(e.target.value)} aria-label="Langue">{languages.map(l => <option key={l.code} value={l.code}>{l.native_name || l.name}</option>)}</select>;
}
