/**
 * Test d'intégration « fumée » : monte l'application React (jsdom) contre l'API PHP réellement démarrée
 * et vérifie que chaque écran s'affiche sans erreur. Prérequis : API sur http://127.0.0.1:8000 et comptes de test.
 *   QA_ADMIN=email:motdepasse QA_MEMBER=email:motdepasse npm run test:smoke
 */
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import App from '../src/App';
import { MeProvider } from '../src/lib/me';
import { I18nProvider } from '../src/lib/i18n';
import { DialogHost } from '../src/lib/dialog';
import { FileViewerHost } from '../src/components/FileViewer';

const API = process.env.VITE_API_URL || 'http://127.0.0.1:8000';
const [aEmail, aPass] = (process.env.QA_ADMIN || 'qa@test.dev:TestPassword2026').split(':');
const [mEmail, mPass] = (process.env.QA_MEMBER || 'c@test.dev:Member3Pass2026').split(':');

async function login(email: string, password: string) {
  const r = await fetch(`${API}/api/auth/login`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email, password }) });
  const d = await r.json(); if (!d.token) throw new Error(`Connexion impossible pour ${email}`); return d.token as string;
}
function setSession(token: string, role: 'admin' | 'member') { localStorage.clear(); sessionStorage.clear(); localStorage.setItem('g10_token', token); localStorage.setItem('g10_session', JSON.stringify({ name: 'QA', role, membershipActive: true })); }
function mount(route: string) { return render(<MemoryRouter initialEntries={[route]}><I18nProvider><MeProvider><App /><DialogHost /><FileViewerHost /></MeProvider></I18nProvider></MemoryRouter>); }
const errors: unknown[][] = [];

beforeAll(() => {
  Object.defineProperty(window, 'matchMedia', { writable: true, value: (q: string) => ({ matches: false, media: q, addEventListener: () => undefined, removeEventListener: () => undefined, addListener: () => undefined, removeListener: () => undefined, onchange: null, dispatchEvent: () => false }) });
  class RO { observe() { /* stub */ } unobserve() { /* stub */ } disconnect() { /* stub */ } } (globalThis as any).ResizeObserver = RO;
  window.print = () => undefined; Element.prototype.scrollIntoView = () => undefined; (URL as any).createObjectURL = () => 'blob:x'; (URL as any).revokeObjectURL = () => undefined;
  vi.spyOn(console, 'error').mockImplementation((...a: unknown[]) => { errors.push(a); });
});
afterEach(() => cleanup());

const memberRoutes: [string, RegExp][] = [
  ['/member', /Vue d’ensemble/], ['/member/groups', /Discussions/], ['/member/card', /carte membre/i], ['/member/announcements', /Annonces/], ['/member/calendar', /Calendrier/], ['/member/feed', /Fil communautaire/], ['/member/events', /À venir/], ['/member/meetings', /Réunions/], ['/member/support', /Nouvelle demande/],
  ['/member/settings', /Apparence/], ['/member/documents', /Documents/], ['/member/polls', /Votes/], ['/member/notifications', /Notifications/], ['/member/directory', /Annuaire/], ['/member/academy', /Académie|formation/i], ['/member/profile', /profil/i],
];
const adminRoutes: [string, RegExp][] = [
  ['/admin', /Tableau de bord/], ['/admin/reports', /Nouveaux membres/], ['/admin/roles', /permissions enregistrées/], ['/admin/backups', /Sauvegarder maintenant/], ['/admin/cards', /Maquette de la carte/],
  ['/admin/events', /Créer un événement/], ['/admin/meetings', /Planifier une réunion/], ['/admin/members', /Gestion des membres/], ['/admin/groups', /Discussions/], ['/admin/support', /Toutes les demandes/],
  ['/admin/preferences', /Apparence/], ['/admin/settings', /Paramètres/], ['/admin/moderation', /modération/i], ['/admin/branches', /géographique/i], ['/admin/payments', /paiements/i], ['/admin/polls', /Votes/], ['/admin/documents', /Documents/], ['/admin/audit', /audit/i], ['/admin/card', /carte membre/i], ['/admin/announcements', /Nouvelle annonce/], ['/admin/calendar', /Calendrier/], ['/admin/localization', /Ajouter une langue/], ['/admin/moderation', /File de modération/], ['/admin/feed', /Fil communautaire/],
];

