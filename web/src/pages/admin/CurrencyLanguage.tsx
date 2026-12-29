import { useCallback, useEffect, useState } from 'react';
import { Coins, Plus, Trash2 } from 'lucide-react';
import { apiFetch } from '../../lib/api';
import { confirmDialog } from '../../lib/dialog';
import { Alerts, Empty, useNotice } from '../../components/ui';

type Cur = { id: number; code: string; name: string; symbol: string; is_active?: number };
/** Gestion des devises (les langues et fuseaux horaires se gèrent dans « Langues & fuseaux »). */
export default function CurrencyManager(_: { call?: unknown }) {
  const n = useNotice(); const [list, setList] = useState<Cur[]>([]); const [f, setF] = useState({ code: '', name: '', symbol: '' });
  const load = useCallback(async () => { try { setList((await apiFetch<{ currencies: Cur[] }>('/api/admin/currencies')).currencies || []); } catch (e) { n.fail(e); } }, []);
  useEffect(() => { void load(); }, [load]);
  async function add(e: React.FormEvent) { e.preventDefault(); try { const r = await apiFetch<{ message?: string }>('/api/admin/currencies', { method: 'POST', body: f }); n.ok(r.message || 'Devise ajoutée.'); setF({ code: '', name: '', symbol: '' }); await load(); } catch (err) { n.fail(err); } }
  async function del(c: Cur) { if (!(await confirmDialog(`Supprimer la devise ${c.code} ?`))) return; try { const r = await apiFetch<{ message?: string }>(`/api/admin/currencies/${c.id}`, { method: 'DELETE' }); n.ok(r.message || 'Devise supprimée.'); await load(); } catch (err) { n.fail(err); } }
  return <div className="x-card"><h3><Coins size={15} style={{ verticalAlign: -2 }} /> Devises</h3><p className="sub">Devises proposées pour les formules d’adhésion et les paiements.</p><Alerts error={n.error} notice={n.notice} />
    <form className="x-form cols" onSubmit={add}><label className="x-field">Code ISO (3 lettres)<input required minLength={3} maxLength={3} value={f.code} onChange={e => setF({ ...f, code: e.target.value.toUpperCase() })} placeholder="XAF" /></label>
      <label className="x-field">Nom<input required value={f.name} onChange={e => setF({ ...f, name: e.target.value })} placeholder="Franc CFA BEAC" /></label>
      <label className="x-field">Symbole<input required value={f.symbol} onChange={e => setF({ ...f, symbol: e.target.value })} placeholder="FCFA" /></label>
      <div className="x-field"><span>&nbsp;</span><button className="x-btn primary"><Plus size={15} /> Ajouter</button></div></form>
    {list.length === 0 ? <Empty>Aucune devise.</Empty> : <div className="x-list" style={{ marginTop: 10 }}>{list.map(c => <div className="x-row" key={c.id}><b data-no-i18n style={{ width: 54 }}>{c.code}</b><div className="grow"><b>{c.name}</b><small data-no-i18n>{c.symbol}</small></div><button className="x-btn sm danger" aria-label="Supprimer" onClick={() => void del(c)}><Trash2 size={13} /></button></div>)}</div>}</div>;
}
