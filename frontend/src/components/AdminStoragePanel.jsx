import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import {
  AlertCircle,
  CheckCircle2,
  Download,
  File as FileIcon,
  FileArchive,
  FileText,
  Image as ImageIcon,
  Info,
  Loader2,
  Music,
  RefreshCw,
  Search,
  Trash2,
  UploadCloud,
  Video,
} from 'lucide-react'
import { apiUrl } from '../lib/appConfig'
import { useAuth } from '../hooks/useAuthSession'
import './AdminStoragePanel.css'

const MAX_FILE_SIZE = 20 * 1024 * 1024 // sinkron dengan backend (20 MB)
const TOAST_DURATION = 4500 // ms — notifikasi otomatis tertutup

const TOAST_ICON = {
  success: CheckCircle2,
  error: AlertCircle,
  info: Info,
}

async function readJson(response) {
  const text = await response.text()

  try {
    return text ? JSON.parse(text) : {}
  } catch {
    return {}
  }
}

function formatBytes(bytes) {
  const value = Number(bytes) || 0

  if (value >= 1024 * 1024) {
    return `${(value / (1024 * 1024)).toFixed(1)} MB`
  }

  if (value >= 1024) {
    return `${(value / 1024).toFixed(1)} KB`
  }

  return `${value} B`
}

