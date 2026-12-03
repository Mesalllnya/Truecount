import { useCallback, useEffect, useRef, useState } from 'react'
import { Navigate, useNavigate, useParams } from 'react-router-dom'
import { apiUrl } from '../lib/appConfig'
import './UserSecurityLogPage.css'

const METHOD_LABELS = { webauthn: 'Windows Hello', dongle: 'Dongle USB', password: 'Kata Sandi' }
const METHOD_COLORS = { webauthn: '#3468b0', dongle: '#2a7a3b', password: '#F13C35' }
const PAGE_SIZE = 10

/* Daftar nomor halaman yang ditampilkan (maks. 7 tombol + elipsis). */
function getPageNumbers(current, total) {
  if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1)

  const pages = [1]
  const start = Math.max(2, current - 1)
  const end = Math.min(total - 1, current + 1)

  if (start > 2) pages.push('…')
  for (let p = start; p <= end; p += 1) pages.push(p)
  if (end < total - 1) pages.push('…')
  pages.push(total)

  return pages
}

/* ── Ikon ─────────────────────────────────────────────────── */
function ArrowLeftIcon() {
  return (
    <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
      stroke="currentColor" strokeWidth="2"
      strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M19 12H5M5 12l7 7M5 12l7-7" />
    </svg>
  )
}

function CameraIcon() {
  return (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z" />
      <circle cx="12" cy="13" r="4" />
    </svg>
  )
}

function CloseIcon() {
  return (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
      <line x1="18" y1="6" x2="6" y2="18" />
      <line x1="6" y1="6" x2="18" y2="18" />
    </svg>
  )
}

/* ── Helper format waktu ──────────────────────────────────── */
function formatDateTime(iso) {
  if (!iso) return '-'
  const d = new Date(String(iso).replace(' ', 'T'))
  if (Number.isNaN(d.getTime())) return '-'
  return d.toLocaleString('id-ID', {
    day: '2-digit', month: '2-digit', year: 'numeric',
    hour: '2-digit', minute: '2-digit', second: '2-digit',
  })
}

