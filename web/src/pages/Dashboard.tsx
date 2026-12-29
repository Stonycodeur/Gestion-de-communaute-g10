import Roles from './admin/Roles';
import Billing from './admin/Billing';
import MemberCardView from './member/MemberCard';
import Reports from './admin/Reports';
import Backups from './admin/Backups';
import MemberCardsAdmin from './admin/MemberCardsAdmin';
import SettingsModule from './member/Settings';
import SupportCenter from './shared/Support';
import Chat from './shared/Chat';
import DocumentsModule from './shared/Documents';
import NotificationsModule from './shared/Notifications';
import PollsModule from './shared/Polls';
import { useNavigate } from 'react-router-dom';
import { useEffect, useState } from 'react';
import { Users, CalendarDays, MessageCircle, CreditCard, Settings, Globe2, ChevronRight, ArrowUpRight, UserRound, BookOpen, MapPin } from 'lucide-react';
import { API, getToken } from '../lib/api';
import MembersManagement from './admin/MembersManagement';
import UsersPage from './admin/Users';
import DirectoryModule from './member/Directory';
import ProfileModule from './member/Profile';
import GeographyManager from './admin/Geography';
import Feed from './member/Feed';
import ModerationCenter from './admin/ModerationCenter';
import Announcements from './shared/Announcements';
import CalendarView from './shared/CalendarView';
import Localization from './admin/Localization';
import MembershipModule from './shared/Membership';
import EventsModule from './shared/Events';
import AcademyModule from './shared/Academy';
import AdminGovernance from './admin/Governance';
import MeetingsModule from './shared/Meetings';

