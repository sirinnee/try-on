import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'

// In development, API calls go to the Symfony server (port 8000 by default).
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, '.', '')

  return {
    plugins: [react()],
    server: {
      proxy: {
        '/api': env.VITE_API_TARGET || 'http://127.0.0.1:8000',
      },
    },
  }
})
