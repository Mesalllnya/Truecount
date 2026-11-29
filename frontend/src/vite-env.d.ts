/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** Alamat server default saat build (fallback kalau app_config.json belum ada). */
  readonly VITE_DEFAULT_SERVER_URL?: string
  /** Mode default aplikasi: client | server | standalone. */
  readonly VITE_DEFAULT_MODE?: string
  /** Alamat backend yang dipakai saat dev server dinyalakan. Hanya mode dev. */
  readonly VITE_BACKEND_URL?: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
