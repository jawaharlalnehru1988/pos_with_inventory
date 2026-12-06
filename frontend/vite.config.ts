import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import fs from 'node:fs';
import path from 'node:path';

const realRoot = fs.realpathSync(__dirname);

export default defineConfig(({ mode }) => ({
  root: realRoot,
  base: mode === 'production' ? '/app/' : '/',
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: {
      '@': path.resolve(realRoot, 'src'),
    },
  },
  server: {
    port: 5173,
    proxy: {
      '/api': {
        target: 'http://localhost:8088',
        changeOrigin: true,
      },
      '/sales': {
        target: 'http://localhost:8088',
        changeOrigin: true,
      },
      '/barcodes': {
        target: 'http://localhost:8088',
        changeOrigin: true,
      },
    },
  },
  build: {
    outDir: path.resolve(realRoot, '../dryfruits-pos-branch-testing/public/app'),
    emptyOutDir: true,
  },
}));
