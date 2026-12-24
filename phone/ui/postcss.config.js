import { fileURLToPath } from 'node:url'

// fileURLToPath, not URL.pathname: a path with spaces (or on Windows) stays a real path
export default {
  plugins: { tailwindcss: { config: fileURLToPath(new URL('./tailwind.config.ts', import.meta.url)) }, autoprefixer: {} },
}
