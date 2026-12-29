/** Modèle de données partagé par le studio de conception, la carte du membre et les exports. */
export type CardItem = {
  id: string; key: string; label: string; text?: string;
  x: number; y: number; w: number; h: number;          // en % de la carte
  size: number;                                          // px sur une carte de 1000 px de large
  color: string; imagePath?: string;
  font?: string; weight?: number; italic?: boolean; align?: 'left' | 'center' | 'right';
  bg?: string; bg2?: string; angle?: number;            // fond (dégradé si bg2)
  radius?: number; opacity?: number; rotation?: number; shadow?: boolean;
  borderColor?: string; borderW?: number; fit?: 'contain' | 'cover';
  locked?: boolean; hidden?: boolean; v?: 2;
};

export type CardData = {
  name: string; profession: string; city: string; country: string; branch: string; phone: string;
  membership: string; card_number: string; issued_at: string; expires_at: string; flag: string; avatar_url?: string | null;
};

export const SAMPLE_DATA: CardData = {
  name: 'Amina Ben Salah', profession: 'Ingénieure', city: 'Tunis', country: 'Tunisie', branch: 'G10 Tunisie',
  phone: '+216 20 000 000', membership: 'Membre actif', card_number: 'G10-2026-000123',
  issued_at: '03/11/2026', expires_at: '03/11/2027', flag: 'TN', avatar_url: null,
};

export const FONTS: Record<string, string> = {
  Moderne: "system-ui,-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif",
  Élégante: "Palatino,'Palatino Linotype','Book Antiqua',Georgia,serif",
  Classique: "Georgia,'Times New Roman',serif",
  Arrondie: "'Trebuchet MS','Segoe UI',Verdana,sans-serif",
  Impact: "'Arial Black','Helvetica Neue',Arial,sans-serif",
  Technique: "ui-monospace,Menlo,Consolas,'Courier New',monospace",
};

export const PLACEHOLDERS: [string, string][] = [
  ['{{name}}', 'Nom'], ['{{profession}}', 'Profession'], ['{{city}}', 'Ville'], ['{{country}}', 'Pays'],
  ['{{branch}}', 'Branche'], ['{{phone}}', 'Téléphone'], ['{{membership}}', 'Adhésion'],
  ['{{card_number}}', 'N° carte'], ['{{issued_at}}', 'Délivrée le'], ['{{expires_at}}', 'Expire le'], ['{{flag}}', 'Drapeau'],
];

export const resolveText = (raw: string, d: CardData) => String(raw ?? '')
  .replace(/{{name}}/g, d.name).replace(/{{profession}}/g, d.profession).replace(/{{city}}/g, d.city)
  .replace(/{{country}}/g, d.country).replace(/{{branch}}/g, d.branch).replace(/{{phone}}/g, d.phone)
  .replace(/{{membership}}/g, d.membership).replace(/{{card_number}}/g, d.card_number)
  .replace(/{{issued_at}}/g, d.issued_at).replace(/{{expires_at}}/g, d.expires_at).replace(/{{flag}}/g, d.flag);

