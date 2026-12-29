import { useCallback, useEffect, useMemo, useState } from 'react';
import { Download, Globe2, Plus, RefreshCw, Save, Star, Trash2, Upload } from 'lucide-react';
import { apiFetch } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { confirmDialog } from '../../lib/dialog';
import { downloadBlob } from '../../lib/files';
import { Alerts, Empty, Modal, PageHead, Tabs, useNotice } from '../../components/ui';
import CountrySelect from '../../components/CountrySelect';
import catalog from '../../i18n/catalog.json';
import en from '../../i18n/en.json';

type L = { id: number; code: string; name: string; native_name: string | null; direction: 'ltr' | 'rtl'; is_active: number; is_default: number; translated: number };
type Entry = { key: string; value: string | null };
const COMMON: [string, string, string, 'ltr' | 'rtl'][] = [['en', 'Anglais', 'English', 'ltr'], ['es', 'Espagnol', 'Español', 'ltr'], ['pt', 'Portugais', 'Português', 'ltr'], ['ar', 'Arabe', 'العربية', 'rtl'], ['de', 'Allemand', 'Deutsch', 'ltr'], ['it', 'Italien', 'Italiano', 'ltr'], ['sw', 'Swahili', 'Kiswahili', 'ltr'], ['wo', 'Wolof', 'Wolof', 'ltr'], ['ln', 'Lingala', 'Lingála', 'ltr'], ['zh', 'Chinois', '中文', 'ltr'], ['ru', 'Russe', 'Русский', 'ltr'], ['tr', 'Turc', 'Türkçe', 'ltr']];

export default function Localization() {
  const n = useNotice(); const { reload } = useI18n(); const [tab, setTab] = useState<'languages' | 'translations' | 'timezones'>('languages');
  const [langs, setLangs] = useState<L[]>([]); const [form, setForm] = useState<Partial<L> | null>(null);
  const load = useCallback(async () => { try { setLangs((await apiFetch<{ languages: L[] }>('/api/admin/languages')).languages); } catch (e) { n.fail(e); } }, []);
  useEffect(() => { void load(); }, [load]);
  const act = async (fn: () => Promise<{ message: string }>) => { try { n.ok((await fn()).message); await load(); await reload(); } catch (e) { n.fail(e); } };
  return <div className="x-page">
    <PageHead title="Langues & fuseaux horaires" sub="Ajoutez des langues : chaque membre choisit la sienne et le site bascule instantanément. Définissez aussi le fuseau horaire de la communauté.">
      <button className="x-btn primary" onClick={() => setForm({ code: '', name: '', native_name: '', direction: 'ltr', is_active: 1 })}><Plus size={16} /> Ajouter une langue</button></PageHead>
    <Alerts error={n.error} notice={n.notice} />
    <Tabs value={tab} onChange={setTab} items={[['languages', 'Langues', langs.length], ['translations', 'Traductions'], ['timezones', 'Fuseaux horaires']]} />
    {tab === 'languages' && <div className="x-card"><div className="x-list">{langs.map(l => <div className="x-row" key={l.id}><Globe2 size={18} />
      <div className="grow"><b data-no-i18n>{l.native_name || l.name} <small style={{ display: 'inline', color: 'var(--muted)' }}>({l.code}{l.direction === 'rtl' ? ' · droite→gauche' : ''})</small> {l.is_default ? <span className="x-badge info">Par défaut</span> : null} {!l.is_active ? <span className="x-badge">Désactivée</span> : null}</b>
        <small>{l.code === 'fr' ? 'Langue source de l’application' : `${l.translated} texte(s) traduit(s) sur ${catalog.length}`}</small></div>
      <div className="acts">{!l.is_default && <button className="x-btn sm" onClick={() => void act(() => apiFetch(`/api/admin/languages/${l.id}`, { method: 'PATCH', body: { make_default: true } }))}><Star size={13} /> Par défaut</button>}
        <button className="x-btn sm" onClick={() => setForm(l)}>Modifier</button>
        {!l.is_default && <button className="x-btn sm danger" aria-label="Supprimer" onClick={async () => { if (await confirmDialog(`Supprimer la langue « ${l.name} » ?`)) void act(() => apiFetch(`/api/admin/languages/${l.id}`, { method: 'DELETE' })); }}><Trash2 size={13} /></button>}</div></div>)}</div></div>}
    {tab === 'translations' && <Translations langs={langs} onSaved={reload} />}
    {tab === 'timezones' && <Timezones />}
    {form && <Modal title={form.id ? 'Modifier la langue' : 'Ajouter une langue'} onClose={() => setForm(null)}><LangForm initial={form} onDone={m => { setForm(null); n.ok(m); void load(); void reload(); }} /></Modal>}
  </div>;
}

