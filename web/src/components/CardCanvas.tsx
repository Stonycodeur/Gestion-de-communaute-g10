import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react';
import { assetUrl } from '../lib/api';
import { SYMBOLS } from './Icon';
import { FONTS, IMAGE_KEYS, SHAPE_KEYS, resolveText, type CardData, type CardItem } from '../lib/cardDesign';

export type Guide = { axis: 'x' | 'y'; at: number };
type Handle = 'nw' | 'ne' | 'sw' | 'se';

type Props = {
  items: CardItem[]; data: CardData; qr?: string;
  editable?: boolean; selectedId?: string | null; guides?: Guide[];
  onSelect?: (id: string | null) => void;
  onGestureStart?: () => void;
  onLive?: (id: string, patch: Partial<CardItem>) => void;
  computeSnap?: (id: string, box: { x: number; y: number; w: number; h: number }, moving: boolean) => { x: number; y: number; w: number; h: number; guides: Guide[] };
  onGuides?: (g: Guide[]) => void;
  onOpenItem?: (id: string) => void;
};

const imgSrc = (p?: string) => assetUrl(p);
const bgStyle = (i: CardItem): string | undefined =>
  i.bg2 ? `linear-gradient(${i.angle ?? 145}deg, ${i.bg || '#ffffff'}, ${i.bg2})` : i.bg;

