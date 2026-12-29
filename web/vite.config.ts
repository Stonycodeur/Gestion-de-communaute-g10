/// <reference types="vitest" />
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
  server: { port: 5173, host: true, proxy: { '/api': { target: process.env.VITE_PROXY_TARGET || 'http://127.0.0.1:8000', changeOrigin: true } } },
  preview: { proxy: { '/api': { target: process.env.VITE_PROXY_TARGET || 'http://127.0.0.1:8000', changeOrigin: true } } },
  test: { env: { VITE_API_DIRECT: '1', VITE_API_URL: 'http://127.0.0.1:8000' }, environment: 'jsdom', testTimeout: 15000, hookTimeout: 20000, include: ['tests/**/*.test.tsx'] },
});
