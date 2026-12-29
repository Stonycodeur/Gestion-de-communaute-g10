import { confirmDialog } from '../lib/dialog';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import QRCode from 'qrcode';
import { Briefcase, Building2, BadgeCheck, CalendarPlus, CalendarX, Camera, Circle, Flag, Hash, Heading, Hexagon, Minus, MapPin, Phone, QrCode, Square, Star, Type, UserRound, Image as ImgIcon, AlignCenter, AlignLeft, AlignRight, Bold, ChevronDown, ChevronUp, Copy, Eye, EyeOff, Image as ImageIcon, Italic, LayoutTemplate, Layers, Lock, Palette, Redo2, Save, SlidersHorizontal, Trash2, Undo2, Unlock, X, Plus } from 'lucide-react';
import CardCanvas, { type Guide } from './CardCanvas';
import { SYMBOLS } from './Icon';
const TOOL_ICONS: Record<string, any> = { Type, Heading, Star, UserRound, Briefcase, MapPin, Building2, Phone, BadgeCheck, Hash, CalendarPlus, CalendarX, Flag, Camera, QrCode, Hexagon, Image: ImgIcon, Square, Circle, Minus };
import { verifyUrl } from '../lib/cardData';
import { FONTS, IMAGE_KEYS, KINDS, NO_TEXT_KEYS, PLACEHOLDERS, SAMPLE_DATA, SHAPE_KEYS, TEMPLATES, makeBackground, makeItem, normalizeLayout, uid, type CardData, type CardItem } from '../lib/cardDesign';

export type PreviewMember = { label: string; data: CardData };
type Props = {
  title: string; subtitle?: string; initialLayout: unknown;
  previewMembers?: PreviewMember[];
  onClose: () => void; onSave: (items: CardItem[]) => Promise<void>;
  onUpload: (f: File) => Promise<string | void>;
};
type Tab = 'add' | 'layers' | 'props' | 'bg';
const GROUPS = ['Texte', 'Données membre', 'Médias', 'Formes'] as const;

