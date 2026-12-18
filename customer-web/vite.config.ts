import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Dev (npm run dev): disajikan di root (localhost:5175).
// Build (npm run build): keluar ke ..\public\belanja dan disajikan di /belanja/ oleh backend.
export default defineConfig(({ command }) => ({
  plugins: [react()],
  base: command === 'build' ? '/belanja/' : '/',
  server: { port: 5175 },
  build: {
    outDir: '../public/belanja',
    emptyOutDir: true,
  },
}));