import React from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import App from './App';
import { MeProvider } from './lib/me';
import { I18nProvider } from './lib/i18n';
import { DialogHost } from './lib/dialog';
import { FileViewerHost } from './components/FileViewer';
import 'flag-icons/css/flag-icons.min.css';
import './styles.css';
import './styles-studio.css';
import './styles-app.css';
import './styles-modules.css';
import './styles-chat.css';
import './styles-design.css';
createRoot(document.getElementById('root')!).render(<React.StrictMode><BrowserRouter future={{ v7_relativeSplatPath: true, v7_startTransition: true }}><I18nProvider><MeProvider><App /><DialogHost /><FileViewerHost /></MeProvider></I18nProvider></BrowserRouter></React.StrictMode>);

if ('serviceWorker' in navigator && import.meta.env.PROD) window.addEventListener('load', () => { navigator.serviceWorker.register('/sw.js').catch(() => undefined); });