describe('Espace membre', () => {
  beforeAll(async () => { (globalThis as any).__mt = await login(mEmail, mPass); });
  for (const [route, text] of memberRoutes) it(`affiche ${route}`, async () => { setSession((globalThis as any).__mt, 'member'); mount(route); expect((await screen.findAllByText(text, {}, { timeout: 9000 })).length).toBeGreaterThan(0); });
});
describe('Espace administration', () => {
  beforeAll(async () => { (globalThis as any).__at = await login(aEmail, aPass); });
  for (const [route, text] of adminRoutes) it(`affiche ${route}`, async () => { setSession((globalThis as any).__at, 'admin'); mount(route); expect((await screen.findAllByText(text, {}, { timeout: 9000 })).length).toBeGreaterThan(0); });
});
describe('Fonctions transverses', () => {
  it('recherche globale instantanée et navigation sans rechargement', async () => {
    const tk = await login(mEmail, mPass); await fetch(`${API}/api/chats/group`, { method: 'POST', headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${tk}` }, body: JSON.stringify({ title: 'Équipe Tunis', member_ids: [] }) });
    setSession(tk, 'member'); mount('/member');
    const input = await screen.findByLabelText('Recherche globale'); fireEvent.change(input, { target: { value: 'Équipe' } });
    const hit = await screen.findAllByText(/Équipe Tunis/, {}, { timeout: 6000 }); expect(hit.length).toBeGreaterThan(0);
    fireEvent.click(hit[0]); expect((await screen.findAllByText(/participant/, {}, { timeout: 6000 })).length).toBeGreaterThan(0);
  });
  it('tiroir de notifications', async () => {
    setSession(await login(mEmail, mPass), 'member'); mount('/member'); await screen.findByLabelText('Recherche globale'); const bell = await waitFor(() => { const b = document.querySelector('.icon-button.bell'); if (!b) throw new Error('cloche absente'); return b; }); fireEvent.click(bell);
    await waitFor(() => expect(document.querySelector('.nd-panel.open')).not.toBeNull());
  });
  it('studio de cartes : ouverture et éléments par défaut', async () => {
    setSession(await login(aEmail, aPass), 'admin'); mount('/admin/cards'); fireEvent.click(await screen.findByText(/Ouvrir le studio de conception/, {}, { timeout: 9000 }));
    expect((await screen.findAllByText(/Modèles prêts à l’emploi/)).length).toBeGreaterThan(0); expect(document.querySelectorAll('.g10c [data-item]').length).toBeGreaterThan(3);
  });
  it('changement de langue instantané (français → anglais) sans rechargement', async () => {
    setSession(await login(mEmail, mPass), 'member'); mount('/member/settings'); await screen.findAllByText(/Apparence/, {}, { timeout: 9000 });
    const sel = await waitFor(() => { const s = document.querySelector('select.lang-switch') as HTMLSelectElement | null; if (!s) throw new Error('sélecteur absent'); return s; }, { timeout: 9000 });
    fireEvent.change(sel, { target: { value: 'en' } }); expect((await screen.findAllByText(/Appearance|Settings/, {}, { timeout: 9000 })).length).toBeGreaterThan(0);
    fireEvent.change(sel, { target: { value: 'fr' } }); expect((await screen.findAllByText(/Apparence/, {}, { timeout: 9000 })).length).toBeGreaterThan(0);
  });
  it('boîte de dialogue personnalisée (aucune fenêtre native)', async () => {
    const { confirmDialog } = await import('../src/lib/dialog'); setSession(await login(mEmail, mPass), 'member'); mount('/member');
    await screen.findAllByText(/Vue d’ensemble/, {}, { timeout: 9000 }); const p = confirmDialog('Supprimer cet élément ?'); const btn = await screen.findByRole('button', { name: /Confirmer/ }); fireEvent.click(btn); expect(await p).toBe(true);
  });
  it('aucune erreur React critique pendant les parcours', () => { const bad = errors.filter(e => /Error|Warning: (Cannot update|Each child|Invalid)/.test(String(e[0]))); expect(bad.map(b => String(b[0]).slice(0, 160))).toEqual([]); });
});
