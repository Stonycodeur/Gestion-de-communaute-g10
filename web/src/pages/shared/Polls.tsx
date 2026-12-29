import { useEffect, useState } from 'react';
import { Check, Vote } from 'lucide-react';
import { apiFetch } from '../../lib/api';

type Option = { id: number; label: string; votes: number };
type Poll = { id: number; question: string; status: string; closes_at: string | null; is_open: boolean; my_vote: number | null; options: Option[] };

export default function PollsModule({ admin }: { admin: boolean }) {
  const [polls, setPolls] = useState<Poll[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(''); const [notice, setNotice] = useState(''); const [busy, setBusy] = useState(false);
  const [question, setQuestion] = useState(''); const [options, setOptions] = useState(['', '']); const [closesAt, setClosesAt] = useState('');

  async function load() {
    try { setPolls((await apiFetch<{ polls: Poll[] }>('/api/polls')).polls); setError(''); }
    catch (e) { setError(e instanceof Error ? e.message : 'Chargement impossible.'); }
    finally { setLoading(false); }
  }
  useEffect(() => { void load(); }, []);

  async function act(fn: () => Promise<{ message: string }>) {
    setError(''); setNotice(''); setBusy(true);
    try { setNotice((await fn()).message); await load(); }
    catch (e) { setError(e instanceof Error ? e.message : 'Action impossible.'); } finally { setBusy(false); }
  }
  const vote = (p: Poll, o: Option) => act(() => apiFetch(`/api/polls/${p.id}/vote`, { method: 'POST', body: { option_id: o.id } }));
  const toggle = (p: Poll) => act(() => apiFetch(`/api/admin/polls/${p.id}`, { method: 'PATCH', body: { status: p.status === 'open' ? 'closed' : 'open' } }));
  const create = (e: React.FormEvent) => { e.preventDefault(); void act(async () => {
    const r = await apiFetch<{ message: string }>('/api/admin/polls', { method: 'POST', body: { question, options, closes_at: closesAt } });
    setQuestion(''); setOptions(['', '']); setClosesAt(''); return r; }); };

  return <div className="members-module">
    {admin && <div className="panel"><div className="panel-heading"><div><h3>Nouveau sondage</h3><p>De 2 à 10 options ; un vote par membre</p></div></div>
      <form className="profile-form" onSubmit={create}>
        <label>Question</label><input value={question} onChange={e => setQuestion(e.target.value)} required minLength={5} maxLength={255} />
        {options.map((o, i) => <div key={i}><label>Option {i + 1}</label><input value={o} maxLength={190} required={i < 2}
          onChange={e => setOptions(options.map((x, j) => j === i ? e.target.value : x))} /></div>)}
        {options.length < 10 && <button type="button" className="secondary" onClick={() => setOptions([...options, ''])}>Ajouter une option</button>}
        <label>Clôture automatique (facultatif)</label><input type="datetime-local" value={closesAt} onChange={e => setClosesAt(e.target.value)} />
        <button className="primary" disabled={busy}>Créer le sondage</button>
      </form></div>}
    <div className="panel"><div className="panel-heading"><div><h3>Votes & sondages</h3><p>Participez aux décisions de la communauté</p></div><Vote size={19} className="panel-symbol" /></div>
      {error && <div className="error">{error}</div>}{notice && <div className="success">{notice}</div>}
      {loading ? <p className="empty-state">Chargement…</p> : polls.length === 0 ? <p className="empty-state">Aucun sondage pour le moment.</p> :
        <div className="branches-list">{polls.map(p => { const total = p.options.reduce((s, o) => s + Number(o.votes), 0); const showResults = !p.is_open || p.my_vote !== null || admin;
          return <article className="branch-row" key={p.id} style={{ display: 'block' }}>
            <div className="panel-heading"><div><b>{p.question}</b><p>{p.is_open ? 'Ouvert' : 'Clos'}{p.closes_at ? ` · clôture le ${new Date(p.closes_at).toLocaleString('fr-FR')}` : ''} · {total} vote{total > 1 ? 's' : ''}</p></div>
              {admin && <button className="secondary" disabled={busy} onClick={() => void toggle(p)}>{p.status === 'open' ? 'Clôturer' : 'Rouvrir'}</button>}</div>
            {p.options.map(o => { const pct = total ? Math.round(Number(o.votes) * 100 / total) : 0; return <div key={o.id} style={{ margin: '8px 0' }}>
              {p.is_open && p.my_vote === null ? <button className="secondary" disabled={busy} onClick={() => void vote(p, o)}>{o.label}</button>
                : <span>{o.label}{p.my_vote === o.id && <b style={{ color: 'var(--okc)', marginLeft: 8, display: 'inline-flex', gap: 4, alignItems: 'center' }}><Check size={13} /> votre vote</b>}</span>}
              {showResults && <div style={{ background: 'rgba(128,128,128,.2)', borderRadius: 6, height: 8, marginTop: 4 }}>
                <div style={{ width: `${pct}%`, height: 8, borderRadius: 6, background: 'var(--primary, #2563eb)' }} /></div>}
              {showResults && <small>{o.votes} · {pct} %</small>}</div>; })}
          </article>; })}</div>}
    </div></div>;
}
