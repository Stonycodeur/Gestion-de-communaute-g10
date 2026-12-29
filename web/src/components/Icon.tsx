import { Briefcase, BookOpen, Globe2, GraduationCap, Handshake, HandHeart, Heart, Landmark, Laugh, MessageCircle, Music2, PartyPopper, Plane, Sprout, ThumbsUp, Trophy, Users, Utensils, Frown, Star, ShieldCheck, Diamond, CircleDot, type LucideIcon } from 'lucide-react';

/** Jeu d'icônes professionnel (SVG) utilisé à la place des émojis : icônes de groupes, réactions, symboles de cartes. */
export const GROUP_ICONS: Record<string, LucideIcon> = { globe: Globe2, users: Users, handshake: Handshake, book: BookOpen, graduation: GraduationCap, briefcase: Briefcase, trophy: Trophy, music: Music2, food: Utensils, travel: Plane, message: MessageCircle, landmark: Landmark, growth: Sprout };
export const REACTIONS: Record<string, { Icon: LucideIcon; label: string }> = { like: { Icon: ThumbsUp, label: 'J’aime' }, love: { Icon: Heart, label: 'J’adore' }, laugh: { Icon: Laugh, label: 'Drôle' }, wow: { Icon: PartyPopper, label: 'Bravo' }, sad: { Icon: Frown, label: 'Triste' }, thanks: { Icon: HandHeart, label: 'Merci' } };
export const SYMBOLS: Record<string, LucideIcon> = { star: Star, shield: ShieldCheck, diamond: Diamond, dot: CircleDot, heart: Heart, globe: Globe2 };
export const LEGACY_REACTION: Record<string, string> = { '👍': 'like', '❤️': 'love', '😂': 'laugh', '😮': 'wow', '😢': 'sad', '🙏': 'thanks' };

export function GroupGlyph({ name, size = 20 }: { name?: string | null; size?: number }) {
  const I = name ? GROUP_ICONS[name] : undefined; return I ? <I size={size} strokeWidth={2.1} aria-hidden="true" /> : null;
}
export function ReactionGlyph({ k, size = 15 }: { k: string; size?: number }) {
  const r = REACTIONS[LEGACY_REACTION[k] || k]; if (!r) return <span>{k}</span>; const I = r.Icon; return <I size={size} aria-label={r.label} />;
}