async function apiCall(url:string,method='GET',payload?:any){const r=await fetch(`${API}${url}`,{method,headers:{'Content-Type':'application/json',Authorization:`Bearer ${getToken()}`},body:payload?JSON.stringify(payload):undefined});const d=await r.json().catch(()=>({}));if(!r.ok)throw new Error(d.message||'Erreur API');return d}
export default function Dashboard({admin,title}:{admin:boolean;title:string}){
 const navigate=useNavigate();
 const [events,setEvents]=useState<any[]>([]);
 const [memberCount,setMemberCount]=useState<number|null>(null);
 const [branchCount,setBranchCount]=useState<number|null>(null);
 const [loading,setLoading]=useState(true);
 const [loadError,setLoadError]=useState('');
 useEffect(()=>{
  let alive=true;
  const token=getToken();
  const headers={Authorization:`Bearer ${token}`};
  async function read(url:string){const response=await fetch(`${API}${url}`,{headers});const data=await response.json();if(!response.ok)throw new Error(data.message||'Chargement des données impossible');return data;}
  async function load(){
   setLoading(true);setLoadError('');
   const tasks:Promise<void>[]=[];
   tasks.push(read(admin?'/api/admin/events':'/api/events').then(d=>{if(alive)setEvents(Array.isArray(d.events)?d.events:[])}));
   if(admin){
    tasks.push(read('/api/admin/members').then(d=>{if(alive)setMemberCount(Number(d.stats?.total ?? d.stats?.active ?? (Array.isArray(d.members)?d.members.length:0)))}));
    tasks.push(read('/api/admin/branches').then(d=>{if(alive)setBranchCount(Array.isArray(d.branches)?d.branches.length:0)}));
   }
   const results=await Promise.allSettled(tasks);
   if(alive){const failed=results.some(r=>r.status==='rejected');if(failed)setLoadError('Certaines données n’ont pas pu être chargées depuis l’API. Vérifiez la connexion et les autorisations.');setLoading(false)}
  }
  void load();return()=>{alive=false};
 },[admin]);
 if(admin && title==='Gestion des membres') return <UsersPage/>;
 if(admin && title==='Gestion géographique') return <GeographyManager/>;
 if(admin && title==='Publications & modération') return <ModerationCenter/>;
 if(title==='Fil communautaire') return <Feed/>;
 if(title==='Annonces') return <Announcements/>;
 if(title==='Ma carte membre') return <MemberCardView/>;
 if(title==='Calendrier') return <CalendarView admin={admin}/>;
 if(admin && title==='Langues & fuseaux') return <Localization/>;
 if(admin && title==='Rôles & permissions') return <Roles/>;
 if(admin && title==='Adhésions & paiements') return <Billing/>;
 if(admin && title==='Rapports & statistiques') return <Reports/>;
 if(admin && title==='Sauvegardes & restauration') return <Backups/>;
 if(admin && title==='Cartes membres') return <MemberCardsAdmin call={apiCall}/>;
 if(admin && ['Paramètres','Paramètres système','Journaux d’audit'].includes(title)) return <AdminGovernance title={title}/>;
 if(title==='Mes préférences' || (!admin && title==='Paramètres')) return <SettingsModule/>;
 if(title==='Centre d’assistance') return <SupportCenter/>;
 if(admin && title==='Adhésions & paiements') return <MembershipModule admin={true}/>;
 if(title==='Événements') return <EventsModule admin={admin}/>;
 if(title==='Réunions') return <MeetingsModule admin={admin}/>;
 if(title==='Groupes & discussions') return <Chat/>;
 if(title==='Académie' || title==='Formations') return <AcademyModule admin={admin}/>;
 if(title==='Mon adhésion') return <MembershipModule admin={false}/>;
 if(title==='Annuaire') return <DirectoryModule/>;
 if(title==='Documents') return <DocumentsModule admin={admin}/>;
 if(title==='Notifications') return <NotificationsModule/>;
 if(title==='Votes & sondages') return <PollsModule admin={admin}/>;
 if(title==='Mon profil') return <ProfileModule/>;
 if(!['Vue d’ensemble','Tableau de bord'].includes(title)) return <div className="module-placeholder"><div className="placeholder-icon"><BookOpen size={28}/></div><h2>{title}</h2><p>Ce module n’est pas encore raccordé à ses données API. Aucune donnée fictive n’est affichée.</p><div className="placeholder-grid"><div><b>Accès sécurisé</b><span>Session authentifiée et contrôle du rôle côté API.</span></div><div><b>Données centralisées</b><span>MySQL via l’API REST G10.</span></div><div><b>Web & mobile</b><span>Interface responsive adaptée aux petits écrans.</span></div></div></div>;
 const formatDate=(value:any)=>{if(!value)return 'Date à confirmer';const d=new Date(value);return Number.isNaN(d.getTime())?'Date à confirmer':new Intl.DateTimeFormat(undefined,{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'}).format(d)};
 return <>
  <div className="welcome-banner"><div><span className="banner-tag">{admin?'ESPACE DE GESTION':'VOTRE COMMUNAUTÉ'}</span><h2>{admin?'Tableau de bord de la communauté':'Bienvenue dans votre espace'}</h2><p>{admin?'Consultez les indicateurs et événements disponibles dans les données de la plateforme.':'Retrouvez les événements et les services disponibles dans votre communauté.'}</p><button className="banner-button" onClick={()=>{window.location.href=`/${admin?'admin':'member'}/${admin?'events':'events'}`}}>Consulter les événements <ArrowUpRight size={16}/></button></div><div className="banner-globe"><Globe2 size={126}/><span className="globe-ring ring1"/><span className="globe-ring ring2"/></div></div>
  {loadError&&<div className="error" role="status">{loadError}</div>}
  <div className="stats-grid">
   {admin&&<div className="stat-card"><div className="stat-top"><span>Membres inscrits</span><span className="stat-icon"><Users size={19}/></span></div><div className="stat-value">{loading?'…':memberCount===null?'-':memberCount}</div><div className="stat-trend"><span>Source : API</span></div></div>}
   {admin&&<div className="stat-card"><div className="stat-top"><span>Branches</span><span className="stat-icon"><Globe2 size={19}/></span></div><div className="stat-value">{loading?'…':branchCount===null?'-':branchCount}</div><div className="stat-trend"><span>Source : API</span></div></div>}
   <div className="stat-card"><div className="stat-top"><span>Événements disponibles</span><span className="stat-icon"><CalendarDays size={19}/></span></div><div className="stat-value">{loading?'…':events.length}</div><div className="stat-trend"><span>Source : API</span></div></div>
  </div>
  <div className="content-grid">
   <div className="panel activity-panel"><div className="panel-heading"><div><h3>{admin?'Événements de la communauté':'Événements à découvrir'}</h3><p>Informations récupérées depuis le serveur</p></div><button className="text-button" onClick={()=>{navigate(`/${admin?'admin':'member'}/events`)}}>Voir tout <ChevronRight size={15}/></button></div>
    {loading?<p className="empty-state">Chargement des données…</p>:events.length===0?<p className="empty-state">Aucun événement disponible pour le moment.</p>:<div className="activity-list">{events.slice(0,6).map((event:any,index:number)=><div className="activity-item" key={event.id??`${event.title??'event'}-${index}`}><div className="activity-emoji"><CalendarDays size={18}/></div><div className="activity-text"><b>{event.title||event.name||'Événement sans titre'}</b><p>{event.description||event.location||'Aucune description renseignée.'}</p></div><time>{formatDate(event.starts_at||event.start_date||event.event_date)}</time></div>)}</div>}
   </div>
   <div className="panel events-panel"><div className="panel-heading"><div><h3>Prochains rendez-vous</h3><p>Événements enregistrés</p></div><CalendarDays size={19} className="panel-symbol"/></div>
    {loading?<p className="empty-state">Chargement…</p>:events.length===0?<p className="empty-state">Aucun rendez-vous enregistré.</p>:events.slice(0,4).map((event:any,index:number)=><div className="event-item" key={event.id??index}><div className="event-date"><CalendarDays size={19}/></div><div><b>{event.title||event.name||'Événement sans titre'}</b><p><MapPin size={12}/>{event.location||event.meeting_url||'Lieu non précisé'} · {formatDate(event.starts_at||event.start_date||event.event_date)}</p></div><ChevronRight size={16}/></div>)}
    <button className="event-all" onClick={()=>{navigate(`/${admin?'admin':'member'}/events`)}}>Tous les événements <ArrowUpRight size={15}/></button>
   </div>
  </div>
  <div className="bottom-grid"><div className="panel branch-panel"><div className="panel-heading"><div><h3>G10 International Community</h3><p>Un espace commun pour les membres et les branches.</p></div><Globe2 size={20}/></div><div className="map-visual"><div className="map-orbit"/><Globe2 size={96}/><div className="map-caption">CONNECTÉS SANS FRONTIÈRES</div></div></div><div className="panel quick-panel"><div className="panel-heading"><div><h3>Accès rapide</h3><p>Navigation vers les espaces de la plateforme</p></div></div><div className="quick-links"><button onClick={()=>{window.location.href=`/${admin?'admin':'member'}/profile`}}><UserRound/><span>Mon profil</span><ChevronRight/></button><button onClick={()=>{window.location.href=`/${admin?'admin':'member'}/groups`}}><MessageCircle/><span>Messages</span><ChevronRight/></button><button onClick={()=>{window.location.href=`/${admin?'admin':'member'}/membership`}}><CreditCard/><span>Mon adhésion</span><ChevronRight/></button><button onClick={()=>{window.location.href=`/${admin?'admin':'member'}/settings`}}><Settings/><span>Paramètres</span><ChevronRight/></button></div></div></div>
  <footer className="footer">© {new Date().getFullYear()} G10 International Community</footer>
 </>;
}
