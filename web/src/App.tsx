import { useEffect, useState } from 'react';
import { Routes, Route, Navigate } from 'react-router-dom';
import { API, assetUrl } from './lib/api';
import type { Session } from './types/index';
import Verify from './pages/Verify';
import Login from './pages/Login';
import Shell from './components/Shell';
import RoomPage from './pages/Room';
import { MeProvider } from './lib/me';

export default function App(){
 useEffect(()=>{const savedTheme=localStorage.getItem('g10_theme');if(!document.documentElement.dataset.theme)document.documentElement.dataset.theme=savedTheme==='dark'?'dark':'light';},[]);
 const [session,setSession]=useState<Session|null>(()=>{try{return JSON.parse(localStorage.getItem('g10_session')||'null')}catch{return null}});
 const [authChecked,setAuthChecked]=useState(false); const [maintenance,setMaintenance]=useState(false); const [publicBrand,setPublicBrand]=useState<any>({});
 useEffect(()=>{fetch(`${API}/api/public/status`).then(r=>r.json()).then(d=>{setMaintenance(Boolean(d.maintenance));setPublicBrand(d.settings||{});const title=d.settings?.site_title;if(title)document.title=title;const href=d.settings?.favicon_path;let link=document.querySelector<HTMLLinkElement>('link[rel~=icon]');if(!link){link=document.createElement('link');link.rel='icon';document.head.appendChild(link)}link.type=href?'':'image/svg+xml';link.href=href?assetUrl(href):'/favicon.svg'}).catch(()=>{});},[]);
 useEffect(()=>{let alive=true; const token=localStorage.getItem('g10_token'); const cached=localStorage.getItem('g10_session');
  if(!token){setAuthChecked(true);return;}
  fetch(`${API}/api/auth/me`,{headers:{Authorization:`Bearer ${token}`}}).then(async r=>{if(!r.ok)throw new Error('Session invalide');const d=await r.json();const s:Session={name:d.user.name,role:(d.user.admin_space||['admin','super_admin','moderator'].includes(d.user.role))?'admin':'member',membershipActive:Boolean(d.user.membership_active),isSuper:d.user.role==='super_admin'};if(alive){localStorage.setItem('g10_session',JSON.stringify(s));setSession(s);}}).catch(()=>{if(alive){localStorage.removeItem('g10_token');localStorage.removeItem('g10_session');setSession(null);}}).finally(()=>{if(alive)setAuthChecked(true);});
  return()=>{alive=false;};
 },[]);
 const logout=()=>{const token=localStorage.getItem('g10_token');if(token)void fetch(`${API}/api/auth/logout`,{method:'POST',headers:{Authorization:`Bearer ${token}`}}).catch(()=>{});localStorage.removeItem('g10_session');localStorage.removeItem('g10_token');setSession(null)};
 if(!authChecked) return <div className="loading-screen">G10 Community <span>Vérification de la session…</span></div>;
 if(maintenance && session?.role!=='admin' && !window.location.pathname.startsWith('/admin') && !window.location.pathname.startsWith('/verify')) return <div className="maintenance-screen"><div className="maintenance-brand">G10</div><h1>{publicBrand.welcome_title||'Nous revenons bientôt'}</h1><p>{publicBrand.welcome_description||'La plateforme est temporairement en maintenance pour une amélioration de nos services.'}</p><span>Mode maintenance activé par l’administration</span></div>;
 return <Routes><Route path="/verify/:code" element={<Verify/>}/><Route path="/room/:code" element={<RoomPage/>}/><Route path="/login" element={<Login onLogin={setSession}/>}/><Route path="/" element={<Navigate to={session?(session.role==='admin'?'/admin':'/member'):'/login'} replace/>}/><Route path="/member/*" element={session?<Shell key="member" session={{...session,role:'member'}} onLogout={logout}/>:<Navigate to="/login" replace/>}/><Route path="/admin/*" element={session?.role==='admin'?<Shell key="admin" session={session} onLogout={logout}/>:<Navigate to="/login" replace/>}/><Route path="*" element={<Navigate to="/" replace/>}/></Routes>
}
