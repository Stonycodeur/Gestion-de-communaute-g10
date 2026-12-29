import { countryList } from './countries';
import { TEMPLATES, parseLayout, type CardData, type CardItem } from './cardDesign';

export const flagEmoji = (iso?: string | null) => (iso && iso.length === 2 ? iso.toUpperCase() : '');  // code pays (ex. TN) affiché dans un badge

export const verifyUrl = (code: string) => `${window.location.origin}/verify/${encodeURIComponent(code)}`;

const fmt = (d?: string | null) => d ? new Date(d.replace(' ', 'T')).toLocaleDateString('fr-FR') : '-';

/** Convertit une ligne renvoyée par l'API (carte membre) en données affichables sur la carte. */
export function toCardData(c: any): CardData {
  const iso = c.country_code || '';
  return {
    name: c.name || '', profession: c.profession || 'Membre', city: c.city || '',
    country: c.country_name || countryList.find(x => x.code === iso)?.name || iso, branch: c.branch_name || '',
    phone: c.phone || '', membership: c.membership_name || 'Membre', card_number: c.card_number || '',
    issued_at: fmt(c.issued_at), expires_at: fmt(c.expires_at), flag: flagEmoji(iso), avatar_url: c.avatar_url || null,
  };
}

/** Maquette applicable à une carte : individuelle > générale > modèle par défaut. */
export function layoutFor(card: any, settings: Record<string, string> = {}): CardItem[] {
  const own = parseLayout(card?.custom_layout); if (own.length > 1) return own;
  const global = parseLayout(settings.member_card_layout); if (global.length > 1) return global;
  return TEMPLATES[0].build();
}
