import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import path from 'path';

export default defineConfig(({ mode }) => {
  const isE2E = mode === 'e2e' || process.env.VITE_APP_ENV === 'e2e';
  const backendTarget = process.env.BACKEND_URL || (isE2E ? 'http://127.0.0.1:8001' : 'http://127.0.0.1:8000');

  const ensureOriginHeader = (proxy: any) => {
    proxy.on('proxyReq', (proxyReq: any, req: any) => {
      if (!proxyReq.getHeader('origin')) {
        const referer = req.headers?.referer;
        if (referer) {
          try {
            proxyReq.setHeader('origin', new URL(referer).origin);
          } catch {
            proxyReq.setHeader('origin', 'http://localhost:5173');
          }
        } else {
          proxyReq.setHeader('origin', 'http://localhost:5173');
        }
      }
    });
  };

  const proxyConfig = {
    '/api': {
      target: backendTarget,
      changeOrigin: true,
      configure: ensureOriginHeader,
    },
    '/storage': {
      target: backendTarget,
      changeOrigin: true,
    },
    '/sanctum': {
      target: backendTarget,
      changeOrigin: true,
      configure: ensureOriginHeader,
    },
    '/sitemap.xml': {
      target: backendTarget,
      changeOrigin: true,
    },
    '/robots.txt': {
      target: backendTarget,
      changeOrigin: true,
    },
  };

  return {
    plugins: [react(), tailwindcss()],
    resolve: {
      alias: {
        '@': path.resolve(__dirname, './src'),
      },
    },
    server: {
      port: 5173,
      proxy: proxyConfig,
    },
    preview: {
      port: 4173,
      proxy: proxyConfig,
    },
    build: {
      rollupOptions: {
        output: {
          manualChunks: {
            vendor: ['react', 'react-dom', 'react-router', 'axios'],
            query: ['@tanstack/react-query'],
            ui: ['lucide-react', 'clsx', 'tailwind-merge'],
          },
        },
      },
    },
    test: {
      globals: true,
      environment: 'jsdom',
      setupFiles: ['./src/test/setup.ts'],
      include: ['src/**/*.{test,spec}.{ts,tsx}'],
      exclude: ['e2e/**', 'node_modules/**', 'dist/**', 'dist-e2e/**'],
      css: true,
      passWithNoTests: false,
      restoreMocks: true,
      unstubGlobals: true,
      unstubEnvs: true,
      coverage: {
        provider: 'v8',
        reporter: ['text', 'json', 'html'],
        include: ['src/**/*.{ts,tsx}'],
        exclude: [
          'src/**/*.test.{ts,tsx}',
          'src/**/*.d.ts',
          'src/test/**',
          'src/main.tsx',
        ],
      },
    },
  };
});
