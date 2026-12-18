import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { HashRouter } from 'react-router-dom';
import App from './App';
import { AuthProvider } from './auth';
import { CartProvider } from './cart';
import { BatasGalat, GulirKeAtas } from './galat';
import './styles.css';

createRoot(document.getElementById('root') as HTMLElement).render(
  <StrictMode>
    <HashRouter>
      <AuthProvider>
        <CartProvider>
          <BatasGalat>
            <GulirKeAtas />
            <App />
          </BatasGalat>
        </CartProvider>
      </AuthProvider>
    </HashRouter>
  </StrictMode>,
);