function LangForm({ initial, onDone }: { initial: Partial<L>; onDone: (m: string) => void }) {
  const n = useNotice(); const [f, setF] = useState(initial); const [busy, setBusy] = useState(false);
  async function submit(e: React.FormEvent) { e.preventDefault(); setBusy(true); try { const r = await apiFetch<{ message: string }>(f.id ? `/api/admin/languages/${f.id}` : '/api/admin/languages', { method: f.id ? 'PATCH' : 'POST', body: f }); onDone(r.message); } catch (err) { n.fail(err); } finally { setBusy(false); } }
  return <form className="x-form" onSubmit={submit}><Alerts error={n.error} />
    {!f.id && <label className="x-field">Langue courante<select onChange={e => { const c = COMMON.find(x => x[0] === e.target.value); if (c) setF({ ...f, code: c[0], name: c[1], native_name: c[2], direction: c[3] }); }}><option value="">- Choisir dans la liste ou saisir ci-dessous -</option>{COMMON.map(c => <option key={c[0]} value={c[0]}>{c[1]} ({c[2]})</option>)}</select></label>}
    <div className="x-form cols"><label className="x-field">Code (ex. en, es, ar)<input required disabled={!!f.id} value={f.code || ''} maxLength={8} onChange={e => setF({ ...f, code: e.target.value.toLowerCase() })} /></label>
      <label className="x-field">Nom de la langue<input required value={f.name || ''} onChange={e => setF({ ...f, name: e.target.value })} /></label></div>
    <div className="x-form cols"><label className="x-field">Nom affiché aux membres<input value={f.native_name || ''} onChange={e => setF({ ...f, native_name: e.target.value })} placeholder="Ex. English" /></label>
      <label className="x-field">Sens d’écriture<select value={f.direction} onChange={e => setF({ ...f, direction: e.target.value as 'ltr' | 'rtl' })}><option value="ltr">Gauche → droite</option><option value="rtl">Droite → gauche (arabe, hébreu…)</option></select></label></div>
    <label className="x-field row"><span>Langue active (proposée aux membres)</span><input type="checkbox" checked={!!f.is_active} onChange={e => setF({ ...f, is_active: e.target.checked ? 1 : 0 })} style={{ width: 20, height: 20 }} /></label>
    <button className="x-btn primary" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button></form>;
}

