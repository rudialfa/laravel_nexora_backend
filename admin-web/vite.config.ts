import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Dev (npm run dev): disajikan di root (localhost:5173).
// Build (npm run build): keluar ke ..\public\admin dan disajikan di /admin/ oleh backend.
export default defineConfig(({ command }) => ({
  plugins: [react()],
  base: command === 'build' ? '/admin/' : '/',
  server: { port: 5173 },
  build: {
    outDir: '../public/admin',
    emptyOutDir: true,
  },
}));