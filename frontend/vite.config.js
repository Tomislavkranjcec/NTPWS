import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// Dev: Vite (5173) prosljeđuje /api i /media na PHP poslužitelj (8000) – isti origin, pa kolačić sesije radi.
// Build: izlaz ide u backend/public/dist i poslužuje ga PHP front controller.
export default defineConfig(({ command }) => ({
  plugins: [react()],
  base: command === 'build' ? '/dist/' : '/',
  server: {
    port: 5173,
    proxy: {
      '/api': 'http://127.0.0.1:8000',
      '/media': 'http://127.0.0.1:8000',
    },
  },
  build: {
    outDir: '../backend/public/dist',
    emptyOutDir: true,
  },
}))
