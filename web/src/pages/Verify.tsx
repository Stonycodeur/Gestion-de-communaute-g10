import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { ShieldCheck, ShieldX } from 'lucide-react';
import { API } from '../lib/api';

type Result = { valid: boolean; message: string; member_name?: string; card_number?: string; issued_at?: string; community?: string };

/** Page publique ouverte par le QR-code d'une carte : confirme l'authenticité sans connexion. */
export default function Verify() {
  const { code = '' } = useParams();
  const [r, setR] = useState<Result | null>(null);
  const [error, setError] = useState('');
  useEffect(() => {
    fetch(`${API}/api/member-card/verify?code=${encodeURIComponent(code)}`).then(x => x.json()).then(setR)
      .catch(() => setError('Vérification impossible pour le moment. Réessayez plus tard.'));
  }, [code]);
  const ok = r?.valid;
  return <main className="verify-page"><div className={`verify-card ${r ? (ok ? 'ok' : 'ko') : ''}`}>
    <div className="verify-brand">G10</div>
    <h1>Vérification de carte membre</h1>
    {error ? <p className="error">{error}</p> : !r ? <p>Vérification en cours…</p> : <>
      {ok ? <ShieldCheck size={56} /> : <ShieldX size={56} />}
      <h2>{ok ? 'Carte authentique' : 'Carte non valide'}</h2><p>{r.message}</p>
      {ok && <dl><dt>Titulaire</dt><dd>{r.member_name}</dd><dt>Numéro</dt><dd>{r.card_number}</dd><dt>Délivrée le</dt><dd>{r.issued_at ? new Date(r.issued_at.replace(' ', 'T')).toLocaleDateString('fr-FR') : '-'}</dd></dl>}
    </>}
    <small>{r?.community || 'G10 International Community'}</small>
  </div></main>;
}