function Translations({ langs, onSaved }: { langs: L[]; onSaved: () => Promise<void> }) {
  const n = useNotice(); const targets = langs.filter(l => l.code !== 'fr'); const [code, setCode] = useState(''); const [rows, setRows] = useState<Entry[]>([]); const [edits, setEdits] = useState<Record<string, string>>({});
  const [q, setQ] = useState(''); const [missing, setMissing] = useState(false); const [stats, setStats] = useState({ total: 0, translated: 0 }); const [busy, setBusy] = useState(false);
  useEffect(() => { if (!code && targets[0]) setCode(targets[0].code); }, [targets.length]);
  const load = useCallback(async () => { if (!code) return; try { const d = await apiFetch<{ entries: { key: string; value: string | null }[]; total: number; translated: number }>(`/api/admin/i18n/${code}?q=${encodeURIComponent(q)}${missing ? '&missing=1' : ''}`); setRows(d.entries); setStats({ total: d.total, translated: d.translated }); setEdits({}); } catch (e) { n.fail(e); } }, [code, q, missing]);
  useEffect(() => { const t = window.setTimeout(() => void load(), 250); return () => window.clearTimeout(t); }, [load]);
  const pending = Object.keys(edits).length;
  async function sync() { setBusy(true); try { for (let i = 0; i < catalog.length; i += 500) await apiFetch('/api/admin/i18n/keys', { method: 'POST', body: { keys: (catalog as string[]).slice(i, i + 500) } }); n.ok(`Catalogue synchronisé : ${catalog.length} textes de l’application.`); await load(); } catch (e) { n.fail(e); } finally { setBusy(false); } }
  async function save(entries: { key: string; value: string }[]) { setBusy(true); try { const r = await apiFetch<{ message: string }>(`/api/admin/i18n/${code}`, { method: 'PUT', body: { entries } }); n.ok(r.message); await load(); await onSaved(); } catch (e) { n.fail(e); } finally { setBusy(false); } }
  async function exportJson() { const d = await apiFetch<{ entries: Entry[] }>(`/api/admin/i18n/${code}`); const obj = Object.fromEntries(d.entries.map(e => [e.key, e.value ?? ''])); downloadBlob(new Blob([JSON.stringify(obj, null, 2)], { type: 'application/json' }), `traductions-${code}.json`); }
  function importJson() { const i = document.createElement('input'); i.type = 'file'; i.accept = 'application/json'; i.onchange = async () => { const f = i.files?.[0]; if (!f) return; try { const obj = JSON.parse(await f.text()); await save(Object.entries(obj).filter(([, v]) => typeof v === 'string' && v).map(([key, value]) => ({ key, value: value as string }))); } catch { n.fail(new Error('Fichier JSON invalide.')); } }; i.click(); }
  const pct = stats.total ? Math.round(stats.translated * 100 / stats.total) : 0;
  const builtin = useMemo(() => code === 'en' ? en as Record<string, string> : {}, [code]);
  if (!targets.length) return <div className="x-card"><Empty>Ajoutez d’abord une langue.</Empty></div>;
  return <div className="x-card"><Alerts error={n.error} notice={n.notice} />
    <div className="x-form cols" style={{ marginBottom: 12 }}><label className="x-field">Langue à traduire<select value={code} onChange={e => setCode(e.target.value)}>{targets.map(l => <option key={l.code} value={l.code}>{l.native_name || l.name}</option>)}</select></label>
      <div className="x-field">Avancement<div className="x-bar" style={{ marginTop: 10 }}><i style={{ width: `${pct}%` }} /></div><small>{stats.translated} / {stats.total} ({pct} %)</small></div></div>
    <div className="x-head-actions" style={{ marginBottom: 12 }}>
      <button className="x-btn" disabled={busy} onClick={() => void sync()}><RefreshCw size={15} /> Synchroniser le catalogue</button>
      {code === 'en' && <button className="x-btn" disabled={busy} onClick={() => void save(Object.entries(en).map(([key, value]) => ({ key, value })))}>Charger les traductions intégrées</button>}
      <button className="x-btn" onClick={() => void exportJson()}><Download size={15} /> Exporter (JSON)</button><button className="x-btn" onClick={importJson}><Upload size={15} /> Importer (JSON)</button></div>
    <div className="x-form cols" style={{ marginBottom: 10 }}><div className="x-search"><input value={q} onChange={e => setQ(e.target.value)} placeholder="Filtrer les textes…" aria-label="Filtrer" /></div>
      <label className="x-field row"><span>Seulement les textes non traduits</span><input type="checkbox" checked={missing} onChange={e => setMissing(e.target.checked)} style={{ width: 20, height: 20 }} /></label></div>
    {rows.length === 0 ? <Empty>Aucun texte. Cliquez sur « Synchroniser le catalogue » pour importer les textes de l’application.</Empty> : <div className="x-list" data-no-i18n>{rows.map(r => <div className="x-row" key={r.key} style={{ alignItems: 'flex-start' }}>
      <div className="grow" style={{ flex: '1 1 40%' }}><small style={{ color: 'var(--ink)' }}>{r.key}</small></div>
      <input className="x-input" style={{ flex: '1 1 50%' }} value={edits[r.key] ?? r.value ?? ''} placeholder={builtin[r.key] || 'Traduction…'} onChange={e => setEdits({ ...edits, [r.key]: e.target.value })} aria-label={`Traduction de ${r.key}`} /></div>)}</div>}
    <div className="x-head-actions" style={{ marginTop: 14 }}><button className="x-btn primary" disabled={busy || !pending} onClick={() => void save(Object.entries(edits).map(([key, value]) => ({ key, value })))}><Save size={15} /> Enregistrer ({pending})</button></div></div>;
}

