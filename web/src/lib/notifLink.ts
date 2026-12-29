/** Destination d'une notification : lien enregistré, sinon déduit de son contenu (anciennes notifications). */
export function notifTarget(n: { title: string; body?: string | null; link?: string | null }, space: string): string | null {
  if (n.link) return n.link.replace('{space}', space);
  const t = `${n.title} ${n.body || ''}`.toLowerCase(); const rules: [RegExp, string][] = [[/carte membre/, 'card'], [/paiement|adh[ée]sion|formule|re[çc]u/, 'membership'], [/r[ée]union|salle/, 'meetings'], [/[ée]v[ée]nement|inscription|rappel/, 'events'], [/groupe|discussion|message/, 'groups'], [/assistance|demande|ticket/, 'support'], [/annonce/, 'announcements'], [/document/, 'documents'], [/sondage|vote/, 'polls'], [/commentaire|publication/, 'feed'], [/formation|cours|certificat/, 'academy'], [/compte|mot de passe|profil|r[ôo]le/, 'profile']];
  const hit = rules.find(([re]) => re.test(t)); return hit ? `/${space}/${hit[1]}` : null;
}
