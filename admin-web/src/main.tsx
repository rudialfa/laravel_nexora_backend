import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import App from './App';
import { AuthProvider } from './auth';
import './styles.css';
import { mulaiMerek } from './branding';

// Alamat lama berbentuk /#/halaman diubah menjadi /halaman, sehingga tautan yang sudah tersimpan tetap jalan.
const dasar = import.meta.env.BASE_URL.replace(/\/$/, '');
if (window.location.hash.startsWith('#/')) {
  window.history.replaceState(null, '', dasar + window.location.hash.slice(1));
}

mulaiMerek();
createRoot(document.getElementById('root') as HTMLElement).render(
  <StrictMode>
    <BrowserRouter basename={dasar}>
      <AuthProvider>
        <App />
      </AuthProvider>
    </BrowserRouter>
  </StrictMode>,
);