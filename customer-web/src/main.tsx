import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import App from './App';
import { AuthProvider } from './auth';
import { CartProvider } from './cart';
import { BatasGalat, GulirKeAtas } from './galat';
import './styles.css';
import { mulaiMerek } from './branding';

// Alamat lama (/#/halaman dan /belanja/halaman) diubah menjadi /halaman, sehingga tautan yang sudah tersimpan tetap jalan.
{
  const { pathname, hash } = window.location;
  if (hash.startsWith('#/')) window.history.replaceState(null, '', hash.slice(1));
  else if (pathname === '/belanja' || pathname.startsWith('/belanja/')) window.history.replaceState(null, '', pathname.slice('/belanja'.length) || '/');
}

mulaiMerek();
createRoot(document.getElementById('root') as HTMLElement).render(
  <StrictMode>
    <BrowserRouter>
      <AuthProvider>
        <CartProvider>
          <BatasGalat>
            <GulirKeAtas />
            <App />
          </BatasGalat>
        </CartProvider>
      </AuthProvider>
    </BrowserRouter>
  </StrictMode>,
);