import { useCallback, useEffect, useState } from 'react';
import { Download, Printer, RefreshCw } from 'lucide-react';
import { API, apiFetch, authHeaders } from '../../lib/api';
import { useMe } from '../../lib/me';
import { Alerts, Empty, PageHead, useNotice } from '../../components/ui';
import { BarChart, Donut, HBars, LineChart } from '../../components/charts';

type R = { days: number; generated_at: string; kpis: Record<string, number>; revenue: { currency: string; total: string; payments: string }[]; series: Record<string, any[]> };
const STATUS_FR: Record<string, string> = { active: 'Actifs', pending: 'En attente', suspended: 'Suspendus', rejected: 'Refusés', inactive: 'Inactifs' };
const ROLE_FR: Record<string, string> = { member: 'Membres', moderator: 'Modérateurs', admin: 'Administrateurs', super_admin: 'Super-admins' };
const TK_FR: Record<string, string> = { open: 'Ouvertes', in_progress: 'En cours', resolved: 'Résolues', closed: 'Clôturées' };
const pct = (a: number, b: number) => b ? `${Math.round(a * 100 / b)} %` : '-';

export default function Reports() {
  const { can } = useMe(); const n = useNotice(); const [days, setDays] = useState(30); const [d, setD] = useState<R | null>(null); const [loading, setLoading] = useState(true);
  const load = useCallback(async () => { setLoading(true); try { setD(await apiFetch<R>(`/api/admin/reports?days=${days}`)); n.clear(); } catch (e) { n.fail(e); } finally { setLoading(false); } }, [days]);
  useEffect(() => { void load(); }, [load]);
  async function exportCsv(set: string) {
    try { const r = await fetch(`${API}/api/admin/reports/export?dataset=${set}`, { headers: authHeaders() }); if (!r.ok) throw new Error((await r.json().catch(() => ({}))).message || 'Export impossible.');
      const a = document.createElement('a'); a.href = URL.createObjectURL(await r.blob()); a.download = `g10-${set}.csv`; a.click(); URL.revokeObjectURL(a.href); } catch (e) { n.fail(e); }
  }
  const k = d?.kpis; const s = d?.series;
  const growth = k ? (k.new_members_prev ? Math.round((k.new_members - k.new_members_prev) * 100 / k.new_members_prev) : null) : null;
  return <div className="x-page">
    <PageHead title="Rapports & statistiques" sub={d ? `Données au ${new Date(d.generated_at).toLocaleString('fr-FR')} - période : ${days} derniers jours` : 'Pilotage de la communauté'}>
      <div className="x-seg">{[7, 30, 90, 365].map(v => <button key={v} className={days === v ? 'on' : ''} onClick={() => setDays(v)}>{v === 365 ? '1 an' : `${v} j`}</button>)}</div>
      <button className="x-btn" onClick={() => void load()} disabled={loading}><RefreshCw size={15} /> Actualiser</button>
      <button className="x-btn" onClick={() => window.print()}><Printer size={15} /> Imprimer</button></PageHead>
    <Alerts error={n.error} />
    {!d || !k || !s ? <Empty>{loading ? 'Calcul des statistiques…' : 'Aucune donnée.'}</Empty> : <>
      <div className="x-kpis">
        <div className="x-kpi"><span>Membres</span><b>{k.members_total}</b><small>{k.members_active} actifs · {k.members_pending} en attente</small></div>
        <div className="x-kpi"><span>Nouveaux membres</span><b>{k.new_members}</b><small className={growth === null ? '' : growth >= 0 ? 'up' : 'down'}>{growth === null ? 'Pas de période de comparaison' : `${growth >= 0 ? '▲' : '▼'} ${Math.abs(growth)} % vs période précédente`}</small></div>
        <div className="x-kpi"><span>Adhésions actives</span><b>{k.memberships_active}</b><small>{pct(k.memberships_active, k.members_active)} des membres actifs</small></div>
        <div className="x-kpi"><span>Revenus validés</span><b>{d.revenue.length ? d.revenue.map(r => `${Number(r.total).toLocaleString('fr-FR')} ${r.currency}`).join(' + ') : '0'}</b><small>{d.revenue.reduce((a, r) => a + Number(r.payments), 0)} paiement(s)</small></div>
        <div className="x-kpi"><span>Événements</span><b>{k.events}</b><small>{k.event_registrations} inscriptions · présence {pct(k.event_attendance, k.event_registrations)}</small></div>
        <div className="x-kpi"><span>Réunions</span><b>{k.meetings}</b><small>participation {pct(k.meeting_attended, k.meeting_invited)}</small></div>
        <div className="x-kpi"><span>Discussions</span><b>{k.messages}</b><small>messages · {k.groups} groupes</small></div>
        <div className="x-kpi"><span>Assistance</span><b>{k.tickets_open}</b><small>ouverte(s) · résolution moy. {k.tickets_avg_hours ? `${k.tickets_avg_hours} h` : '-'}</small></div>
      </div>
      <div className="x-grid two">
        <div className="x-card"><h3>Nouvelles inscriptions par jour</h3><p className="sub">Évolution sur la période</p><LineChart data={s.new_members_by_day.map(r => ({ label: r.d, value: Number(r.c) }))} /></div>
        <div className="x-card"><h3>Croissance mensuelle</h3><p className="sub">12 derniers mois</p><BarChart data={s.members_by_month.map(r => ({ label: r.m, value: Number(r.c) }))} /></div>
        <div className="x-card"><h3>Statut des comptes</h3><Donut data={s.members_by_status.map(r => ({ label: STATUS_FR[r.status] || r.status, value: Number(r.c) }))} /></div>
        <div className="x-card"><h3>Rôles</h3><Donut data={s.members_by_role.map(r => ({ label: ROLE_FR[r.role] || r.role, value: Number(r.c) }))} /></div>
        <div className="x-card"><h3>Répartition par pays</h3><HBars data={s.members_by_country.map(r => ({ label: r.label, value: Number(r.c) }))} /></div>
        <div className="x-card"><h3>Répartition par branche</h3><HBars data={s.members_by_branch.map(r => ({ label: r.label, value: Number(r.c) }))} /></div>
        <div className="x-card"><h3>Activité des discussions</h3><p className="sub">Messages par jour</p><LineChart data={s.messages_by_day.map(r => ({ label: r.d, value: Number(r.c) }))} /></div>
        <div className="x-card"><h3>Groupes les plus actifs</h3><HBars data={s.top_groups.map(r => ({ label: r.label, value: Number(r.c) }))} /></div>
        <div className="x-card"><h3>Revenus mensuels</h3><p className="sub">Paiements validés</p><BarChart data={s.revenue_by_month.map(r => ({ label: `${r.m}${s.revenue_by_month.some(x => x.m === r.m && x.currency !== r.currency) ? ' ' + r.currency : ''}`, value: Number(r.t) }))} /></div>
        <div className="x-card"><h3>Demandes d’assistance</h3><Donut data={s.tickets_by_status.map(r => ({ label: TK_FR[r.status] || r.status, value: Number(r.c) }))} /></div>
      </div>
      <div className="x-card"><h3>Événements : inscriptions et présence</h3>
        {s.top_events.length === 0 ? <Empty>Aucun événement sur la période.</Empty> : <div className="x-table-wrap"><table className="x-table"><thead><tr><th>Événement</th><th>Date</th><th>Inscrits</th><th>Présents</th><th>Remplissage</th></tr></thead><tbody>
          {s.top_events.map((e, i) => <tr key={i}><td>{e.label}</td><td>{new Date(e.starts_at.replace(' ', 'T')).toLocaleDateString('fr-FR')}</td><td>{e.registered}</td><td>{e.attended ?? 0}</td><td>{e.max_capacity ? pct(Number(e.registered), Number(e.max_capacity)) : 'Illimité'}</td></tr>)}</tbody></table></div>}</div>
      <div className="x-card"><h3>Académie</h3><p className="sub">{k.enrollments} inscriptions · {k.completions} formations terminées · {k.certificates} certificats délivrés sur la période</p>
        {s.courses.length === 0 ? <Empty>Aucune formation.</Empty> : <div className="x-table-wrap"><table className="x-table"><thead><tr><th>Formation</th><th>Inscrits</th><th>Terminées</th><th>Taux</th></tr></thead><tbody>{s.courses.map((c, i) => <tr key={i}><td>{c.label}</td><td>{c.enrolled}</td><td>{c.completed ?? 0}</td><td>{pct(Number(c.completed || 0), Number(c.enrolled))}</td></tr>)}</tbody></table></div>}</div>
      {can('reports.export') && <div className="x-card"><h3>Exports CSV</h3><p className="sub">Téléchargez les données brutes (compatibles Excel). Chaque export est journalisé.</p>
        <div className="x-head-actions">{[['members', 'Membres'], ['events', 'Événements'], ['meetings', 'Réunions'], ['payments', 'Paiements'], ['tickets', 'Assistance']].map(([id, l]) => <button key={id} className="x-btn" onClick={() => void exportCsv(id)}><Download size={15} /> {l}</button>)}</div></div>}
    </>}
  </div>;
}