function Timezones() {
  type D = { default: string; enabled: string[]; all: string[]; by_country: { code: string; name: string; zones: string[] }[]; others: string[]; server_time: string };
  const n = useNotice(); const [d, setD] = useState<D | null>(null); const [def, setDef] = useState(''); const [en2, setEn2] = useState<string[]>([]); const [country, setCountry] = useState(''); const [q, setQ] = useState(''); const [extra, setExtra] = useState('');
  useEffect(() => { apiFetch<D>('/api/admin/timezones').then(r => { setD(r); setDef(r.default); setEn2(r.enabled); }).catch(n.fail); }, []);
  if (!d) return <div className="x-card"><Empty>Chargement…</Empty></div>;
  const now = (z: string) => { try { return new Date().toLocaleTimeString([], { timeZone: z, hour: '2-digit', minute: '2-digit' }); } catch { return ''; } };
  const toggle = (z: string) => setEn2(en2.includes(z) ? (z === def ? en2 : en2.filter(x => x !== z)) : [...en2, z]);
  const countries = d.by_country.filter(c => c.name.toLowerCase().includes(q.toLowerCase()) || c.code.toLowerCase() === q.toLowerCase());
  const zones = country === '__others' ? d.others : d.by_country.find(c => c.code === country)?.zones || [];
  function addExtra() { const z = extra.trim(); if (!z) return; if (!d!.all.includes(z)) { n.fail(new Error('Fuseau inconnu. Utilisez le format Continent/Ville (ex. Africa/Abidjan).')); return; } if (!en2.includes(z)) setEn2([...en2, z]); setExtra(''); n.ok(`Fuseau ${z} ajouté à la liste (pensez à enregistrer).`); }
  async function save() { try { const r = await apiFetch<{ message: string }>('/api/admin/timezones', { method: 'PUT', body: { default: def, enabled: en2 } }); n.ok(r.message); } catch (e) { n.fail(e); } }
  return <div className="x-card"><Alerts error={n.error} notice={n.notice} />
    <label className="x-field">Fuseau horaire de la communauté<select value={def} onChange={e => { setDef(e.target.value); if (!en2.includes(e.target.value)) setEn2([...en2, e.target.value]); }} data-no-i18n>{d.all.map(z => <option key={z}>{z}</option>)}</select><small>Heure actuelle : {now(def)}. Toutes les dates saisies (événements, réunions) et les tâches planifiées suivent ce fuseau ; chaque membre voit les dates converties dans le sien.</small></label>
    <h4 style={{ margin: '16px 0 6px', fontSize: 13 }}>Fuseaux proposés aux membres ({en2.length})</h4>
    <div className="x-tables" style={{ marginBottom: 10 }} data-no-i18n>{en2.map(z => <label key={z} className="on"><input type="checkbox" checked onChange={() => toggle(z)} />{z}<em>{now(z)}</em></label>)}</div>
    <h4 style={{ margin: '16px 0 6px', fontSize: 13 }}>Ajouter des fuseaux par pays ({d.by_country.length} pays)</h4>
    <div className="x-form cols"><div className="x-search"><input value={q} onChange={e => setQ(e.target.value)} placeholder="Rechercher un pays…" aria-label="Rechercher un pays" /></div>
      <label className="x-field"><CountrySelect value={country} onChange={setCountry} showDial={false} options={[...d.by_country.map(c => ({ code: c.code, name: `${c.name} (${c.zones.length})` })), { code: "__others", name: "Autres (UTC, océans…)" }]} placeholder="Choisir un pays" /></label></div>
    {country && <div className="x-tables" style={{ marginTop: 10 }} data-no-i18n>{zones.map(z => <label key={z} className={en2.includes(z) ? 'on' : ''}><input type="checkbox" checked={en2.includes(z)} onChange={() => toggle(z)} />{z}<em>{now(z)}</em></label>)}</div>}
    <div className="x-form cols" style={{ marginTop: 14 }}><label className="x-field">Un fuseau manque ? Ajoutez-le (identifiant IANA)<input list="all-zones" value={extra} onChange={e => setExtra(e.target.value)} placeholder="Ex. Africa/Abidjan" data-no-i18n /></label>
      <datalist id="all-zones">{d.all.map(z => <option key={z} value={z} />)}</datalist><div className="x-field"><span>&nbsp;</span><button type="button" className="x-btn" onClick={addExtra}><Plus size={15} /> Ajouter</button></div></div>
    <button className="x-btn primary" style={{ marginTop: 14 }} onClick={() => void save()}><Save size={15} /> Enregistrer</button></div>;
}
