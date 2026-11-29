import basicSsl from '@vitejs/plugin-basic-ssl'
import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv } from 'vite'

// https://vite.dev/config/
// https://v2.tauri.app/start/frontend/vite/

// TC_HTTPS=1 (npm run dev:https) → mode demo browser via LAN:
// server HTTPS self-signed supaya kamera (getUserMedia) tersedia — browser
// hanya mengekspos kamera di secure context (HTTPS / localhost) — dan host
// dibuka agar bisa diakses dari HP / PC lain di jaringan yang sama.
const httpsMode = process.env.TC_HTTPS === '1'

// Route API backend yang diproxy ke PHP supaya halaman dan API berada di
// origin yang sama: tanpa CORS dan tanpa mixed content, sehingga alamat server
// bisa diisi https://<ip-lan>:5173 (sama dengan halaman).
// Targetnya dibaca dari frontend/.env (VITE_BACKEND_URL) begitu server dinyalakan.
const API_PREFIXES = [
  '/health',
  '/auth',
  '/invites',
  '/mfa',
  '/elections',
  '/users',
  '/voice-messages',
  '/encrypted-messages',
  '/dev',
  '/uploads',
  '/__tc-setup',
]

// Default proxy = backend PHP lokal (IPv4 dulu; localhost di Windows bisa
// resolve ke ::1 lebih dulu sehingga koneksi mundur).
const DEFAULT_BACKEND_URL = 'http://127.0.0.1:8000'

/** URL backend dari frontend/.env, sudah tanpa slash di ekor. */
function resolveBackendUrl(mode) {
  const env = loadEnv(mode, process.cwd(), 'VITE_')
  const raw = (env.VITE_BACKEND_URL || '').trim().replace(/\/+$/, '')
  return raw || DEFAULT_BACKEND_URL
}

function buildApiProxy(target) {
  return Object.fromEntries(
    API_PREFIXES.map((prefix) => [prefix, { target, changeOrigin: true }]),
  )
}

export default defineConfig(({ command, mode }) => {
  const backendUrl = resolveBackendUrl(mode)
  const apiProxy = buildApiProxy(backendUrl)

  if (command === 'serve') {
    console.log(`\n  [TrueCount] Backend: ${backendUrl}\n`)
  }

  return {
    plugins: [react(), ...(httpsMode ? [basicSsl()] : [])],

    // Tauri butuh file:// protocol untuk dev - disable HMR overlay di mode desktop
    clearScreen: false,

    server: {
      // Port tetap agar Tauri bisa menunjuk ke sini
      port: 5173,
      strictPort: true,
      // Tauri mendengarkan event dari host ini; mode HTTPS dibuka untuk LAN
      host: httpsMode ? true : 'localhost',
      // Allow Cloudflare Tunnel subdomains (DNS rebinding protection)
      allowedHosts: ['.trycloudflare.com'],
      // SPA fallback untuk React Router (handle refresh di route nested)
      historyApiFallback: true,
      // HMR untuk hot reload saat desktop dev (mode HTTPS: biarkan Vite
      // menentukan sendiri — wss — supaya halaman https tetap bisa HMR)
      ...(httpsMode
        ? {}
        : {
            hmr: {
              protocol: 'ws',
              host: 'localhost',
              port: 5183,
            },
          }),
      proxy: apiProxy,
      watch: {
        // Hindari Tauri rebuild berulang karena perubahan Rust
        ignored: ['**/src-tauri/**'],
      },
    },

    preview: {
      port: 4173,
      proxy: apiProxy,
    },

    build: {
      // Tauri butuh target ES2021+ dengan output yang efisien
      // Pakai target yang kompatibel dengan esbuild/terser
      target:
        command === 'build'
          ? ['es2020', 'chrome90', 'safari13']
          : undefined,
      // Jangan minify pada dev - mempercepat iterasi
      // Terser adalah default Vite 8+, lebih stabil untuk syntax modern
      minify: command === 'build' ? 'terser' : false,
      // Matikan laporan PLUGIN_TIMINGS rolldown (waktu callback plugin) -
      // terser memang berat tapi disengaja, laporan ini hanya noise di log build.
      rollupOptions: {
        checks: {
          bundlerTimings: false,
        },
      },
      // Tingkatkan batas chunk warning ke 1.5 MB
      chunkSizeWarningLimit: 1500,
      sourcemap: command !== 'build',
    },
  }
})