function formatDate(value) {
  if (!value) return '-'

  const date = new Date(String(value).replace(' ', 'T'))

  if (Number.isNaN(date.getTime())) return String(value)

  return date.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

function typeLabel(mime) {
  if (!mime) return 'File'

  const map = {
    'application/pdf': 'PDF',
    'application/zip': 'ZIP',
    'application/x-7z-compressed': '7Z',
    'application/x-rar-compressed': 'RAR',
    'text/plain': 'Teks',
    'text/csv': 'CSV',
    'image/jpeg': 'Gambar',
    'image/png': 'Gambar',
    'image/webp': 'Gambar',
    'image/gif': 'Gambar',
  }

  return map[mime] ?? mime.split('/').pop()?.toUpperCase() ?? 'File'
}

function fileIcon(mime = '') {
  if (mime.startsWith('image/')) return ImageIcon
  if (mime.startsWith('audio/')) return Music
  if (mime.startsWith('video/')) return Video
  if (mime === 'application/pdf' || mime.startsWith('text/')) return FileText
  if (/zip|rar|7z|compressed|tar|gzip/.test(mime)) return FileArchive
  return FileIcon
}

export default function AdminStoragePanel() {
  const { token } = useAuth()

  const [files, setFiles] = useState([])
  const [usage, setUsage] = useState(null)
  const [query, setQuery] = useState('')
  const [loading, setLoading] = useState(true)
  const [uploading, setUploading] = useState(false)
  const [uploadProgress, setUploadProgress] = useState(null) // { index, total, name }
  const [dragging, setDragging] = useState(false)
  const [busyId, setBusyId] = useState(null)
  const [error, setError] = useState('')
  const [toasts, setToasts] = useState([])

  const inputRef = useRef(null)
  const dragDepth = useRef(0)
  const toastTimers = useRef(new Set())

  /* ── Notifikasi (toast) ─────────────────────────────── */
  const removeToast = useCallback(id => {
    setToasts(prev => prev.filter(toast => toast.id !== id))
  }, [])

  const pushToast = useCallback(
    (type, message) => {
      const id = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`

      setToasts(prev => [...prev.slice(-2), { id, type, message }])

      const timer = setTimeout(() => {
        toastTimers.current.delete(timer)
        removeToast(id)
      }, TOAST_DURATION)

      toastTimers.current.add(timer)
    },
    [removeToast],
  )

  /* Bersihkan timer notifikasi saat komponen dilepas. */
  useEffect(() => {
    const timers = toastTimers.current
    return () => {
      timers.forEach(timer => clearTimeout(timer))
      timers.clear()
    }
  }, [])

  /* Ambil data tanpa mengubah state loading — dipakai saat mount
     (supaya tidak ada setState sinkron di dalam useEffect). */
  const fetchFiles = useCallback(async () => {
    if (!token) return

    try {
      const response = await fetch(apiUrl('/admin/storage/list'), {
        headers: { Authorization: `Bearer ${token}` },
      })

      const data = await readJson(response)

      if (!response.ok) {
        throw new Error(data.error || 'Gagal memuat daftar file.')
      }

      setFiles(Array.isArray(data.files) ? data.files : [])
      setUsage(data.usage ?? null)
      setError('')
    } catch (err) {
      setError(err.message || 'Terjadi kesalahan.')
    } finally {
      setLoading(false)
    }
  }, [token])

  /* Versi dengan indikator loading — dipanggil dari aksi pengguna. */
  const loadFiles = useCallback(async () => {
    setLoading(true)
    await fetchFiles()
  }, [fetchFiles])

  useEffect(() => {
    fetchFiles()
  }, [fetchFiles])

  const filtered = useMemo(() => {
    const needle = query.trim().toLowerCase()

    if (!needle) return files

    return files.filter(
      file =>
        file.original_name?.toLowerCase().includes(needle) ||
        file.mime_type?.toLowerCase().includes(needle) ||
        typeLabel(file.mime_type).toLowerCase().includes(needle),
    )
  }, [files, query])

  const used = usage?.used ?? 0
  const quota = usage?.quota ?? 50 * 1024 * 1024
  const percent = quota > 0 ? Math.min(100, Math.round((used / quota) * 100)) : 0

  async function uploadFiles(fileList) {
    const incoming = Array.from(fileList || [])

    if (!incoming.length) return

    if (uploading) {
      pushToast('info', 'Masih ada upload yang berjalan — tunggu sebentar.')
      return
    }

    setError('')

    // Cek di sisi klien dulu (server tetap mengecek ulang).
    const rejected = []
    const accepted = []
    let remaining = usage?.remaining ?? quota

    for (const file of incoming) {
      if (file.size > MAX_FILE_SIZE) {
        rejected.push(`"${file.name}" melebihi 20 MB.`)
        continue
      }

      if (file.size > remaining) {
        rejected.push(`Kuota tidak cukup untuk "${file.name}".`)
        continue
      }

      remaining -= file.size
      accepted.push(file)
    }

    if (rejected.length) {
      pushToast('error', rejected.join(' '))
    }

    if (!accepted.length) return

    setUploading(true)
    setUploadProgress({ index: 1, total: accepted.length, name: accepted[0].name })

    let uploaded = 0
    let firstError = ''

    for (let i = 0; i < accepted.length; i += 1) {
      const file = accepted[i]

      setUploadProgress({ index: i + 1, total: accepted.length, name: file.name })

      const form = new FormData()
      form.append('file', file)

      try {
        const response = await fetch(apiUrl('/admin/storage/upload'), {
          method: 'POST',
          headers: { Authorization: `Bearer ${token}` },
          body: form,
        })

        const data = await readJson(response)

        if (!response.ok) {
          firstError = data.error || `Gagal mengunggah "${file.name}".`
          break
        }

        uploaded += 1

        if (data.file?.usage) setUsage(data.file.usage)
      } catch (err) {
        firstError = err.message || `Gagal mengunggah "${file.name}".`
        break
      }
    }

    setUploadProgress(null)
    setUploading(false)

    if (firstError) {
      pushToast('error', firstError)
    }

    if (uploaded > 0) {
      pushToast(
        'success',
        uploaded === 1
          ? '1 file berhasil diunggah dan dienkripsi.'
          : `${uploaded} file berhasil diunggah dan dienkripsi.`,
      )
    }

    await loadFiles()
  }

  async function handleDownload(file) {
    setError('')
    setBusyId(file.id)

    try {
      const response = await fetch(
        apiUrl(`/admin/storage/${file.id}/download`),
        { headers: { Authorization: `Bearer ${token}` } },
      )

      if (!response.ok) {
        const data = await readJson(response)
        throw new Error(data.error || 'Gagal mengunduh file.')
      }

      const blob = await response.blob()
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')

      anchor.href = url
      anchor.download = file.original_name || 'download'
      document.body.appendChild(anchor)
      anchor.click()
      anchor.remove()

      setTimeout(() => URL.revokeObjectURL(url), 1000)

      pushToast(
        'success',
        `"${file.original_name}" berhasil diunduh & didekripsi.`,
      )
    } catch (err) {
      pushToast('error', err.message || 'Gagal mengunduh file.')
    } finally {
      setBusyId(null)
    }
  }

  async function handleDelete(file) {
    const confirmed = window.confirm(
      `Hapus "${file.original_name}"? File akan dihapus dari disk dan database.`,
    )

    if (!confirmed) return

    setError('')
    setBusyId(file.id)

    try {
      const response = await fetch(apiUrl(`/admin/storage/${file.id}`), {
        method: 'DELETE',
        headers: { Authorization: `Bearer ${token}` },
      })

      const data = await readJson(response)

      if (!response.ok) {
        throw new Error(data.error || 'Gagal menghapus file.')
      }

      pushToast('success', `"${file.original_name}" berhasil dihapus.`)
      await loadFiles()
    } catch (err) {
      pushToast('error', err.message || 'Gagal menghapus file.')
    } finally {
      setBusyId(null)
    }
  }

  function openPicker() {
    inputRef.current?.click()
  }

  function handleDrop(event) {
    event.preventDefault()
    dragDepth.current = 0
    setDragging(false)

    const dropped = event.dataTransfer?.files

    if (!dropped || dropped.length === 0) {
      pushToast('info', 'Tidak ada file yang terdeteksi. Seret file (bukan teks/tautan).')
      return
    }

    uploadFiles(dropped)
  }

  function handleDragEnter(event) {
    event.preventDefault()
    dragDepth.current += 1
    setDragging(true)
  }

  function handleDragLeave(event) {
    event.preventDefault()
    dragDepth.current = Math.max(0, dragDepth.current - 1)

    if (dragDepth.current === 0) setDragging(false)
  }

  return (
    <div className="storage-panel" aria-busy={uploading}>
      {error && (
        <div className="encrypted-alert error" role="alert">
          {error}
        </div>
      )}

      <section className="encrypted-card">
        <div className="encrypted-card-heading">
          <h2>Penyimpanan File Aman</h2>
          <p>
            File otomatis dienkripsi sebelum disimpan dan hanya bisa dibuka
            oleh akun ini.
          </p>
        </div>

        <div className="storage-quota">
          <div className="storage-quota-bar" aria-hidden="true">
            <span
              className={`storage-quota-fill${percent >= 90 ? ' storage-quota-fill--warn' : ''}`}
              style={{ width: `${percent}%` }}
            />
          </div>
          <p className="storage-quota-text">
            Terpakai <strong>{formatBytes(used)}</strong> dari{' '}
            <strong>{formatBytes(quota)}</strong>
            {usage ? ` · sisa ${formatBytes(usage.remaining)}` : ''} ·{' '}
            {usage?.files ?? files.length} file
          </p>
        </div>

        <div
          className={`storage-drop${dragging ? ' storage-drop--active' : ''}`}
          role="button"
          tabIndex={0}
          aria-label="Unggah file"
          onClick={openPicker}
          onKeyDown={event => {
            if (event.key === 'Enter' || event.key === ' ') {
              event.preventDefault()
              openPicker()
            }
          }}
          onDragEnter={handleDragEnter}
          onDragOver={event => event.preventDefault()}
          onDragLeave={handleDragLeave}
          onDrop={handleDrop}
        >
          <UploadCloud size={30} strokeWidth={1.5} aria-hidden="true" />
          <strong>
            {dragging ? 'Lepaskan file di sini' : 'Seret file ke sini'}
          </strong>
          <span>atau klik untuk memilih · maks 20 MB per file</span>
        </div>

        <input
          ref={inputRef}
          type="file"
          multiple
          hidden
          onChange={event => {
            uploadFiles(event.target.files)
            event.target.value = ''
          }}
        />
      </section>

      <section className="encrypted-card">
        <div className="storage-toolbar">
          <h2>Daftar File</h2>

          <div className="storage-tools">
            <label className="storage-search">
              <Search size={16} strokeWidth={1.8} aria-hidden="true" />
              <input
                type="search"
                value={query}
                onChange={event => setQuery(event.target.value)}
                placeholder="Cari file…"
                aria-label="Cari file"
              />
            </label>

            <button
              type="button"
              className="storage-icon-btn"
              onClick={loadFiles}
              disabled={loading}
              aria-label="Muat ulang daftar file"
              title="Muat ulang"
            >
              <RefreshCw
                size={16}
                strokeWidth={1.8}
                className={loading ? 'storage-spin' : ''}
                aria-hidden="true"
              />
            </button>
          </div>
        </div>

        {loading ? (
          <p className="storage-empty">Memuat daftar file…</p>
        ) : filtered.length === 0 ? (
          <p className="storage-empty">
            {query
              ? 'Tidak ada file yang cocok dengan pencarian.'
              : 'Belum ada file. Seret file ke area di atas untuk mulai.'}
          </p>
        ) : (
          <ul className="storage-list">
            {filtered.map(file => {
              const Icon = fileIcon(file.mime_type)

              return (
                <li className="storage-item" key={file.id}>
                  <span className="storage-item-icon" aria-hidden="true">
                    <Icon size={18} strokeWidth={1.6} />
                  </span>

                  <div className="storage-item-main">
                    <p className="storage-item-name" title={file.original_name}>
                      {file.original_name}
                    </p>
                    <p className="storage-item-meta">
                      {formatBytes(file.file_size)} · {typeLabel(file.mime_type)} ·{' '}
                      {formatDate(file.uploaded_at)}
                    </p>
                  </div>

                  <div className="storage-item-actions">
                    <button
                      type="button"
                      className="storage-icon-btn"
                      onClick={() => handleDownload(file)}
                      disabled={busyId === file.id}
                      aria-label={`Unduh ${file.original_name}`}
                      title={busyId === file.id ? 'Mengunduh…' : 'Unduh'}
                    >
                      {busyId === file.id ? (
                        <Loader2 size={16} strokeWidth={1.8} className="storage-spin" aria-hidden="true" />
                      ) : (
                        <Download size={16} strokeWidth={1.8} aria-hidden="true" />
                      )}
                    </button>

                    <button
                      type="button"
                      className="storage-icon-btn storage-icon-btn--danger"
                      onClick={() => handleDelete(file)}
                      disabled={busyId === file.id}
                      aria-label={`Hapus ${file.original_name}`}
                      title={busyId === file.id ? 'Menghapus…' : 'Hapus'}
                    >
                      {busyId === file.id ? (
                        <Loader2 size={16} strokeWidth={1.8} className="storage-spin" aria-hidden="true" />
                      ) : (
                        <Trash2 size={16} strokeWidth={1.8} aria-hidden="true" />
                      )}
                    </button>
                  </div>
                </li>
              )
            })}
          </ul>
        )}

        {filtered.length > 0 && filtered.length !== files.length && (
          <p className="storage-note">
            Menampilkan {filtered.length} dari {files.length} file.
          </p>
        )}
      </section>

      <p className="encrypted-note">
        Semua file disimpan terenkripsi (ChaCha20-Poly1305 / obfuscasi audio)
        di folder pribadi admin. Kuota 50 MB per akun.
      </p>

      {/* Notifikasi mengambang: progress upload (stiky) + hasil aksi */}
      <div className="storage-toasts" aria-live="polite">
        {uploadProgress && (
          <div className="storage-toast storage-toast--info">
            <Loader2
              size={15}
              strokeWidth={2}
              className="storage-toast-spin"
              aria-hidden="true"
            />
            <span>
              Mengunggah {uploadProgress.index}/{uploadProgress.total} ·{' '}
              {uploadProgress.name}
            </span>
          </div>
        )}

        {toasts.map(toast => {
          const Icon = TOAST_ICON[toast.type] ?? Info

          return (
            <div
              key={toast.id}
              className={`storage-toast storage-toast--${toast.type}`}
              role={toast.type === 'error' ? 'alert' : 'status'}
            >
              <Icon size={15} strokeWidth={2} aria-hidden="true" />
              <span>{toast.message}</span>
            </div>
          )
        })}
      </div>
    </div>
  )
}