type Kind = { key: string; label: string; icon: string; text?: string; w: number; h: number; size: number; group: 'Texte' | 'Données membre' | 'Médias' | 'Formes' };
export const KINDS: Kind[] = [
  { key: 'text', label: 'Texte libre', icon: 'Type', text: 'Votre texte', w: 34, h: 9, size: 30, group: 'Texte' },
  { key: 'title', label: 'Titre', icon: 'Heading', text: 'G10 INTERNATIONAL COMMUNITY', w: 60, h: 10, size: 34, group: 'Texte' },
  { key: 'symbol', label: 'Symbole', icon: 'Star', text: 'star', w: 8, h: 12, size: 44, group: 'Texte' },
  { key: 'name', label: 'Nom du membre', icon: 'UserRound', text: '{{name}}', w: 44, h: 10, size: 42, group: 'Données membre' },
  { key: 'profession', label: 'Profession', icon: 'Briefcase', text: '{{profession}}', w: 40, h: 8, size: 28, group: 'Données membre' },
  { key: 'city', label: 'Ville / pays', icon: 'MapPin', text: '{{city}} · {{country}}', w: 40, h: 8, size: 26, group: 'Données membre' },
  { key: 'branch', label: 'Branche', icon: 'Building2', text: '{{branch}}', w: 36, h: 8, size: 26, group: 'Données membre' },
  { key: 'phone', label: 'Téléphone', icon: 'Phone', text: '{{phone}}', w: 36, h: 7, size: 24, group: 'Données membre' },
  { key: 'membership', label: 'Formule d’adhésion', icon: 'BadgeCheck', text: '{{membership}}', w: 36, h: 8, size: 26, group: 'Données membre' },
  { key: 'card_number', label: 'Numéro de carte', icon: 'Hash', text: '{{card_number}}', w: 34, h: 8, size: 26, group: 'Données membre' },
  { key: 'issued', label: 'Date de délivrance', icon: 'CalendarPlus', text: 'Délivrée le {{issued_at}}', w: 30, h: 6, size: 20, group: 'Données membre' },
  { key: 'expiry', label: 'Date d’expiration', icon: 'CalendarX', text: 'Expire le {{expires_at}}', w: 30, h: 6, size: 20, group: 'Données membre' },
  { key: 'flag', label: 'Drapeau du pays', icon: 'Flag', text: '{{flag}}', w: 9, h: 12, size: 48, group: 'Données membre' },
  { key: 'photo', label: 'Photo du membre', icon: 'Camera', w: 20, h: 40, size: 20, group: 'Médias' },
  { key: 'qr', label: 'QR-code', icon: 'QrCode', w: 15, h: 25, size: 20, group: 'Médias' },
  { key: 'logo', label: 'Logo', icon: 'Hexagon', w: 16, h: 24, size: 20, group: 'Médias' },
  { key: 'image', label: 'Image', icon: 'Image', w: 30, h: 40, size: 20, group: 'Médias' },
  { key: 'rect', label: 'Rectangle', icon: 'Square', w: 30, h: 14, size: 20, group: 'Formes' },
  { key: 'circle', label: 'Cercle', icon: 'Circle', w: 14, h: 23, size: 20, group: 'Formes' },
  { key: 'line', label: 'Ligne', icon: 'Minus', w: 40, h: 0.8, size: 20, group: 'Formes' },
];
export const IMAGE_KEYS = ['image', 'logo', 'photo'];
export const SHAPE_KEYS = ['rect', 'circle', 'line'];
export const NO_TEXT_KEYS = ['qr', 'photo', 'image', 'logo', 'rect', 'circle', 'line', 'background'];

export const uid = () => `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 7)}`;

export function makeItem(key: string, over: Partial<CardItem> = {}): CardItem {
  const k = KINDS.find(x => x.key === key) || KINDS[0];
  const dark = false;
  const base: CardItem = {
    id: uid(), key, label: k.label, text: k.text, x: 8, y: 30, w: k.w, h: k.h, size: k.size, color: dark ? '#ffffff' : '#111827',
    v: 2, weight: ['name', 'title'].includes(key) ? 700 : 400, align: 'left',
  };
  if (key === 'rect' || key === 'circle') { base.bg = '#c7d2fe'; base.radius = key === 'circle' ? 50 : 6; }
  if (key === 'line') { base.bg = '#94a3b8'; }
  if (key === 'photo') { base.radius = 8; base.fit = 'cover'; }
  if (key === 'qr') { base.bg = '#ffffff'; base.radius = 4; }
  if (key === 'flag') { base.bg = '#ffffff33'; base.radius = 25; base.weight = 800; base.align = 'center'; }
  if (key === 'image' || key === 'logo') base.fit = 'contain';
  return { ...base, ...over };
}

export const makeBackground = (bg = '#f8fafc', bg2 = '#e6fffb', angle = 145): CardItem =>
  ({ id: 'background', key: 'background', label: 'Arrière-plan', x: 0, y: 0, w: 100, h: 100, size: 10, color: '#000000', bg, bg2, angle, v: 2, locked: true });

