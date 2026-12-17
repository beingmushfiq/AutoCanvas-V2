/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv } from 'vite'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')

  return {
    plugins: [react(), tailwindcss()],
    server: {
      port: 5173,
      strictPort: true,
      proxy: {
        // Same-origin API in development: cookies stay first-party and no CORS is needed.
        '/api': {
          target: env.API_PROXY_TARGET ?? 'http://localhost:8000',
          changeOrigin: false,
          // `php artisan serve` (the single-threaded PHP built-in server) closes each
          // connection after responding. The proxy's default agent pools and reuses
          // keep-alive sockets, so it can send a request down a socket the server has
          // already closed, surfacing as an intermittent ECONNRESET / empty response.
          // A fresh connection per request avoids that. (A single-socket agent was
          // tried and is worse: one hung request then blocks every queued one.)
          agent: false,
        },
      },
    },
    test: {
      environment: 'jsdom',
      setupFiles: ['./src/test/setup.ts'],
      css: false,
      restoreMocks: true,
      // Full-app tests (router + Radix + user-event) need headroom on loaded machines and CI.
      testTimeout: 15_000,
    },
  }
})
