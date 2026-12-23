import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
  plugins: [vue()],
  server: {
    proxy: {
      '/api': process.env.VITE_BACKEND_URL || 'http://127.0.0.1:8000',
      '/admin-api': process.env.VITE_BACKEND_URL || 'http://127.0.0.1:8000',
    },
  },
})
