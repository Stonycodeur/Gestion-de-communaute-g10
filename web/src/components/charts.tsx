/** Graphiques SVG légers (sans dépendance), adaptés au thème clair/sombre et au mobile. */
export type Pt = { label: string; value: number };
const COLORS = ['var(--accent,#4f53b7)', '#10b981', '#f59e0b', '#ef4444', '#06b6d4', '#8b5cf6', '#ec4899', '#84cc16'];
const nf = (n: number) => n >= 1000 ? `${(n / 1000).toFixed(n >= 10000 ? 0 : 1)}k` : String(Math.round(n * 10) / 10);

export function BarChart({ data, height = 190, format = nf }: { data: Pt[]; height?: number; format?: (n: number) => string }) {
  if (!data.length) return <p className="x-chart-empty">Pas encore de données sur cette période.</p>;
  const max = Math.max(1, ...data.map(d => d.value)); const w = Math.max(320, data.length * 46); const pad = 26; const bw = Math.min(34, (w - 20) / data.length - 8);
  return <div className="x-chart-scroll"><svg viewBox={`0 0 ${w} ${height}`} style={{ minWidth: Math.min(w, 560), width: '100%', height }} role="img" aria-label="Histogramme">
    {[0, .5, 1].map(f => <line key={f} x1="0" x2={w} y1={height - pad - (height - pad - 14) * f} y2={height - pad - (height - pad - 14) * f} stroke="var(--border)" strokeDasharray="3 4" />)}
    {data.map((d, i) => { const h = (height - pad - 14) * d.value / max; const x = 10 + i * ((w - 20) / data.length) + ((w - 20) / data.length - bw) / 2;
      return <g key={i}><rect x={x} y={height - pad - h} width={bw} height={Math.max(h, d.value ? 2 : 0)} rx="5" fill="var(--accent,#4f53b7)" opacity=".9"><title>{`${d.label} : ${format(d.value)}`}</title></rect>
        <text x={x + bw / 2} y={height - pad - h - 5} textAnchor="middle" fontSize="10" fill="var(--muted)">{d.value ? format(d.value) : ''}</text>
        <text x={x + bw / 2} y={height - 8} textAnchor="middle" fontSize="10" fill="var(--muted)">{d.label.length > 7 ? d.label.slice(-5) : d.label}</text></g>; })}
  </svg></div>;
}
export function LineChart({ data, height = 170 }: { data: Pt[]; height?: number }) {
  if (data.length < 2) return <p className="x-chart-empty">{data.length ? `${data[0].value} le ${data[0].label}` : 'Pas encore de données sur cette période.'}</p>;
  const w = 600; const max = Math.max(1, ...data.map(d => d.value)); const px = (i: number) => 12 + i * (w - 24) / (data.length - 1); const py = (v: number) => height - 24 - (height - 40) * v / max;
  const line = data.map((d, i) => `${i ? 'L' : 'M'}${px(i).toFixed(1)},${py(d.value).toFixed(1)}`).join(' ');
  return <svg viewBox={`0 0 ${w} ${height}`} style={{ width: '100%', height }} role="img" aria-label="Courbe">
    <defs><linearGradient id="lcg" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stopColor="var(--accent,#4f53b7)" stopOpacity=".3" /><stop offset="1" stopColor="var(--accent,#4f53b7)" stopOpacity="0" /></linearGradient></defs>
    {[0, .5, 1].map(f => <line key={f} x1="0" x2={w} y1={height - 24 - (height - 40) * f} y2={height - 24 - (height - 40) * f} stroke="var(--border)" strokeDasharray="3 4" />)}
    <path d={`${line} L${px(data.length - 1)},${height - 24} L${px(0)},${height - 24} Z`} fill="url(#lcg)" /><path d={line} fill="none" stroke="var(--accent,#4f53b7)" strokeWidth="2.5" strokeLinejoin="round" strokeLinecap="round" />
    {data.map((d, i) => <circle key={i} cx={px(i)} cy={py(d.value)} r="3.2" fill="var(--surface)" stroke="var(--accent,#4f53b7)" strokeWidth="2"><title>{`${d.label} : ${d.value}`}</title></circle>)}
    <text x="12" y={height - 6} fontSize="10" fill="var(--muted)">{data[0].label.slice(5)}</text><text x={w - 12} y={height - 6} fontSize="10" textAnchor="end" fill="var(--muted)">{data[data.length - 1].label.slice(5)}</text>
    <text x="12" y="12" fontSize="10" fill="var(--muted)">max {nf(max)}</text></svg>;
}
export function Donut({ data, size = 150 }: { data: Pt[]; size?: number }) {
  const total = data.reduce((s, d) => s + d.value, 0); if (!total) return <p className="x-chart-empty">Aucune donnée.</p>;
  const r = 52; const c = 2 * Math.PI * r; let off = 0;
  return <div className="x-donut"><svg viewBox="0 0 140 140" width={size} height={size} role="img" aria-label="Répartition"><circle cx="70" cy="70" r={r} fill="none" stroke="var(--soft)" strokeWidth="18" />
    {data.filter(d => d.value > 0).map((d, i) => { const len = c * d.value / total; const el = <circle key={i} cx="70" cy="70" r={r} fill="none" stroke={COLORS[i % COLORS.length]} strokeWidth="18" strokeDasharray={`${len} ${c - len}`} strokeDashoffset={-off} transform="rotate(-90 70 70)"><title>{`${d.label} : ${d.value}`}</title></circle>; off += len; return el; })}
    <text x="70" y="74" textAnchor="middle" fontSize="20" fontWeight="800" fill="var(--ink)">{nf(total)}</text></svg>
    <ul>{data.map((d, i) => <li key={i}><i style={{ background: COLORS[i % COLORS.length] }} />{d.label}<b>{d.value} · {Math.round(d.value * 100 / total)} %</b></li>)}</ul></div>;
}
export function HBars({ data, suffix = '' }: { data: Pt[]; suffix?: string }) {
  if (!data.length) return <p className="x-chart-empty">Aucune donnée.</p>; const max = Math.max(1, ...data.map(d => d.value));
  return <div className="x-hbars">{data.map((d, i) => <div key={i}><span title={d.label}>{d.label}</span><div className="x-bar"><i style={{ width: `${d.value * 100 / max}%` }} /></div><b>{nf(d.value)}{suffix}</b></div>)}</div>;
}