export default function CardStudio({ title, subtitle, initialLayout, previewMembers = [], onClose, onSave, onUpload }: Props) {
  const [items, setItems] = useState<CardItem[]>(() => { const n = normalizeLayout(initialLayout); return n.length > 1 ? n : TEMPLATES[0].build(); });
  const itemsRef = useRef(items); itemsRef.current = items;
  const past = useRef<CardItem[][]>([]); const future = useRef<CardItem[][]>([]);
  const lastEdit = useRef({ key: '', at: 0 });
  const [, bump] = useState(0);
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [guides, setGuides] = useState<Guide[]>([]);
  const [tab, setTab] = useState<Tab>('add');
  const [preview, setPreview] = useState(false);
  const [previewIdx, setPreviewIdx] = useState(-1);
  const [qr, setQr] = useState('');
  const [busy, setBusy] = useState(false);
  const [dirty, setDirty] = useState(false);
  const [message, setMessage] = useState('');

  const data = previewIdx >= 0 && previewMembers[previewIdx] ? previewMembers[previewIdx].data : SAMPLE_DATA;
  useEffect(() => { QRCode.toDataURL(verifyUrl(data.card_number), { width: 300, margin: 1, errorCorrectionLevel: 'H' }).then(setQr).catch(() => setQr('')); }, [data.card_number]);

  const selected = items.find(i => i.id === selectedId && i.key !== 'background') || null;
  const background = items.find(i => i.key === 'background') || makeBackground();

  const snapshot = useCallback(() => { past.current.push(itemsRef.current.map(i => ({ ...i }))); if (past.current.length > 80) past.current.shift(); future.current = []; bump(n => n + 1); }, []);
  const apply = (next: CardItem[]) => { setItems(next); setDirty(true); };
  const undo = useCallback(() => { const prev = past.current.pop(); if (!prev) return; future.current.push(itemsRef.current); setItems(prev); setDirty(true); bump(n => n + 1); }, []);
  const redo = useCallback(() => { const nxt = future.current.pop(); if (!nxt) return; past.current.push(itemsRef.current); setItems(nxt); setDirty(true); bump(n => n + 1); }, []);

  /** Modification d'un calque ; les frappes successives sur la même propriété sont regroupées dans une seule étape d'annulation. */
  function edit(id: string, patch: Partial<CardItem>, coalesce?: string) {
    const now = Date.now();
    if (!coalesce || lastEdit.current.key !== coalesce + id || now - lastEdit.current.at > 900) snapshot();
    lastEdit.current = { key: (coalesce || '') + id, at: now };
    apply(itemsRef.current.map(i => i.id === id ? { ...i, ...patch } : i));
  }
  const live = (id: string, patch: Partial<CardItem>) => apply(itemsRef.current.map(i => i.id === id ? { ...i, ...patch } : i));

  function addKind(key: string) {
    if (key === 'qr' && items.some(i => i.key === 'qr')) { setMessage('Le QR-code est limité à un exemplaire par carte.'); setSelectedId(items.find(i => i.key === 'qr')!.id); return; }
    snapshot();
    const it = makeItem(key, { x: 10 + (items.length % 6) * 4, y: 22 + (items.length % 6) * 6 });
    apply([...items, it]); setSelectedId(it.id); setTab('props'); setMessage('');
  }
  function remove(id: string) { snapshot(); apply(items.filter(i => i.id !== id)); setSelectedId(null); }
  function duplicate(id: string) { const s = items.find(i => i.id === id); if (!s || s.key === 'qr') return; snapshot(); const c = { ...s, id: uid(), x: s.x + 3, y: s.y + 4, label: `${s.label} (copie)` }; apply([...items, c]); setSelectedId(c.id); }
  function reorder(id: string, dir: 1 | -1) {
    const idx = items.findIndex(async i => i.id === id); const to = idx + dir;
    if (idx < 1 || to < 1 || to >= items.length) return;  // l'arrière-plan reste en position 0
    snapshot(); const next = items.slice(); [next[idx], next[to]] = [next[to], next[idx]]; apply(next);
  }
  async function loadTemplate(i: number) {
    if (items.length > 1 && !await confirmDialog('Remplacer la maquette actuelle par ce modèle ? (annulable avec Ctrl+Z)')) return;
    snapshot(); apply(TEMPLATES[i].build()); setSelectedId(null);
  }
  async function pickImage(forId?: string) {
    const input = document.createElement('input'); input.type = 'file'; input.accept = 'image/png,image/jpeg,image/webp';
    input.onchange = async () => {
      const f = input.files?.[0]; if (!f) return;
      const path = await onUpload(f); if (!path) return;
      if (forId) edit(forId, { imagePath: path });
      else { snapshot(); const it = makeItem('image', { x: 0, y: 0, w: 100, h: 100, fit: 'cover', imagePath: path, label: 'Image de fond' }); apply([items[0], it, ...items.slice(1)]); }
    };
    input.click();
  }

  const computeSnap = useCallback((id: string, b: { x: number; y: number; w: number; h: number }, moving: boolean) => {
    const others = itemsRef.current.filter(i => i.id !== id && i.key !== 'background' && !i.hidden);
    const xs = [0, 50, 100, ...others.flatMap(o => [o.x, o.x + o.w / 2, o.x + o.w])];
    const ys = [0, 50, 100, ...others.flatMap(o => [o.y, o.y + o.h / 2, o.y + o.h])];
    const TX = 1, TY = 1.7; const g: Guide[] = [];
    let { x, y, w, h } = b;
    const near = (v: number, lines: number[], t: number) => { let best: number | null = null; for (const l of lines) if (Math.abs(l - v) <= t && (best === null || Math.abs(l - v) < Math.abs(best - v))) best = l; return best; };
    if (moving) {
      for (const off of [0, w / 2, w]) { const s = near(x + off, xs, TX); if (s !== null) { x = s - off; g.push({ axis: 'x', at: s }); break; } }
      for (const off of [0, h / 2, h]) { const s = near(y + off, ys, TY); if (s !== null) { y = s - off; g.push({ axis: 'y', at: s }); break; } }
    } else {
      const l = near(x, xs, TX); if (l !== null) { w += x - l; x = l; g.push({ axis: 'x', at: l }); }
      const r = near(x + w, xs, TX); if (r !== null) { w = r - x; g.push({ axis: 'x', at: r }); }
      const t = near(y, ys, TY); if (t !== null) { h += y - t; y = t; g.push({ axis: 'y', at: t }); }
      const bt = near(y + h, ys, TY); if (bt !== null) { h = bt - y; g.push({ axis: 'y', at: bt }); }
    }
    return { x, y, w: Math.max(2, w), h: Math.max(0.5, h), guides: g };
  }, []);

  useEffect(() => {
    function onKey(e: KeyboardEvent) {
      const t = e.target as HTMLElement; if (['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName)) return;
      const mod = e.ctrlKey || e.metaKey;
      if (mod && e.key.toLowerCase() === 'z') { e.preventDefault(); e.shiftKey ? redo() : undo(); }
      else if (mod && e.key.toLowerCase() === 'y') { e.preventDefault(); redo(); }
      else if (mod && e.key.toLowerCase() === 'd' && selectedId) { e.preventDefault(); duplicate(selectedId); }
      else if ((e.key === 'Delete' || e.key === 'Backspace') && selected && !selected.locked) { e.preventDefault(); remove(selected.id); }
      else if (e.key.startsWith('Arrow') && selected && !selected.locked) {
        e.preventDefault(); const s = e.shiftKey ? 5 : 0.5;
        edit(selected.id, { x: selected.x + (e.key === 'ArrowRight' ? s : e.key === 'ArrowLeft' ? -s : 0), y: selected.y + (e.key === 'ArrowDown' ? s : e.key === 'ArrowUp' ? -s : 0) }, 'nudge');
      }
    }
    window.addEventListener('keydown', onKey); return () => window.removeEventListener('keydown', onKey);
  });

  async function requestClose() { if (dirty && !await confirmDialog('Fermer sans enregistrer ? Les modifications seront perdues.')) return; onClose(); }
  async function save() { setBusy(true); setMessage(''); try { await onSave(items); setDirty(false); } catch (e) { setMessage(e instanceof Error ? e.message : 'Enregistrement impossible.'); } finally { setBusy(false); } }

  const num = (v: string, min: number, max: number, fb = 0) => { const n = Number(v); return Number.isFinite(n) ? Math.min(max, Math.max(min, n)) : fb; };
  const isText = selected && !NO_TEXT_KEYS.includes(selected.key);
  const isShape = selected && SHAPE_KEYS.includes(selected.key);
  const isMedia = selected && IMAGE_KEYS.includes(selected.key);
  const tabs: [Tab, string, JSX.Element][] = [['add', 'Ajouter', <Plus size={17} key="a" />], ['layers', 'Calques', <Layers size={17} key="l" />], ['props', 'Propriétés', <SlidersHorizontal size={17} key="p" />], ['bg', 'Fond', <Palette size={17} key="b" />]];

  return <div className="st-overlay" role="dialog" aria-modal="true" aria-label="Studio de conception de carte">
    <div className="st-window" data-tab={tab}>
      <header className="st-header">
        <div className="st-title"><b>{title}</b><small>{subtitle || 'Glissez pour déplacer · poignées pour redimensionner · flèches pour ajuster · Alt pour désactiver l’aimantation'}</small></div>
        <div className="st-actions">
          <button type="button" className="st-btn" onClick={undo} disabled={!past.current.length} title="Annuler (Ctrl+Z)"><Undo2 size={17} /></button>
          <button type="button" className="st-btn" onClick={redo} disabled={!future.current.length} title="Rétablir (Ctrl+Y)"><Redo2 size={17} /></button>
          <button type="button" className={`st-btn ${preview ? 'on' : ''}`} onClick={() => { setPreview(v => !v); setSelectedId(null); }}><Eye size={17} /> <span>Aperçu</span></button>
          <button type="button" className="st-btn st-save" onClick={() => void save()} disabled={busy}><Save size={17} /> <span>{busy ? 'Enregistrement…' : 'Enregistrer'}</span></button>
          <button type="button" className="st-btn" onClick={() => void requestClose()} aria-label="Fermer"><X size={18} /></button>
        </div>
      </header>

      <div className="st-body">
        <aside className="st-left">
          <section data-panel="add">
            <h4><LayoutTemplate size={14} /> Modèles prêts à l’emploi</h4>
            <div className="st-templates">{TEMPLATES.map((t, i) => <button type="button" key={t.name} onClick={() => void loadTemplate(i)}>{t.name}</button>)}</div>
            {GROUPS.map(g => <div key={g}><h4>{g}</h4><div className="st-tools">{KINDS.filter(k => k.group === g).map(k =>
              <button type="button" key={k.key} onClick={() => addKind(k.key)} title={k.label}><b>{(() => { const I = TOOL_ICONS[k.icon] || Type; return <I size={19} />; })()}</b><span>{k.label}</span></button>)}</div></div>)}
          </section>
          <section data-panel="layers">
            <h4><Layers size={14} /> Calques ({items.length - 1})</h4>
            <div className="st-layers">{[...items].reverse().filter(i => i.key !== 'background').map(i => <div key={i.id} className={`st-layer ${i.id === selectedId ? 'active' : ''} ${i.hidden ? 'dim' : ''}`}>
              <button type="button" className="st-layer-name" onClick={() => { setSelectedId(i.id); setPreview(false); }}>{i.label || i.key}</button>
              <button type="button" aria-label="Monter" onClick={() => reorder(i.id, 1)}><ChevronUp size={14} /></button>
              <button type="button" aria-label="Descendre" onClick={() => reorder(i.id, -1)}><ChevronDown size={14} /></button>
              <button type="button" aria-label={i.hidden ? 'Afficher' : 'Masquer'} onClick={() => edit(i.id, { hidden: !i.hidden })}>{i.hidden ? <EyeOff size={14} /> : <Eye size={14} />}</button>
              <button type="button" aria-label={i.locked ? 'Déverrouiller' : 'Verrouiller'} onClick={() => edit(i.id, { locked: !i.locked })}>{i.locked ? <Lock size={14} /> : <Unlock size={14} />}</button>
            </div>)}{items.length < 2 && <p className="st-empty">Aucun élément. Ajoutez-en depuis l’onglet « Ajouter ».</p>}</div>
          </section>
        </aside>

        <main className="st-center">
          <div className="st-canvas-wrap">
            <CardCanvas items={items} data={data} qr={qr} editable={!preview} selectedId={selectedId} guides={guides}
              onSelect={id => { setSelectedId(id); if (id) setTab('props'); }} onGestureStart={snapshot} onLive={live}
              computeSnap={computeSnap} onGuides={setGuides}
              onOpenItem={id => { const it = itemsRef.current.find(x => x.id === id); if (it && IMAGE_KEYS.includes(it.key) && it.key !== 'photo') void pickImage(id); }} />
          </div>
          <div className="st-preview-bar">
            <label>Aperçu avec les données de&nbsp;
              <select value={previewIdx} onChange={e => setPreviewIdx(Number(e.target.value))}>
                <option value={-1}>Données d’exemple</option>
                {previewMembers.map((m, i) => <option key={i} value={i}>{m.label}</option>)}
              </select></label>
            <span>Format 5:3 (1000 × 600) · les textes s’adaptent à la taille de l’écran</span>
          </div>
          {message && <div className="st-message" role="status">{message}</div>}
        </main>

        <aside className="st-right">
          <section data-panel="props">
            <h4><SlidersHorizontal size={14} /> Propriétés</h4>
            {!selected ? <p className="st-empty">Sélectionnez un élément sur la carte ou dans les calques.</p> : <div className="st-props">
              <label>Nom du calque<input value={selected.label} onChange={e => edit(selected.id, { label: e.target.value }, 'label')} maxLength={60} /></label>
              {selected.key === 'symbol' && <label>Symbole<select value={selected.text || 'star'} onChange={e => edit(selected.id, { text: e.target.value })}>{Object.keys(SYMBOLS).map(s => <option key={s} value={s}>{({ star: 'Étoile', shield: 'Bouclier', diamond: 'Losange', dot: 'Cible', heart: 'Cœur', globe: 'Globe' } as Record<string, string>)[s] || s}</option>)}</select></label>}
              {isText && selected.key !== 'symbol' && <><label>Contenu<textarea rows={2} value={selected.text || ''} onChange={e => edit(selected.id, { text: e.target.value }, 'text')} /></label>
                <div className="st-chips">{PLACEHOLDERS.map(([k, l]) => <button type="button" key={k} onClick={() => edit(selected.id, { text: `${selected.text || ''}${k}` })}>{l}</button>)}</div></>}
              {isText && selected.key !== 'symbol' && <>
                <div className="st-row"><label>Police<select value={selected.font || 'Moderne'} onChange={e => edit(selected.id, { font: e.target.value })}>{Object.keys(FONTS).map(f => <option key={f}>{f}</option>)}</select></label>
                  <label>Taille<input type="number" min={8} max={160} value={selected.size} onChange={e => edit(selected.id, { size: num(e.target.value, 8, 160, 24) }, 'size')} /></label></div>
                <div className="st-seg">
                  <button type="button" className={(selected.weight || 400) >= 700 ? 'on' : ''} onClick={() => edit(selected.id, { weight: (selected.weight || 400) >= 700 ? 400 : 700 })} aria-label="Gras"><Bold size={15} /></button>
                  <button type="button" className={selected.italic ? 'on' : ''} onClick={() => edit(selected.id, { italic: !selected.italic })} aria-label="Italique"><Italic size={15} /></button>
                  {(['left', 'center', 'right'] as const).map(a => <button type="button" key={a} className={(selected.align || 'left') === a ? 'on' : ''} onClick={() => edit(selected.id, { align: a })} aria-label={`Aligner ${a}`}>{a === 'left' ? <AlignLeft size={15} /> : a === 'center' ? <AlignCenter size={15} /> : <AlignRight size={15} />}</button>)}
                </div>
                <div className="st-row"><label>Couleur du texte<input type="color" value={selected.color || '#111827'} onChange={e => edit(selected.id, { color: e.target.value }, 'color')} /></label>
                  <label>Pastille de fond<span className="st-inline"><input type="color" value={selected.bg || '#ffffff'} onChange={e => edit(selected.id, { bg: e.target.value }, 'bg')} />{selected.bg && <button type="button" onClick={() => edit(selected.id, { bg: undefined })}>×</button>}</span></label></div></>}
              {isShape && <div className="st-row"><label>Couleur 1<input type="color" value={selected.bg || '#c7d2fe'} onChange={e => edit(selected.id, { bg: e.target.value }, 'bg')} /></label>
                <label>Couleur 2 (dégradé)<span className="st-inline"><input type="color" value={selected.bg2 || '#818cf8'} onChange={e => edit(selected.id, { bg2: e.target.value }, 'bg2')} />{selected.bg2 && <button type="button" onClick={() => edit(selected.id, { bg2: undefined })}>×</button>}</span></label></div>}
              {isMedia && selected.key !== 'photo' && <div className="st-row"><button type="button" className="st-wide" onClick={() => void pickImage(selected.id)}><ImageIcon size={15} /> {selected.imagePath ? 'Remplacer l’image' : 'Importer une image'}</button>
                <label>Ajustement<select value={selected.fit || 'contain'} onChange={e => edit(selected.id, { fit: e.target.value as 'contain' | 'cover' })}><option value="contain">Entière</option><option value="cover">Remplir</option></select></label></div>}
              {selected.key === 'photo' && <p className="st-hint">La photo de profil de chaque membre s’affiche ici. Utilisez « Arrondi » = 50 pour un cadre rond.</p>}
              {selected.key === 'qr' && <p className="st-hint">Le QR-code mène à la page publique de vérification (/verify) de la carte de chaque membre.</p>}
              <div className="st-row"><label>Arrondi (%)<input type="range" min={0} max={50} value={selected.radius || 0} onChange={e => edit(selected.id, { radius: Number(e.target.value) }, 'radius')} /></label>
                <label>Opacité (%)<input type="range" min={5} max={100} value={Math.round((selected.opacity ?? 1) * 100)} onChange={e => edit(selected.id, { opacity: Number(e.target.value) / 100 }, 'opacity')} /></label></div>
              <div className="st-row"><label>Rotation (°)<input type="number" min={-180} max={180} value={selected.rotation || 0} onChange={e => edit(selected.id, { rotation: num(e.target.value, -180, 180) }, 'rot')} /></label>
                <label>Bordure<span className="st-inline"><input type="color" value={selected.borderColor || '#ffffff'} onChange={e => edit(selected.id, { borderColor: e.target.value, borderW: selected.borderW || 3 }, 'bc')} /><input type="number" min={0} max={20} value={selected.borderW || 0} onChange={e => edit(selected.id, { borderW: num(e.target.value, 0, 20) }, 'bw')} /></span></label></div>
              <label className="st-check"><input type="checkbox" checked={!!selected.shadow} onChange={e => edit(selected.id, { shadow: e.target.checked })} /> Ombre portée</label>
              <div className="st-row st-pos">{(['x', 'y', 'w', 'h'] as const).map(k => <label key={k}>{k === 'x' ? 'X %' : k === 'y' ? 'Y %' : k === 'w' ? 'Larg. %' : 'Haut. %'}<input type="number" step={0.5} value={Math.round(selected[k] * 10) / 10} onChange={e => edit(selected.id, { [k]: num(e.target.value, k === 'w' || k === 'h' ? 0.5 : -50, 150) } as Partial<CardItem>, k)} /></label>)}</div>
              <div className="st-row st-end">
                <button type="button" onClick={() => duplicate(selected.id)} disabled={selected.key === 'qr'}><Copy size={15} /> Dupliquer</button>
                <button type="button" className="danger" onClick={() => remove(selected.id)}><Trash2 size={15} /> Supprimer</button>
              </div>
            </div>}
          </section>
          <section data-panel="bg">
            <h4><Palette size={14} /> Arrière-plan de la carte</h4>
            <div className="st-props">
              <div className="st-row"><label>Couleur 1<input type="color" value={background.bg || '#ffffff'} onChange={e => edit(background.id, { bg: e.target.value }, 'bgc1')} /></label>
                <label>Couleur 2<span className="st-inline"><input type="color" value={background.bg2 || '#e6fffb'} onChange={e => edit(background.id, { bg2: e.target.value }, 'bgc2')} />{background.bg2 && <button type="button" onClick={() => edit(background.id, { bg2: undefined })}>×</button>}</span></label></div>
              <label>Angle du dégradé ({background.angle ?? 145}°)<input type="range" min={0} max={360} value={background.angle ?? 145} onChange={e => edit(background.id, { angle: Number(e.target.value) }, 'ang')} /></label>
              <button type="button" className="st-wide" onClick={() => void pickImage()}><ImageIcon size={15} /> Ajouter une image de fond</button>
              <p className="st-hint">L’image est ajoutée comme calque « Image de fond » (sous les autres éléments), modifiable depuis les calques.</p>
            </div>
          </section>
        </aside>
      </div>

      <nav className="st-tabbar" aria-label="Panneaux du studio">{tabs.map(([k, l, ic]) => <button type="button" key={k} className={tab === k ? 'on' : ''} onClick={() => setTab(k)}>{ic}<span>{l}</span></button>)}</nav>
    </div>
  </div>;
}
