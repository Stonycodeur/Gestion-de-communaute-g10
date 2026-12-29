/** Installation de l'application (PWA) : l'invite du navigateur est mémorisée pour être déclenchée depuis le menu du compte. */
let deferred: any = null; const subs = new Set<() => void>();
if (typeof window !== 'undefined') {
  window.addEventListener('beforeinstallprompt', e => { e.preventDefault(); deferred = e; subs.forEach(f => f()); });
  window.addEventListener('appinstalled', () => { deferred = null; subs.forEach(f => f()); });
}
export const canInstall = () => !!deferred;
export const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || (navigator as any).standalone === true;
export const onInstallChange = (f: () => void) => { subs.add(f); return () => { subs.delete(f); }; };
export async function installApp(): Promise<'accepted' | 'dismissed' | 'unavailable'> { if (!deferred) return 'unavailable'; deferred.prompt(); const r = await deferred.userChoice; deferred = null; subs.forEach(f => f()); return r.outcome; }
