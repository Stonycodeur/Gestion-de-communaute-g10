// Extrait tous les textes français de l'interface (JSX, attributs, messages PHP) → src/i18n/catalog.json
import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
const walk = (d, ext, out = []) => { for (const f of readdirSync(d)) { const p = join(d, f); if (statSync(p).isDirectory()) { if (!['node_modules', 'dist', 'tests', 'i18n'].includes(f)) walk(p, ext, out); } else if (ext.some(e => p.endsWith(e))) out.push(p); } return out; };
const keys = new Set(); const add = s => { s = s.replace(/\s+/g, ' ').trim(); if (s.length < 2 || s.length > 220 || !/\p{L}{2}/u.test(s) || /^[\w./:#-]+$/.test(s) || /[{}<>=;]|=>|\$\{|^\W/.test(s.replace(/^[«“"'’]/, '')) ) return; keys.add(s); };
for (const f of walk('src', ['.tsx'])) {
  const t = readFileSync(f, 'utf8');
  for (const m of t.matchAll(/>([^<>{}]*\p{L}[^<>{}]*)</gu)) add(m[1]);
  for (const m of t.matchAll(/\{\s*'((?:[^'\\]|\\.)+)'\s*\}/g)) add(m[1].replace(/\\'/g, "'"));
  for (const m of t.matchAll(/(?:placeholder|aria-label|title|alt|label|sub|confirmLabel)=(?:"([^"]+)"|\{'((?:[^'\\]|\\.)+)'\})/g)) add((m[1] || m[2]).replace(/\\'/g, "'"));
  for (const m of t.matchAll(/\[\s*'([^'\n]{2,60})'\s*,\s*(?:'[^'\n]+'|[A-Z][A-Za-z0-9]+)/g)) add(m[1]);                       // menus, onglets, tuples [clé, libellé]
  for (const m of t.matchAll(/(?:fail|ok|setError|setNotice|Error|alertDialog|confirmDialog|promptDialog)\(\s*(?:new Error\()?\s*'((?:[^'\\]|\\.)+)'/g)) add(m[1].replace(/\\'/g, "'"));
  for (const m of t.matchAll(/:\s*'((?:[^'\\\n]|\\.){3,70})'/g)) if (/[ éèàç]/.test(m[1])) add(m[1].replace(/\\'/g, "'"));
}
for (const f of walk('../api', ['.php'])) {
  if (f.includes('/database/') || f.includes('/cron/')) continue; const t = readFileSync(f, 'utf8');
  for (const m of t.matchAll(/'message'\s*=>\s*'((?:[^'\\]|\\.)+)'/g)) add(m[1].replace(/\\'/g, "'"));
}
const list = [...keys].sort((a, b) => a.localeCompare(b, 'fr'));
writeFileSync('src/i18n/catalog.json', JSON.stringify(list, null, 0));
console.log(list.length + ' textes extraits');
