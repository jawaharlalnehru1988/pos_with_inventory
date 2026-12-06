import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import fs from 'node:fs';
import path from 'node:path';

const realRoot = fs.realpathSync(__dirname);

export default defineConfig({
  root: realRoot,
  plugins: [react()],
  resolve: {
    alias: {
      '@': path.resolve(realRoot, 'src'),
    },
  },
  test: {
    environment: 'jsdom',
    globals: true,
    setupFiles: ['./src/test/setup.ts'],
  },
});
