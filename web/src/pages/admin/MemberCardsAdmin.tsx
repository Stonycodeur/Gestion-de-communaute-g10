import { confirmDialog } from '../../lib/dialog';
import { useEffect, useMemo, useState } from 'react';
import QRCode from 'qrcode';
import { Ban, Eye, Hash, IdCard, Palette, Pause, Play, Plus, Search, X } from 'lucide-react';
import CardCanvas from '../../components/CardCanvas';
import CardStudio, { type PreviewMember } from '../../components/CardStudio';
import { parseLayout, type CardItem } from '../../lib/cardDesign';
import { layoutFor, toCardData, verifyUrl } from '../../lib/cardData';

type Call = (url: string, method?: string, payload?: any) => Promise<any>;
const STATUS: Record<string, string> = { active: 'Active', suspended: 'Suspendue', revoked: 'Révoquée' };

export default function MemberCardsAdmin({ call }: { call: Call }) {
  const [cards, setCards] = useState<any[]>([]);
  const [members, setMembers] = useState<any[]>([]);
  const [globalLayout, setGlobalLayout] = useState<CardItem[]>([]);
  const [settings, setSettings] = useState<Record<string, string>>({});
  const [userId, setUserId] = useState('');
  const [number, setNumber] = useState('');
  const [query, setQuery] = useState('');
  const [filter, setFilter] = useState('all');
  const [studio, setStudio] = useState<null | { card: any | null }>(null);
  const [preview, setPreview] = useState<any | null>(null);
  const [previewQr, setPreviewQr] = useState('');
  const [editing, setEditing] = useState<{ id: number; value: string } | null>(null);
  const [error, setError] = useState(''); const [notice, setNotice] = useState(''); const [busy, setBusy] = useState(false);

  async function load() {
    try {
      const [c, m, st] = await Promise.all([call('/api/admin/member-cards'), call('/api/admin/members?status=active'), call('/api/admin/settings')]);
      setCards(c.cards || []); setMembers(m.members || []);
      const s: Record<string, string> = {}; (st.settings || []).forEach((x: any) => { s[x.setting_key] = x.setting_value; });
      setSettings(s); setGlobalLayout(parseLayout(s.member_card_layout));
      setError('');
    } catch (e) { setError(e instanceof Error ? e.message : 'Chargement des cartes impossible'); }
  }
  useEffect(() => { void load(); }, []);
  useEffect(() => { if (preview) QRCode.toDataURL(verifyUrl(preview.card_number), { width: 300, margin: 1, errorCorrectionLevel: 'H' }).then(setPreviewQr).catch(() => setPreviewQr('')); }, [preview]);

  const act = async (fn: () => Promise<any>, fallback: string) => {
    setError(''); setNotice(''); setBusy(true);
    try { const d = await fn(); setNotice(d?.message || 'Opération réussie.'); await load(); return true; }
    catch (e) { setError(e instanceof Error ? e.message : fallback); return false; } finally { setBusy(false); }
  };

  const withoutCard = useMemo(() => members.filter(m => !cards.some(c => String(c.user_id) === String(m.id))), [members, cards]);
  const counts = useMemo(() => ({ total: cards.length, active: cards.filter(c => c.status === 'active').length, suspended: cards.filter(c => c.status === 'suspended').length, revoked: cards.filter(c => c.status === 'revoked').length }), [cards]);
  const shown = cards.filter(c => (filter === 'all' || c.status === filter) && `${c.name} ${c.email} ${c.card_number}`.toLowerCase().includes(query.toLowerCase()));
  const previewMembers: PreviewMember[] = cards.slice(0, 50).map(c => ({ label: `${c.name} - ${c.card_number}`, data: toCardData(c) }));

  async function upload(file: File): Promise<string | void> {
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) { setError('Image PNG, JPG ou WEBP de 5 Mo maximum.'); return; }
    const image = await new Promise<string>((res, rej) => { const r = new FileReader(); r.onload = () => res(String(r.result).split(',')[1] || ''); r.onerror = () => rej(new Error('Lecture impossible')); r.readAsDataURL(file); });
    try { const d = await call('/api/admin/member-card-image', 'POST', { image, mime: file.type }); return d.member_card_image_path as string; }
    catch (e) { setError(e instanceof Error ? e.message : 'Téléversement impossible'); }
  }

  async function saveDesign(items: CardItem[]) {
    const card = studio?.card;
    if (card) {
      const bg = items.find(i => i.key === 'background')?.bg || '#f8fafc';
      await call(`/api/admin/member-cards/${card.id}/design`, 'PUT', { layout: items, background_color: /^#[0-9a-fA-F]{6}$/.test(bg) ? bg : '#f8fafc', accent_color: '#0d9488' });
      setNotice(`Maquette individuelle enregistrée pour ${card.name}.`);
    } else {
      await call('/api/admin/settings', 'PATCH', { settings: { member_card_layout: JSON.stringify(items) } });
      setNotice('Maquette générale enregistrée : elle s’applique à toutes les cartes sans maquette individuelle.');
    }
    setStudio(null); await load();
  }

  const individual = (c: any) => parseLayout(c.custom_layout).length > 1;

  return <div className="mc-module">
    <div className="mc-kpis">
      {([['Cartes délivrées', counts.total, IdCard], ['Actives', counts.active, Play], ['Suspendues', counts.suspended, Pause], ['Révoquées', counts.revoked, Ban]] as const).map(([l, v, Ic]) =>
        <div key={l}><Ic size={18} /><b>{v}</b><span>{l}</span></div>)}
    </div>
    {error && <div className="error members-message">{error}</div>}{notice && <div className="success members-message">{notice}</div>}

    <div className="panel"><div className="panel-heading"><div><h3>Maquette de la carte</h3><p>Concevez le visuel commun à tous les membres ; vous pouvez ensuite personnaliser une carte précise.</p></div>
      <button className="primary" onClick={() => setStudio({ card: null })}><Palette size={16} /> Ouvrir le studio de conception</button></div>
      <div className="mc-global-preview"><CardCanvas items={globalLayout.length > 1 ? globalLayout : layoutFor(null, settings)} data={toCardData({ name: 'Amina Ben Salah', profession: 'Ingénieure', city: 'Tunis', country_code: 'TN', branch_name: 'G10 Tunisie', card_number: 'G10-2026-000123', membership_name: 'Membre actif', phone: '+216 20 000 000' })} qr="" /></div>
    </div>

    <div className="panel"><div className="panel-heading"><div><h3>Délivrer une carte</h3><p>{withoutCard.length} membre{withoutCard.length > 1 ? 's' : ''} actif{withoutCard.length > 1 ? 's' : ''} sans carte</p></div></div>
      <form className="mc-issue" onSubmit={e => { e.preventDefault(); void act(async () => { const d = await call('/api/admin/member-cards', 'POST', { user_id: Number(userId), card_number: number.trim() }); setUserId(''); setNumber(''); return d; }, 'Création impossible'); }}>
        <label>Membre<select required value={userId} onChange={e => setUserId(e.target.value)}><option value="">Sélectionner un membre</option>
          {withoutCard.length > 0 && <optgroup label="Sans carte">{withoutCard.map(m => <option key={m.id} value={m.id}>{m.name} - {m.email}</option>)}</optgroup>}
          <optgroup label="Déjà titulaires (régénère la carte)">{members.filter(m => !withoutCard.includes(m)).map(m => <option key={m.id} value={m.id}>{m.name} - {m.email}</option>)}</optgroup></select></label>
        <label>Numéro (facultatif)<input value={number} onChange={e => setNumber(e.target.value)} placeholder="Généré automatiquement" maxLength={80} /></label>
        <button className="primary" disabled={busy || !userId}><Plus size={16} /> Délivrer</button>
      </form></div>

    <div className="panel"><div className="panel-heading"><div><h3>Cartes des membres</h3><p>{shown.length} résultat{shown.length > 1 ? 's' : ''}</p></div></div>
      <div className="mc-toolbar"><div className="mc-search"><Search size={16} /><input value={query} onChange={e => setQuery(e.target.value)} placeholder="Nom, e-mail ou numéro…" /></div>
        <select value={filter} onChange={e => setFilter(e.target.value)}><option value="all">Tous les statuts</option><option value="active">Actives</option><option value="suspended">Suspendues</option><option value="revoked">Révoquées</option></select></div>
      {shown.length === 0 ? <p className="empty-state">Aucune carte ne correspond.</p> : <div className="branches-list">{shown.map(c => <article className="mc-row" key={c.id}>
        <div className="mc-person">{c.avatar_url ? <img src={c.avatar_url} alt="" /> : <span>{String(c.name || 'G').slice(0, 1)}</span>}
          <div><b>{c.name}</b><p>{c.email}</p><p className="mc-num">{c.card_number}</p></div></div>
        <div className="mc-badges"><span className={`mc-status ${c.status}`}>{STATUS[c.status] || c.status}</span>{individual(c) && <span className="mc-status custom">Maquette perso</span>}</div>
        <div className="mc-actions">
          {editing?.id === Number(c.id) ? <form onSubmit={e => { e.preventDefault(); void act(() => call(`/api/admin/member-cards/${c.id}`, 'PATCH', { status: c.status, card_number: editing.value.trim() }), 'Modification impossible').then(() => setEditing(null)); }}>
            <input autoFocus value={editing.value} onChange={e => setEditing({ id: editing.id, value: e.target.value })} maxLength={80} /><button className="primary" disabled={busy || !editing.value.trim()}>OK</button><button type="button" className="secondary" onClick={() => setEditing(null)}><X size={14} /></button></form>
            : <>
              <button className="secondary" onClick={() => setPreview(c)}><Eye size={15} /> Aperçu</button>
              <button className="secondary" onClick={() => setStudio({ card: c })}><Palette size={15} /> Concevoir</button>
              <button className="secondary" onClick={() => setEditing({ id: Number(c.id), value: c.card_number })}><Hash size={15} /> N°</button>
              {c.status === 'revoked' ? <button className="secondary" disabled={busy} onClick={() => void act(() => call(`/api/admin/member-cards/${c.id}`, 'PATCH', { status: 'active' }), 'Modification impossible')}><Play size={15} /> Réactiver</button> : <>
                <button className="secondary" disabled={busy} onClick={() => void act(() => call(`/api/admin/member-cards/${c.id}`, 'PATCH', { status: c.status === 'active' ? 'suspended' : 'active' }), 'Modification impossible')}>{c.status === 'active' ? <><Pause size={15} /> Suspendre</> : <><Play size={15} /> Réactiver</>}</button>
                <button className="secondary danger" disabled={busy} onClick={async () => { if (await confirmDialog(`Révoquer définitivement la carte de ${c.name} ?`)) void act(() => call(`/api/admin/member-cards/${c.id}`, 'PATCH', { status: 'revoked' }), 'Modification impossible'); }}><Ban size={15} /></button></>}
            </>}
        </div></article>)}</div>}
    </div>

    {studio && <CardStudio
      title={studio.card ? `Carte de ${studio.card.name}` : 'Maquette générale des cartes'}
      subtitle={studio.card ? 'Maquette individuelle : prioritaire sur la maquette générale pour ce membre.' : undefined}
      initialLayout={studio.card ? (individual(studio.card) ? parseLayout(studio.card.custom_layout) : globalLayout) : globalLayout}
      previewMembers={studio.card ? [{ label: `${studio.card.name} - ${studio.card.card_number}`, data: toCardData(studio.card) }, ...previewMembers.filter(p => p.label !== `${studio.card.name} - ${studio.card.card_number}`)] : previewMembers}
      onClose={() => setStudio(null)} onSave={saveDesign} onUpload={upload} />}

    {preview && <div className="mc-modal" onMouseDown={e => { if (e.target === e.currentTarget) setPreview(null); }}><div className="mc-modal-box">
      <button className="mc-modal-close" onClick={() => setPreview(null)} aria-label="Fermer"><X size={18} /></button>
      <CardCanvas items={layoutFor(preview, settings)} data={toCardData(preview)} qr={previewQr} />
      <p className="small-note">{preview.name} · {preview.card_number} · {STATUS[preview.status] || preview.status}</p></div></div>}
  </div>;
}
