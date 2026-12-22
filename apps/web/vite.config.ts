/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { VitePWA } from 'vite-plugin-pwa'
import { defineConfig, loadEnv } from 'vite'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')

  return {
    plugins: [
      react(),
      tailwindcss(),
      VitePWA({
        registerType: 'prompt',
        includeAssets: [
          'favicon.svg',
          'brand/favicon-16.svg',
          'brand/favicon-32.svg',
          'brand/symbol-light.svg',
          'brand/symbol-dark.svg',
          'brand/logo-horizontal-light.svg',
          'brand/logo-horizontal-dark.svg',
          'brand/apple-touch-icon.png',
          'brand/pwa-192.png',
          'brand/pwa-512.png',
          'brand/maskable-512.png',
        ],
        manifest: {
          name: 'AutoCanvas Studio',
          short_name: 'AutoCanvas',
          description:
            'Unified Editorial Studio for organic social, creative production, advertising operations, CRM, and AI automation.',
          theme_color: '#0b0f17',
          background_color: '#0b0f17',
          display: 'standalone',
          orientation: 'portrait-primary',
          start_url: '/home',
          scope: '/',
          categories: ['business', 'productivity', 'marketing'],
          icons: [
            {
              src: '/brand/pwa-192.png',
              sizes: '192x192',
              type: 'image/png',
            },
            {
              src: '/brand/pwa-512.png',
              sizes: '512x512',
              type: 'image/png',
            },
            {
              src: '/brand/maskable-512.png',
              sizes: '512x512',
              type: 'image/png',
              purpose: 'maskable',
            },
          ],
        },
        workbox: {
          globPatterns: ['**/*.{js,css,html,svg,png,woff2}'],
          navigateFallback: '/index.html',
          navigateFallbackDenylist: [
            /^\/api\//,
            /^\/sanctum\//,
            /^\/robots\.txt$/,
            /^\/sitemap\.xml$/,
            /^\/llms\.txt$/,
            /^\/llms-full\.txt$/,
          ],
          runtimeCaching: [
            {
              // Never cache authenticated API payloads or mutations offline.
              urlPattern: /^\/api\//,
              handler: 'NetworkOnly',
            },
            {
              urlPattern: /^\/sanctum\//,
              handler: 'NetworkOnly',
            },
          ],
        },
        devOptions: {
          enabled: false,
        },
      }),
    ],
    build: {
      chunkSizeWarningLimit: 600,
    },
    server: {
      port: 5173,
      strictPort: true,
      proxy: {
        // Same-origin API in development: cookies stay first-party and no CORS is needed.
        '/api': {
          target: env.API_PROXY_TARGET ?? 'http://localhost:8000',
          changeOrigin: false,
          agent: false,
        },
      },
    },
    test: {
      environment: 'jsdom',
      setupFiles: ['./src/test/setup.ts'],
      css: false,
      restoreMocks: true,
      testTimeout: 15_000,
    },
  }
})
