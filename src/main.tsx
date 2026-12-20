import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { HashRouter } from 'react-router'
import './styles/global.css';
import App from './App.tsx'
import QrConfirmation from './components/QrConfirmation/QrConfirmation';
import { captureQrToken, createQrConfirmation } from './utils/qrVisit';

const confirmQrVisit = createQrConfirmation(captureQrToken(window.location, window.history));

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <HashRouter>
      <QrConfirmation confirm={confirmQrVisit} />
      <App />
    </HashRouter>
  </StrictMode>,
)
