import { defineConfig, type Plugin, type ProxyOptions } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import fs from 'node:fs';
import type { ClientRequest, IncomingMessage } from 'node:http';
import path from 'node:path';

const MIME_BY_EXT: Record<string, string> = {
  '.jpg': 'image/jpeg',
  '.jpeg': 'image/jpeg',
  '.png': 'image/png',
  '.webp': 'image/webp',
  '.gif': 'image/gif',
  '.svg': 'image/svg+xml',
};

/**
 * Serve `/storage/*` assets straight from `backend/storage/app/public` in dev
 * so parallel product/blog image loads never queue behind single-worker PHP.
 */
function devLocalStoragePlugin(): Plugin {
  const storageRoot = path.resolve(__dirname, '../backend/storage/app/public');
  return {
    name: 'dev-local-storage-assets',
    apply: 'serve',
    configureServer(server) {
      server.middlewares.use('/storage', (req, res, next) => {
        if (req.method !== 'GET' && req.method !== 'HEAD') {
          next();
          return;
        }

        const rawPath = (req.url ?? '/').split('?')[0] ?? '/';
        let decodedPath: string;
        try {
          decodedPath = decodeURIComponent(rawPath);
        } catch {
          next();
          return;
        }

        const relative = decodedPath.replace(/^\/+/, '');
        const resolved = path.resolve(storageRoot, relative);
        if (!resolved.startsWith(storageRoot + path.sep)) {
          next();
          return;
        }

        fs.stat(resolved, (err, stats) => {
          if (err || !stats.isFile()) {
            next();
            return;
          }
          const ext = path.extname(resolved).toLowerCase();
          res.setHeader('Content-Type', MIME_BY_EXT[ext] ?? 'application/octet-stream');
          res.setHeader('Content-Length', String(stats.size));
          res.setHeader('Cache-Control', 'public, max-age=3600');
          if (req.method === 'HEAD') {
            res.statusCode = 200;
            res.end();
            return;
          }
          fs.createReadStream(resolved).pipe(res);
        });
      });
    },
  };
}

export default defineConfig(({ mode }) => {
  const isE2E = mode === 'e2e' || process.env.VITE_APP_ENV === 'e2e';
  const backendTarget = process.env.BACKEND_URL || (isE2E ? 'http://127.0.0.1:8001' : 'http://127.0.0.1:8000');

  const defaultOrigin = isE2E ? 'http://localhost:4173' : 'http://localhost:5173';

  const ensureOriginHeader: NonNullable<ProxyOptions['configure']> = (proxy) => {
    proxy.on('proxyReq', (proxyReq: ClientRequest, req: IncomingMessage) => {
      if (!proxyReq.getHeader('origin')) {
        const referer = req.headers?.referer;
        if (referer) {
          try {
            proxyReq.setHeader('origin', new URL(referer).origin);
          } catch {
            proxyReq.setHeader('origin', defaultOrigin);
          }
        } else {
          proxyReq.setHeader('origin', defaultOrigin);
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
    plugins: [devLocalStoragePlugin(), react(), tailwindcss()],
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
    optimizeDeps: {
      include: [
        'react',
        'react-dom',
        'react-router',
        '@tanstack/react-query',
        'axios',
        'zustand',
        'react-hook-form',
        '@hookform/resolvers/zod',
        'zod',
        'lucide-react',
        'clsx',
        'tailwind-merge',
      ],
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
      pool: 'vmThreads',
      env: {
        VITE_API_BASE_URL: '/api/v1',
      },
      setupFiles: ['./src/test/setup.ts'],
      include: ['src/**/*.{test,spec}.{ts,tsx}'],
      exclude: ['e2e/**', 'node_modules/**', 'dist/**', 'dist-e2e/**'],
      css: false,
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
