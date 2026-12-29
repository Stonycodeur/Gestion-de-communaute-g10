/** Sonneries de notification générées par l'appareil (Web Audio) : aucun fichier audio à charger. */
export const TONES: [string, string][] = [['chime', 'Carillon'], ['bell', 'Cloche'], ['pop', 'Bulle'], ['digital', 'Numérique'], ['soft', 'Douce'], ['alert', 'Alerte'], ['none', 'Silence']];
let ctx: AudioContext | null = null;
const SEQ: Record<string, [number, number, number, OscillatorType][]> = {
  chime: [[880, 0, .22, 'sine'], [1318, .16, .35, 'sine']], bell: [[660, 0, .6, 'triangle'], [1320, 0, .5, 'sine']], pop: [[520, 0, .08, 'square'], [780, .07, .1, 'square']],
  digital: [[1046, 0, .09, 'square'], [1046, .13, .09, 'square'], [1568, .26, .16, 'square']], soft: [[392, 0, .35, 'sine'], [523, .2, .45, 'sine']], alert: [[740, 0, .16, 'sawtooth'], [554, .18, .16, 'sawtooth'], [740, .36, .2, 'sawtooth']],
};
/** Joue la sonnerie choisie (volume 0-100). Silencieuse si le navigateur bloque l'audio avant une interaction. */
export function playTone(name: string, volume = 70) {
  if (name === 'custom') { void playCustomTone(volume); return; }
  if (name === 'none' || volume <= 0 || !SEQ[name]) return;
  try {
    const AC = window.AudioContext || (window as any).webkitAudioContext; if (!AC) return; ctx = ctx || new AC(); if (ctx.state === 'suspended') void ctx.resume();
    const t0 = ctx.currentTime; const master = ctx.createGain(); master.gain.value = Math.min(1, volume / 100) * 0.35; master.connect(ctx.destination);
    for (const [f, start, dur, type] of SEQ[name]) { const o = ctx.createOscillator(); const g = ctx.createGain(); o.type = type; o.frequency.value = f; g.gain.setValueAtTime(0.0001, t0 + start); g.gain.exponentialRampToValueAtTime(1, t0 + start + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t0 + start + dur); o.connect(g); g.connect(master); o.start(t0 + start); o.stop(t0 + start + dur + 0.05); }
  } catch { /* audio indisponible */ }
}

/* ---- Sonnerie personnalisée : fichier audio choisi sur l'appareil (7 Mo max), conservé dans IndexedDB ---- */
const DB = 'g10_sound'; const STORE = 'kv';
const idb = (): Promise<IDBDatabase> => new Promise((res, rej) => { const r = indexedDB.open(DB, 1); r.onupgradeneeded = () => r.result.createObjectStore(STORE); r.onsuccess = () => res(r.result); r.onerror = () => rej(r.error); });
export async function getCustomTone(): Promise<{ blob: Blob; name: string } | null> { try { const db = await idb(); return await new Promise(res => { const q = db.transaction(STORE).objectStore(STORE).get('custom'); q.onsuccess = () => res(q.result || null); q.onerror = () => res(null); }); } catch { return null; } }
export async function setCustomTone(file: File): Promise<void> { const db = await idb(); await new Promise<void>((res, rej) => { const q = db.transaction(STORE, 'readwrite').objectStore(STORE).put({ blob: file, name: file.name }, 'custom'); q.onsuccess = () => res(); q.onerror = () => rej(q.error); }); }
export async function clearCustomTone(): Promise<void> { try { const db = await idb(); await new Promise<void>(res => { const q = db.transaction(STORE, 'readwrite').objectStore(STORE).delete('custom'); q.onsuccess = () => res(); q.onerror = () => res(); }); } catch { /* ignoré */ } }
export async function playCustomTone(volume = 70) { const c = await getCustomTone(); if (!c) return; try { const a = new Audio(URL.createObjectURL(c.blob)); a.volume = Math.min(1, volume / 100); await a.play(); } catch { /* lecture bloquée */ } }