type Tpl = { name: string; build: () => CardItem[] };
const std = (c: string, sub: string): Partial<CardItem>[] => [{ color: c }, { color: sub }];
export const TEMPLATES: Tpl[] = [
  { name: 'Classique clair', build: () => [
    makeBackground('#ffffff', '#e6fffb', 145),
    makeItem('rect', { label: 'Bandeau', x: 0, y: 0, w: 100, h: 18, bg: '#0f766e', radius: 0, locked: false }),
    makeItem('flag', { x: 4, y: 3, w: 9, h: 12 }),
    makeItem('title', { x: 16, y: 4, w: 64, h: 10, color: '#ffffff', size: 32 }),
    makeItem('photo', { x: 5, y: 26, w: 22, h: 46 }),
    makeItem('name', { x: 31, y: 28, w: 50, h: 10, color: '#0f172a', size: 44 }),
    makeItem('profession', { x: 31, y: 40, w: 50, h: 8, color: '#334155' }),
    makeItem('branch', { x: 31, y: 49, w: 50, h: 7, color: '#334155', size: 24 }),
    makeItem('city', { x: 31, y: 57, w: 50, h: 7, color: '#334155', size: 24 }),
    makeItem('membership', { x: 5, y: 80, w: 36, h: 7, color: '#0f766e', weight: 700 }),
    makeItem('card_number', { x: 5, y: 88, w: 40, h: 7, color: '#0f172a', font: 'Technique', size: 24 }),
    makeItem('expiry', { x: 50, y: 90, w: 30, h: 6, color: '#475569', size: 18 }),
    makeItem('qr', { x: 83, y: 62, w: 13, h: 22 }),
  ] },
  { name: 'Nuit indigo', build: () => [
    makeBackground('#172554', '#6366f1', 130),
    makeItem('symbol', { text: 'star', x: 90, y: 5, w: 7, h: 10, color: '#c7d2fe', size: 40 }),
    makeItem('title', { x: 5, y: 6, w: 70, h: 9, color: '#e0e7ff', size: 28, weight: 800 }),
    makeItem('photo', { x: 6, y: 25, w: 20, h: 38, radius: 50, borderColor: '#ffffff', borderW: 3 }),
    makeItem('name', { x: 30, y: 26, w: 60, h: 11, color: '#ffffff', size: 48 }),
    makeItem('profession', { x: 30, y: 39, w: 60, h: 8, color: '#c7d2fe' }),
    makeItem('city', { x: 30, y: 48, w: 60, h: 7, color: '#c7d2fe', size: 24 }),
    makeItem('membership', { x: 6, y: 74, w: 34, h: 8, color: '#a5b4fc', weight: 700 }),
    makeItem('card_number', { x: 6, y: 84, w: 44, h: 8, color: '#ffffff', font: 'Technique', size: 28 }),
    makeItem('qr', { x: 80, y: 66, w: 15, h: 25 }),
  ] },
  { name: 'Émeraude', build: () => [
    makeBackground('#064e3b', '#10b981', 160),
    makeItem('circle', { label: 'Halo', x: 62, y: -30, w: 60, h: 100, bg: '#ffffff', opacity: 0.1 }),
    makeItem('title', { x: 5, y: 7, w: 70, h: 9, color: '#ecfdf5', size: 28 }),
    makeItem('photo', { x: 5, y: 26, w: 22, h: 44 }),
    makeItem('name', { x: 31, y: 30, w: 60, h: 11, color: '#ffffff', size: 46, font: 'Élégante' }),
    makeItem('profession', { x: 31, y: 43, w: 60, h: 8, color: '#a7f3d0' }),
    makeItem('card_number', { x: 5, y: 82, w: 44, h: 8, color: '#ffffff', font: 'Technique', size: 28 }),
    makeItem('expiry', { x: 55, y: 84, w: 25, h: 6, color: '#d1fae5', size: 18 }),
    makeItem('qr', { x: 82, y: 64, w: 14, h: 24 }),
  ] },
  { name: 'Or & noir', build: () => [
    makeBackground('#111827', '#1f2937', 135),
    makeItem('line', { label: 'Filet or', x: 5, y: 20, w: 90, h: 0.6, bg: '#d4af37' }),
    makeItem('title', { x: 5, y: 7, w: 70, h: 9, color: '#d4af37', size: 30, font: 'Élégante' }),
    makeItem('name', { x: 5, y: 34, w: 62, h: 12, color: '#f8fafc', size: 52, font: 'Élégante' }),
    makeItem('profession', { x: 5, y: 48, w: 62, h: 8, color: '#d4af37' }),
    makeItem('branch', { x: 5, y: 58, w: 62, h: 7, color: '#cbd5e1', size: 24 }),
    makeItem('card_number', { x: 5, y: 84, w: 44, h: 8, color: '#f8fafc', font: 'Technique', size: 28 }),
    makeItem('photo', { x: 72, y: 26, w: 22, h: 38, radius: 6, borderColor: '#d4af37', borderW: 3 }),
    makeItem('qr', { x: 80, y: 68, w: 14, h: 23 }),
  ] },
];
void std;

/** Normalise une maquette stockée (ancien ou nouveau format). Garantit un arrière-plan en première position. */
export function normalizeLayout(raw: unknown): CardItem[] {
  if (!Array.isArray(raw)) return [];
  const items: CardItem[] = raw.filter(x => x && typeof x === 'object').map((x: any) => {
    const legacy = x.v !== 2;
    const kind = KINDS.find(k => k.key === x.key);
    return {
      ...x, id: x.id || uid(), label: x.label || kind?.label || x.key, text: x.text ?? kind?.text,
      x: Number(x.x) || 0, y: Number(x.y) || 0, w: Number(x.w) || kind?.w || 20, h: Number(x.h) || kind?.h || 10,
      size: legacy ? Math.round((Number(x.size) || 14) * 1.6) : Number(x.size) || 24, color: x.color || '#111827', v: 2,
    } as CardItem;
  });
  if (!items.some(i => i.key === 'background')) items.unshift(makeBackground());
  return items;
}

export const parseLayout = (json: string | null | undefined): CardItem[] => {
  try { return normalizeLayout(JSON.parse(json || 'null')); } catch { return []; }
};

export const stripIds = (items: CardItem[]) => items.map(i => ({ ...i }));
