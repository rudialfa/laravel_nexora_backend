import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Dev (npm run dev): disajikan di root (localhost:5174).
// Build (npm run build): keluar ke ..\public\seller dan disajikan di /seller/ oleh backend.
export default defineConfig(({ command }) => ({
  plugins: [react()],
  base: command === 'build' ? '/seller/' : '/',
  server: { port: 5174 },
  build: {
    outDir: '../public/seller',
    emptyOutDir: true,
  },
}));