/** Rendu unique de la carte : identique dans l'éditeur, l'aperçu, l'espace membre et les exports. */
const CardCanvas = forwardRef<HTMLDivElement, Props>(function CardCanvas(p, ref) {
  const root = useRef<HTMLDivElement>(null);
  useImperativeHandle(ref, () => root.current as HTMLDivElement);
  const [unit, setUnit] = useState(0.5); // px par "pixel de référence" (carte de 1000 px)
  useEffect(() => {
    const el = root.current; if (!el) return;
    const ro = new ResizeObserver(() => setUnit(el.clientWidth / 1000));
    ro.observe(el); setUnit(el.clientWidth / 1000);
    return () => ro.disconnect();
  }, []);

  const drag = useRef<null | { id: string; mode: 'move' | Handle; sx: number; sy: number; box: { x: number; y: number; w: number; h: number }; moved: boolean }>(null);

  function begin(e: React.PointerEvent, it: CardItem, mode: 'move' | Handle) {
    if (!p.editable) return;
    e.stopPropagation(); p.onSelect?.(it.id);
    if (it.locked) return;
    (e.currentTarget as HTMLElement).setPointerCapture(e.pointerId);
    drag.current = { id: it.id, mode, sx: e.clientX, sy: e.clientY, box: { x: it.x, y: it.y, w: it.w, h: it.h }, moved: false };
  }
  function move(e: React.PointerEvent) {
    const d = drag.current; const el = root.current; if (!d || !el) return;
    const r = el.getBoundingClientRect();
    const dx = (e.clientX - d.sx) / r.width * 100, dy = (e.clientY - d.sy) / r.height * 100;
    if (!d.moved) { if (Math.abs(dx) + Math.abs(dy) < 0.3) return; d.moved = true; p.onGestureStart?.(); }
    let { x, y, w, h } = d.box;
    if (d.mode === 'move') { x += dx; y += dy; }
    else {
      if (d.mode.includes('e')) w = Math.max(2, d.box.w + dx);
      if (d.mode.includes('s')) h = Math.max(1, d.box.h + dy);
      if (d.mode.includes('w')) { w = Math.max(2, d.box.w - dx); x = d.box.x + (d.box.w - w); }
      if (d.mode.includes('n')) { h = Math.max(1, d.box.h - dy); y = d.box.y + (d.box.h - h); }
    }
    const s = e.altKey || !p.computeSnap ? { x, y, w, h, guides: [] as Guide[] } : p.computeSnap(d.id, { x, y, w, h }, d.mode === 'move');
    p.onGuides?.(s.guides);
    p.onLive?.(d.id, { x: +s.x.toFixed(2), y: +s.y.toFixed(2), w: +s.w.toFixed(2), h: +s.h.toFixed(2) });
  }
  function end() { drag.current = null; p.onGuides?.([]); }

  const bg = p.items.find(i => i.key === 'background');
  const fx = (i: CardItem) => `${i.size * unit}px`;

  function content(i: CardItem) {
    if (i.key === 'qr') return p.qr ? <img src={p.qr} alt="QR-code d’authenticité" draggable={false} style={{ width: '100%', height: '100%', objectFit: 'contain', padding: '3%', boxSizing: 'border-box' }} /> : <span>QR</span>;
    if (i.key === 'photo') return p.data.avatar_url
      ? <img src={p.data.avatar_url} alt="Photo du membre" draggable={false} crossOrigin="anonymous" style={{ width: '100%', height: '100%', objectFit: i.fit || 'cover' }} />
      : <div style={{ width: '100%', height: '100%', display: 'grid', placeItems: 'center', background: 'rgba(100,116,139,.35)', color: '#fff', fontSize: `${i.h * 5.4 * unit}px`, fontWeight: 700 }}>{(p.data.name || 'G').slice(0, 1).toUpperCase()}</div>;
    if (i.key === 'image' || i.key === 'logo') return i.imagePath
      ? <img src={imgSrc(i.imagePath)} alt={i.label} draggable={false} crossOrigin="anonymous" style={{ width: '100%', height: '100%', objectFit: i.fit || 'contain' }} />
      : p.editable ? <span style={{ fontSize: 11, opacity: .8, textAlign: 'center', width: '100%' }}>Double-clic pour importer</span> : null;
    if (i.key === 'symbol') { const S = SYMBOLS[String(i.text || 'star')] || SYMBOLS.star; return <S size={Math.max(6, i.size * unit)} strokeWidth={2} color={i.color} aria-hidden="true" />; }
    if (SHAPE_KEYS.includes(i.key)) return null;
    return resolveText(i.text ?? i.label, p.data);
  }

  const frame = (i: CardItem): React.CSSProperties => {
    const shape = SHAPE_KEYS.includes(i.key);
    const media = IMAGE_KEYS.includes(i.key) || i.key === 'qr';
    return {
      position: 'absolute', left: `${i.x}%`, top: `${i.y}%`, width: `${i.w}%`, height: `${i.h}%`,
      transform: i.rotation ? `rotate(${i.rotation}deg)` : undefined, opacity: i.opacity ?? 1,
      color: i.color, fontSize: fx(i), fontFamily: FONTS[i.font || 'Moderne'] || FONTS.Moderne,
      fontWeight: i.weight || 400, fontStyle: i.italic ? 'italic' : 'normal', lineHeight: 1.15,
      display: 'flex', alignItems: 'center', justifyContent: i.align === 'center' ? 'center' : i.align === 'right' ? 'flex-end' : 'flex-start',
      textAlign: i.align || 'left', whiteSpace: 'pre-wrap', overflow: media || shape ? 'hidden' : 'visible',
      background: shape || media || i.bg ? bgStyle(i) : undefined,
      borderRadius: i.radius ? `${i.radius}%` : undefined,
      border: i.borderW ? `${Math.max(1, i.borderW * unit)}px solid ${i.borderColor || '#fff'}` : undefined,
      boxShadow: i.shadow ? `0 ${6 * unit}px ${18 * unit}px rgba(0,0,0,.35)` : undefined,
      boxSizing: 'border-box', padding: !shape && !media && i.bg ? `0 ${12 * unit}px` : undefined,
      userSelect: 'none', touchAction: p.editable && !i.locked ? 'none' : undefined,
      cursor: p.editable ? (i.locked ? 'default' : 'move') : undefined,
    };
  };

  const sel = p.items.find(i => i.id === p.selectedId && i.key !== 'background');
  return <div ref={root} className="g10c" onPointerDown={() => p.editable && p.onSelect?.(null)}
    style={{ position: 'relative', width: '100%', aspectRatio: '5 / 3', overflow: 'hidden', borderRadius: `${14 * unit}px`, background: bg ? bgStyle(bg) || '#fff' : 'linear-gradient(145deg,#ffffff,#e6fffb)', boxShadow: '0 12px 32px rgba(15,23,42,.25)' }}>
    {p.items.filter(i => i.key !== 'background' && !i.hidden).map(i =>
      <div key={i.id} style={frame(i)} data-item={i.id}
        onDoubleClick={() => p.editable && p.onOpenItem?.(i.id)} onPointerDown={e => begin(e, i, 'move')} onPointerMove={move} onPointerUp={end} onPointerCancel={end}>
        {content(i)}
      </div>)}
    {p.editable && p.guides?.map((g, n) => <div key={n} style={g.axis === 'x'
      ? { position: 'absolute', left: `${g.at}%`, top: 0, bottom: 0, width: 1, background: '#f43f5e', pointerEvents: 'none' }
      : { position: 'absolute', top: `${g.at}%`, left: 0, right: 0, height: 1, background: '#f43f5e', pointerEvents: 'none' }} />)}
    {p.editable && sel && !sel.hidden && <div style={{ position: 'absolute', left: `${sel.x}%`, top: `${sel.y}%`, width: `${sel.w}%`, height: `${sel.h}%`, transform: sel.rotation ? `rotate(${sel.rotation}deg)` : undefined, outline: '2px solid #6366f1', outlineOffset: 1, pointerEvents: 'none' }}>
      {!sel.locked && (['nw', 'ne', 'sw', 'se'] as Handle[]).map(h => <span key={h}
        onPointerDown={e => begin(e, sel, h)} onPointerMove={move} onPointerUp={end} onPointerCancel={end}
        style={{ position: 'absolute', width: 16, height: 16, background: '#fff', border: '2px solid #6366f1', borderRadius: 4, pointerEvents: 'auto', touchAction: 'none',
          top: h.includes('n') ? -9 : undefined, bottom: h.includes('s') ? -9 : undefined, left: h.includes('w') ? -9 : undefined, right: h.includes('e') ? -9 : undefined,
          cursor: h === 'nw' || h === 'se' ? 'nwse-resize' : 'nesw-resize' }} />)}
    </div>}
  </div>;
});
export default CardCanvas;
