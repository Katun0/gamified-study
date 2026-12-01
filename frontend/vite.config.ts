import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv } from 'vite'

// https://vite.dev/config/
export default defineConfig(({ command, mode }) => {
  const env = { ...loadEnv(mode, process.cwd(), ''), ...process.env }
  if (command === 'build' && !env.VITE_API_URL?.trim()) {
    throw new Error('Defina VITE_API_URL explicitamente para gerar o build.')
  }
  return { plugins: [react()] }
})
