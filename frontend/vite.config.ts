import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwind from '@tailwindcss/vite';
const target = process.env.API_TARGET || 'http://127.0.0.1:8000';
export default defineConfig({
  plugins: [react(), tailwind()],
  server: {
    port: 5173,
    strictPort: true,
    proxy: { '/api': target, '/oauth': target, '/health': target },
  },
  build: {
    rollupOptions: { input: { app: 'index.html', docs: 'docs/index.html' } },
    chunkSizeWarningLimit: 1600,
  },
});
