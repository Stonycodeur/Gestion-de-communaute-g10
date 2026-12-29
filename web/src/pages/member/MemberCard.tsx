import { useEffect, useRef, useState } from 'react';
import QRCode from 'qrcode';
import { toPng, toSvg } from 'html-to-image';
import { Download, Printer } from 'lucide-react';
import CardCanvas from '../../components/CardCanvas';
import { apiFetch } from '../../lib/api';
import { layoutFor, toCardData, verifyUrl } from '../../lib/cardData';

export default function MemberCardView() {
  const [data, setData] = useState<any>(null);
  const [qr, setQr] = useState('');
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);
  const ref = useRef<HTMLDivElement>(null);

  useEffect(() => { apiFetch('/api/member-card/me').then(setData).catch(() => setData({ card: null, settings: {} })); }, []);
  useEffect(() => {
    if (data?.card?.card_number) QRCode.toDataURL(verifyUrl(data.card.card_number), { width: 300, margin: 1, errorCorrectionLevel: 'H' }).then(setQr).catch(() => setQr(''));
  }, [data?.card?.card_number]);

  if (!data) return <section className="member-card-section"><p className="empty-state">Chargement de votre carte…</p></section>;
  const settings = data.settings || {};
  if (!data.card || settings.member_card_enabled === '0')
    return <section className="member-card-section"><h3>Ma carte membre</h3><p className="empty-state">Votre carte sera disponible dès qu’un administrateur l’aura délivrée.</p></section>;

  const items = layoutFor(data.card, settings);
  const file = `carte-g10-${data.card.card_number}`;

  async function download(kind: 'png' | 'svg') {
    const node = ref.current; if (!node) return;
    setBusy(true); setNotice('');
    try {
      const opts = { pixelRatio: 1000 / node.clientWidth, cacheBust: true };
      const url = kind === 'png' ? await toPng(node, opts) : await toSvg(node, opts);
      const a = document.createElement('a'); a.href = url; a.download = `${file}.${kind}`; a.click();
    } catch { setNotice('Export impossible : une image de la carte n’autorise pas l’export. Utilisez « Imprimer / PDF ».'); }
    finally { setBusy(false); }
  }
  function print() {
    document.body.classList.add('printing-card');
    const done = () => { document.body.classList.remove('printing-card'); window.removeEventListener('afterprint', done); };
    window.addEventListener('afterprint', done); window.print();
  }

  return <section className="member-card-section">
    <h3>Ma carte membre</h3>
    <div className="card-print-area" style={{ maxWidth: 640 }}>
      <CardCanvas ref={ref} items={items} data={toCardData(data.card)} qr={qr} />
    </div>
    <p className="small-note">Statut : <b>{data.card.status === 'active' ? 'Active' : data.card.status}</b> · Numéro {data.card.card_number}</p>
    <div className="member-card-downloads">
      <button type="button" disabled={busy} onClick={() => void download('png')}><Download size={15} /> Image PNG</button>
      <button type="button" disabled={busy} onClick={() => void download('svg')}><Download size={15} /> SVG</button>
      <button type="button" onClick={print}><Printer size={15} /> Imprimer / PDF</button>
    </div>
    {notice && <p className="small-note">{notice}</p>}
  </section>;
}