/* ── Komponen foto (fetch dengan token → blob URL) ─────────── */
function AttemptPhoto({ attemptId, onOpen }) {
  const [url, setUrl] = useState(null)
  // null = belum selesai, 'not-found' = foto tidak ada, 'decrypt' = gagal dekripsi
  const [failed, setFailed] = useState(null)

  useEffect(() => {
    let objectUrl = null
    let cancelled = false
    const token = localStorage.getItem('tc_token')
    fetch(apiUrl(`/auth/attempts/${attemptId}/photo`), {
      headers: { Authorization: `Bearer ${token}` },
    })
      .then(res => {
        if (!res.ok) throw new Error(res.status === 404 ? 'not-found' : 'decrypt')
        return res.blob()
      })
      .then(blob => {
        if (cancelled) return
        objectUrl = URL.createObjectURL(blob)
        setUrl(objectUrl)
      })
      .catch(err => {
        if (!cancelled) setFailed(err?.message ?? 'decrypt')
      })
    return () => {
      cancelled = true
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [attemptId])

  if (failed) {
    const msg = failed === 'not-found'
      ? 'Foto tidak ditemukan di penyimpanan.'
      : 'Gagal mendekripsi foto keamanan.'
    return (
      <span className="log-photo-error" role="alert" aria-label={msg}>
        {msg}
      </span>
    )
  }

  if (!url) {
    return <span className="log-photo-loading" aria-hidden="true" />
  }

  return (
    <button
      type="button"
      className="log-photo-btn"
      onClick={() => onOpen(url)}
      title="Perbesar foto"
      aria-label="Perbesar foto kamera"
    >
      <img src={url} alt="Foto kamera saat percobaan login" className="log-photo-img" />
    </button>
  )
}

/* ── Lightbox sederhana ───────────────────────────────────── */
function PhotoLightbox({ url, onClose }) {
  if (!url) return null
  return (
    <div className="log-lightbox" onClick={onClose} role="dialog" aria-modal="true" aria-label="Foto kamera">
      <button className="log-lightbox-close" onClick={onClose} aria-label="Tutup">
        <CloseIcon />
      </button>
      <img src={url} alt="Foto kamera diperbesar" className="log-lightbox-img" onClick={e => e.stopPropagation()} />
    </div>
  )
}

/* ── Halaman utama ────────────────────────────────────────── */
export default function UserSecurityLogPage() {
  const { userId } = useParams()
  const navigate = useNavigate()
  const token = localStorage.getItem('tc_token')

  const [user, setUser] = useState(null)
  const [attempts, setAttempts] = useState([])
  const [pagination, setPagination] = useState(null)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [lightboxUrl, setLightboxUrl] = useState(null)
  const listRef = useRef(null)
  const isFirstPageRender = useRef(true)

  // Info pengguna — cukup dimuat sekali per user.
  useEffect(() => {
    if (!token) return undefined
    let cancelled = false

    fetch(apiUrl(`/users/search?id=${encodeURIComponent(userId)}`), {
      headers: { Authorization: `Bearer ${token}` },
    })
      .then(async res => {
        const data = await res.json()
        if (!res.ok) throw new Error(data.error || 'Gagal memuat data pengguna.')
        if (!cancelled) setUser(data.users?.[0] ?? null)
      })
      .catch(err => {
        if (cancelled) return
        setError(err?.message === 'Failed to fetch'
          ? 'Tidak dapat terhubung ke server.'
          : (err?.message || 'Gagal memuat data pengguna.'))
      })

    return () => { cancelled = true }
  }, [userId, token])

  // Riwayat percobaan login — dipaginasi di server (10 per halaman).
  const loadAttempts = useCallback(async () => {
    if (!token) return
    setLoading(true)
    setError('')
    try {
      const res = await fetch(
        apiUrl(`/auth/attempts/list?user_id=${encodeURIComponent(userId)}&page=${page}&limit=${PAGE_SIZE}`),
        { headers: { Authorization: `Bearer ${token}` } },
      )
      const data = await res.json()
      if (!res.ok) throw new Error(data.error || 'Gagal memuat log keamanan.')

      const meta = data.pagination ?? null
      // Halaman aktif bisa melewati batas bila data berubah — mundurkan otomatis.
      if (meta && meta.total_pages > 0 && page > meta.total_pages) {
        setPage(meta.total_pages)
        return
      }

      setAttempts(data.attempts ?? [])
      setPagination(meta)
    } catch (err) {
      setAttempts([])
      setPagination(null)
      setError(err?.message === 'Failed to fetch'
        ? 'Tidak dapat terhubung ke server.'
        : (err?.message || 'Gagal memuat log keamanan.'))
    } finally {
      setLoading(false)
    }
  }, [userId, token, page])

  useEffect(() => { loadAttempts() }, [loadAttempts])

  // Setelah ganti halaman, gulir ke awal daftar (bukan pada render pertama).
  useEffect(() => {
    if (isFirstPageRender.current) {
      isFirstPageRender.current = false
      return
    }
    listRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }, [page])

  const goToPage = useCallback((next) => {
    const total = pagination?.total_pages ?? 1
    setPage(Math.max(1, Math.min(next, total)))
  }, [pagination])

  if (!token) return <Navigate to="/masuk" replace />

  return (
    <div className="dash-shell">
      <main className="dash-main dash-main--admin">
        <div className="log-back-row">
          <button type="button" className="copy-btn" onClick={() => navigate('/dasbor')}>
            <ArrowLeftIcon /> Kembali ke Dasbor
          </button>
        </div>

        {/* ── Header user ── */}
        <section className="admin-panel" aria-label="Info pengguna">
          <div className="admin-head">
            <div className="admin-title">
              <h1>Log Keamanan Pengguna</h1>
              <p>Riwayat percobaan login beserta foto kamera yang diambil pada setiap percobaan.</p>
            </div>
          </div>

          {user && (
            <div className="log-user-card">
              <div className="log-user-avatar" aria-hidden="true">
                {user.username?.charAt(0)?.toUpperCase() ?? '?'}
              </div>
              <div className="log-user-info">
                <div className="log-user-name">
                  <strong>{user.username ?? '-'}</strong>
                  <span className={`badge ${user.role === 'admin' ? 'badge--active' : 'badge--draft'}`}>
                    {user.role === 'admin' ? 'Admin' : 'Pemilih'}
                  </span>
                </div>
                <span className="log-user-email">{user.email ?? '-'}</span>
              </div>
            </div>
          )}
        </section>

        {error && <p className="invite-error" role="alert">{error}</p>}

        {/* ── Daftar percobaan login ── */}
        <section ref={listRef} className="admin-panel log-list-section" aria-label="Riwayat percobaan login" style={{ marginTop: '2rem' }}>
          <div className="invite-card">
            <div className="invite-list-head" aria-hidden="true">
              <span>Foto</span>
              <span>Waktu</span>
              <span>Metode</span>
              <span>Status</span>
              <span>IP Address</span>
              <span>Keterangan</span>
            </div>

            {loading && <p className="invite-list-note">Memuat log keamanan…</p>}

            {!loading && attempts.length === 0 && (
              <p className="invite-list-note">Belum ada percobaan login tercatat untuk pengguna ini.</p>
            )}

            {!loading && attempts.map(a => (
              <div className="invite-row log-row" key={a.id}>
                <div className="invite-cell">
                  <span className="invite-cell-label">Foto</span>
                  {a.photo_path ? (
                    <AttemptPhoto attemptId={a.id} onOpen={setLightboxUrl} />
                  ) : (
                    <span className="log-photo-empty" aria-hidden="true">
                      <CameraIcon />
                    </span>
                  )}
                </div>
                <div className="invite-cell">
                  <span className="invite-cell-label">Waktu</span>
                  <span style={{ fontSize: '0.82rem' }}>{formatDateTime(a.created_at)}</span>
                </div>
                <div className="invite-cell">
                  <span className="invite-cell-label">Metode</span>
                  <span className="badge" style={{ backgroundColor: METHOD_COLORS[a.method] + '20', color: METHOD_COLORS[a.method], borderColor: METHOD_COLORS[a.method] }}>
                    {METHOD_LABELS[a.method] ?? a.method}
                  </span>
                </div>
                <div className="invite-cell">
                  <span className="invite-cell-label">Status</span>
                  <span className={`badge ${a.success ? 'badge--active' : 'badge--dibatalkan'}`}>
                    {a.success ? 'Berhasil' : 'Gagal'}
                  </span>
                </div>
                <div className="invite-cell">
                  <span className="invite-cell-label">IP</span>
                  <span style={{ fontFamily: 'monospace', fontSize: '0.75rem' }}>{a.ip_address ?? '-'}</span>
                </div>
                <div className="invite-cell">
                  <span className="invite-cell-label">Keterangan</span>
                  <span style={{ color: a.success ? 'var(--muted)' : '#b91c1c', fontSize: '0.75rem' }}>
                    {a.error ?? (a.success ? 'Login berhasil' : '-')}
                  </span>
                </div>
              </div>
            ))}

            {/* ── Kontrol paginasi ── */}
            {pagination && pagination.total_pages > 1 && (
              <nav className="log-pagination" aria-label="Navigasi halaman log keamanan">
                <span className="log-pagination-info">
                  Halaman <strong>{page}</strong> dari <strong>{pagination.total_pages}</strong>
                  {' '}({pagination.total} percobaan)
                </span>
                <div className="log-pagination-nav">
                  <button
                    type="button"
                    className="log-page-btn log-page-btn--nav"
                    onClick={() => goToPage(page - 1)}
                    disabled={loading || page <= 1}
                  >
                    ← Sebelumnya
                  </button>
                  <div className="log-pagination-pages">
                    {getPageNumbers(page, pagination.total_pages).map((p, i) => (
                      typeof p === 'number' ? (
                        <button
                          key={`page-${p}`}
                          type="button"
                          className={`log-page-btn${p === page ? ' log-page-btn--active' : ''}`}
                          onClick={() => goToPage(p)}
                          disabled={loading}
                          aria-current={p === page ? 'page' : undefined}
                          aria-label={`Halaman ${p}`}
                        >
                          {p}
                        </button>
                      ) : (
                        <span key={`ellipsis-${i}`} className="log-page-ellipsis" aria-hidden="true">…</span>
                      )
                    ))}
                  </div>
                  <button
                    type="button"
                    className="log-page-btn log-page-btn--nav"
                    onClick={() => goToPage(page + 1)}
                    disabled={loading || page >= pagination.total_pages}
                  >
                    Selanjutnya →
                  </button>
                </div>
              </nav>
            )}
          </div>
        </section>
      </main>

      <PhotoLightbox url={lightboxUrl} onClose={() => setLightboxUrl(null)} />
    </div>
  )
}
