import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router-dom'
import { SkeletonRow } from '../components/ui/Skeleton'
import { CandidatesModal, VotersModal, CandidatePhoto } from '../components/ElectionModals'
import Icon from '../components/Icon'
import { apiUrl } from '../lib/appConfig'
import { useAuth } from '../hooks/useAuthSession'
import './DashboardPage.css'

/* ── Icon components ─────────────────────────────────────── */
import { BarChart3, Send, Shield, Lock } from 'lucide-react'

const TAB_ICONS = {
  pemilihan: BarChart3,
  undangan: Send,
  audit: Shield,
  keamanan: Lock,
}

function BallotIcon() {
  return (
    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.2" strokeLinecap="round" strokeLinejoin="round">
      <rect x="4" y="3" width="16" height="18" rx="2"/>
      <line x1="8" y1="9"  x2="16" y2="9"/>
      <line x1="8" y1="13" x2="16" y2="13"/>
      <line x1="8" y1="17" x2="12" y2="17"/>
    </svg>
  )
}

function PlusIcon() {
  return (
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
      <line x1="12" y1="5" x2="12" y2="19"/>
      <line x1="5" y1="12" x2="19" y2="12"/>
    </svg>
  )
}

function CopyIcon() {
  return (
    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <rect x="9" y="9" width="13" height="13" rx="2"/>
      <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
    </svg>
  )
}

function CheckIcon() {
  return (
    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <polyline points="20 6 9 17 4 12"/>
    </svg>
  )
}

function RevokeIcon() {
  return (
    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <circle cx="12" cy="12" r="10"/>
      <line x1="15" y1="9" x2="9" y2="15"/>
      <line x1="9" y1="9" x2="15" y2="15"/>
    </svg>
  )
}

/* Nav icons */
/* ── Web Audio beep ──────────────────────────────────────── */
function playBeep() {
  try {
    const ctx  = new (window.AudioContext || window.webkitAudioContext)()
    const osc  = ctx.createOscillator()
    const gain = ctx.createGain()
    osc.connect(gain)
    gain.connect(ctx.destination)
    osc.type      = 'sine'
    osc.frequency.setValueAtTime(880, ctx.currentTime)
    osc.frequency.exponentialRampToValueAtTime(440, ctx.currentTime + 0.3)
    gain.gain.setValueAtTime(0.35, ctx.currentTime)
    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.55)
    osc.start(ctx.currentTime)
    osc.stop(ctx.currentTime + 0.6)
    osc.onended = () => ctx.close()
  } catch {
    // AudioContext tidak tersedia - skip
  }
}

/* ── Easter Egg Overlay ──────────────────────────────────── */
function EasterEgg({ username, onClose }) {
  return (
    <div
      className="egg-overlay"
      onClick={onClose}
      role="dialog"
      aria-modal="true"
      aria-label="Easter egg - tutup dengan klik di mana saja"
    >
      {/* ripple circles */}
      <span className="egg-ripple egg-ripple--1" aria-hidden="true" />
      <span className="egg-ripple egg-ripple--2" aria-hidden="true" />
      <span className="egg-ripple egg-ripple--3" aria-hidden="true" />

      {/* notification card */}
      <div className="egg-card" onClick={e => e.stopPropagation()}>
        <div className="egg-avatar" aria-hidden="true">
          {username?.charAt(0)?.toUpperCase() ?? '?'}
        </div>
        <p className="egg-greeting">Hei, <strong>{username ?? 'Pengguna'}</strong>!</p>
        <p className="egg-sub">Kamu sudah menemukan easter egg tersembunyi.</p>
        <button className="egg-close" onClick={onClose}>Tutup</button>
      </div>
    </div>
  )
}

/* ── Helpers ─────────────────────────────────────────────── */
async function readJson(res) {
  const text = await res.text()
  try {
    return JSON.parse(text)
  } catch {
    console.error('[TrueCount] Respons server bukan JSON:', text.slice(0, 400))
    throw new Error('Server sedang mengalami gangguan. Silakan coba lagi sebentar.')
  }
}

function formatDate(iso) {
  if (!iso) return '-'
  const d = new Date(String(iso).replace(' ', 'T'))
  if (Number.isNaN(d.getTime())) return '-'
  return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
}

const ROLE_LABEL  = { voter: 'Pemilih', admin: 'Admin' }
const STATUS_META = {
  menunggu:    { label: 'Menunggu' },
  diterima:    { label: 'Diterima' },
  kedaluwarsa: { label: 'Kedaluwarsa' },
  dibatalkan:  { label: 'Dibatalkan' },
}

async function copyText(text) {
  try {
    await navigator.clipboard.writeText(text)
    return true
  } catch {
    const ta = document.createElement('textarea')
    ta.value = text
    ta.style.position = 'fixed'
    ta.style.opacity = '0'
    document.body.appendChild(ta)
    ta.select()
    let ok = false
    try { ok = document.execCommand('copy') } catch { ok = false }
    document.body.removeChild(ta)
    return ok
  }
}

/* ── Panel Undangan (admin) ──────────────────────────────── */
function InvitesPanel() {
  const [invites, setInvites] = useState([])
  const [stats, setStats]     = useState(null)
  const [loading, setLoading] = useState(true)
  const [listError, setListError] = useState('')

  const [showForm, setShowForm]     = useState(false)
  const [inviteMode, setInviteMode] = useState('single') // 'single' | 'bulk_emails' | 'bulk_count'
  const [createForm, setCreateForm] = useState({ email: '', emailsText: '', count: 5, role: 'voter' })
  const [creating, setCreating]     = useState(false)
  const [createError, setCreateError] = useState('')

  const [freshLinks, setFreshLinks] = useState([]) // array string link
  const [copiedId, setCopiedId]     = useState(null)
  const [revokingId, setRevokingId] = useState(null)

  // Search & Filter state
  const [searchQuery, setSearchQuery]   = useState('')
  const [statusFilter, setStatusFilter] = useState('semua')
  const [currentPage, setCurrentPage]   = useState(1)
  const [jumpInput, setJumpInput]       = useState('')
  const [activeJump, setActiveJump]     = useState(null) // 'left' | 'right' | null
  const pageSize = 5

  const loadInvites = useCallback(async () => {
    setLoading(true)
    setListError('')
    try {
      const token = localStorage.getItem('tc_token')
      const res = await fetch(apiUrl('/invites'), {
        headers: { Authorization: `Bearer ${token}` },
      })
      const data = await readJson(res)
      if (!res.ok) { setListError(data.error || 'Gagal memuat undangan.'); return }
      setInvites(data.invites ?? [])
      setStats(data.stats ?? null)
    } catch (err) {
      setListError(
        err?.message === 'Failed to fetch'
          ? 'Tidak dapat terhubung ke server.'
          : (err?.message || 'Gagal memuat undangan.')
      )
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { loadInvites() }, [loadInvites])

  // Filter invites based on search & status
  const filteredInvites = useMemo(() => {
    return invites.filter(inv => {
      const matchesSearch = searchQuery === '' ||
        (inv.email && inv.email.toLowerCase().includes(searchQuery.toLowerCase())) ||
        (inv.used_by_username && inv.used_by_username.toLowerCase().includes(searchQuery.toLowerCase())) ||
        inv.token.toLowerCase().includes(searchQuery.toLowerCase()) ||
        (inv.created_by_username && inv.created_by_username.toLowerCase().includes(searchQuery.toLowerCase()))

      const matchesStatus = statusFilter === 'semua' || inv.status === statusFilter

      return matchesSearch && matchesStatus
    })
  }, [invites, searchQuery, statusFilter])

  // Reset page saat filter/search berubah
  useEffect(() => {
    setCurrentPage(1)
  }, [searchQuery, statusFilter])

  const totalPages = Math.ceil(filteredInvites.length / pageSize) || 1
  const paginatedInvites = useMemo(() => {
    const start = (currentPage - 1) * pageSize
    return filteredInvites.slice(start, start + pageSize)
  }, [filteredInvites, currentPage, pageSize])

  function handlePromptJump(defaultPage) {
    const res = window.prompt(`Loncat ke halaman (1 - ${totalPages}):`, String(defaultPage || ''))
    if (res !== null) {
      const p = parseInt(res, 10)
      if (!isNaN(p) && p >= 1 && p <= totalPages) {
        setCurrentPage(p)
      } else {
        alert(`Harap masukkan halaman valid antara 1 dan ${totalPages}.`)
      }
    }
  }

  async function handleCreate(e) {
    e.preventDefault()
    setCreating(true)
    setCreateError('')
    setFreshLinks([])

    let payload = { role: createForm.role }

    if (inviteMode === 'bulk_emails') {
      const parsedEmails = createForm.emailsText
        .split(/[\n,;]+/)
        .map(em => em.trim())
        .filter(Boolean)

      if (parsedEmails.length === 0) {
        setCreateError('Masukkan setidaknya satu alamat email.')
        setCreating(false)
        return
      }
      payload.emails = parsedEmails
    } else if (inviteMode === 'bulk_count') {
      const num = parseInt(createForm.count, 10)
      if (isNaN(num) || num < 1 || num > 100) {
        setCreateError('Jumlah undangan harus antara 1 dan 100.')
        setCreating(false)
        return
      }
      payload.count = num
    } else {
      payload.email = createForm.email.trim()
    }

    try {
      const token = localStorage.getItem('tc_token')
      const res = await fetch(apiUrl('/invites'), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Authorization: `Bearer ${token}`,
        },
        body: JSON.stringify(payload),
      })
      const data = await readJson(res)
      if (!res.ok) { setCreateError(data.error || 'Gagal membuat undangan.'); return }

      if (data.invites && Array.isArray(data.invites)) {
        setFreshLinks(data.invites.map(inv => `${window.location.origin}${inv.link}`))
      } else if (data.invite) {
        setFreshLinks([`${window.location.origin}${data.invite.link}`])
      }

      setShowForm(false)
      setCreateForm({ email: '', emailsText: '', count: 5, role: 'voter' })
      loadInvites()
    } catch (err) {
      setCreateError(
        err?.message === 'Failed to fetch'
          ? 'Tidak dapat terhubung ke server.'
          : (err?.message || 'Gagal membuat undangan.')
      )
    } finally {
      setCreating(false)
    }
  }

  async function handleCopy(invite, id) {
    const ok = await copyText(`${window.location.origin}${invite.link}`)
    if (ok) {
      setCopiedId(id)
      window.setTimeout(() => setCopiedId(null), 1800)
    }
  }

  async function handleCopyAllFresh() {
    const text = freshLinks.join('\n')
    const ok = await copyText(text)
    if (ok) {
      setCopiedId('all_fresh')
      window.setTimeout(() => setCopiedId(null), 1800)
    }
  }

  async function handleRevoke(invite) {
    if (!window.confirm(`Batalkan undangan untuk ${invite.email ?? '(siapapun)'}?\nTautan undangan akan tidak bisa dipakai lagi.`)) {
      return
    }
    setRevokingId(invite.id)
    try {
      const token = localStorage.getItem('tc_token')
      const res = await fetch(apiUrl(`/invites/${invite.id}/revoke`), {
        method: 'POST',
        headers: { Authorization: `Bearer ${token}` },
      })
      const data = await readJson(res)
      if (!res.ok) {
        alert(data.error || 'Gagal membatalkan undangan.')
        return
      }
      loadInvites()
    } catch (err) {
      alert(err?.message === 'Failed to fetch'
        ? 'Tidak dapat terhubung ke server.'
        : (err?.message || 'Gagal membatalkan undangan.'))
    } finally {
      setRevokingId(null)
    }
  }

  const statCards = [
    { key: 'total',       label: 'Total undangan', icon: 'clipboard' },
    { key: 'menunggu',    label: 'Menunggu',       icon: 'clock' },
    { key: 'diterima',    label: 'Diterima',       icon: 'circle-check' },
    { key: 'kedaluwarsa', label: 'Kedaluwarsa',    icon: 'alert' },
    { key: 'dibatalkan',  label: 'Dibatalkan',     icon: 'circle-slash' },
  ]

  const statusOptions = [
    { value: 'semua',      label: 'Semua status' },
    { value: 'menunggu',   label: 'Menunggu' },
    { value: 'diterima',   label: 'Diterima' },
    { value: 'kedaluwarsa', label: 'Kedaluwarsa' },
    { value: 'dibatalkan', label: 'Dibatalkan' },
  ]

  return (
    <section className="admin-panel" aria-label="Undangan pendaftaran">
      <div className="admin-head">
        <div className="admin-title admin-title--icon">
          <span className="admin-title-icon" aria-hidden="true"><Send size={22} strokeWidth={1.75} /></span>
          <div>
            <h1>Undangan</h1>
            <p>Pendaftaran ditutup untuk publik - buat undangan untuk calon pengguna.</p>
          </div>
        </div>
        <button
          className="admin-create-btn"
          onClick={() => { setShowForm(v => !v); setCreateError(''); setFreshLinks([]) }}
          aria-expanded={showForm}
        >
          <PlusIcon />
          Buat undangan
        </button>
      </div>

      {/* ── Form buat undangan (Mendukung Satuan, Banyak Email, & Batch Kuota) ── */}
      {showForm && (
        <form className="create-panel" onSubmit={handleCreate}>
          {/* Pilihan mode undangan */}
          <div style={{ display: 'flex', gap: '0.5rem', marginBottom: '1rem', borderBottom: '1px solid var(--border)', paddingBottom: '0.6rem' }}>
            <button
              type="button"
              className={inviteMode === 'single' ? 'create-submit' : 'copy-btn'}
              onClick={() => { setInviteMode('single'); setCreateError('') }}
              style={{ fontSize: '0.8rem', padding: '0.35rem 0.8rem' }}
            >
              Satu Undangan
            </button>
            <button
              type="button"
              className={inviteMode === 'bulk_emails' ? 'create-submit' : 'copy-btn'}
              onClick={() => { setInviteMode('bulk_emails'); setCreateError('') }}
              style={{ fontSize: '0.8rem', padding: '0.35rem 0.8rem' }}
            >
              Banyak Email Sekaligus
            </button>
            <button
              type="button"
              className={inviteMode === 'bulk_count' ? 'create-submit' : 'copy-btn'}
              onClick={() => { setInviteMode('bulk_count'); setCreateError('') }}
              style={{ fontSize: '0.8rem', padding: '0.35rem 0.8rem' }}
            >
              Banyak Undangan Terbuka
            </button>
          </div>

          <div className="create-fields">
            {inviteMode === 'single' && (
              <div className="create-field">
                <label htmlFor="invite-email">Email calon (opsional)</label>
                <input
                  id="invite-email"
                  type="email"
                  placeholder="anda@contoh.com"
                  value={createForm.email}
                  onChange={e => { setCreateForm(p => ({ ...p, email: e.target.value })); setCreateError('') }}
                />
                <span className="create-hint">Kosongkan agar undangan bisa diklaim oleh siapa pun.</span>
              </div>
            )}

            {inviteMode === 'bulk_emails' && (
              <div className="create-field" style={{ gridColumn: '1 / -1' }}>
                <label htmlFor="invite-bulk-emails">Daftar Email (pisahkan dengan koma atau baris baru) *</label>
                <textarea
                  id="invite-bulk-emails"
                  rows={4}
                  placeholder={"budi@kampus.ac.id\nsiti@kampus.ac.id, andi@kampus.ac.id"}
                  value={createForm.emailsText}
                  onChange={e => { setCreateForm(p => ({ ...p, emailsText: e.target.value })); setCreateError('') }}
                  style={{ width: '100%', padding: '0.5rem', borderRadius: '6px', border: '1px solid var(--border)', fontSize: '0.85rem', fontFamily: 'inherit' }}
                />
                <span className="create-hint">Sistem akan otomatis membangkitkan link undangan terpisah untuk setiap email (maks 100).</span>
              </div>
            )}

            {inviteMode === 'bulk_count' && (
              <div className="create-field">
                <label htmlFor="invite-count">Jumlah Link Undangan Dibuat *</label>
                <input
                  id="invite-count"
                  type="number"
                  min="2"
                  max="100"
                  value={createForm.count}
                  onChange={e => { setCreateForm(p => ({ ...p, count: e.target.value })); setCreateError('') }}
                />
                <span className="create-hint">Buat 2 hingga 100 token undangan anonim sekaligus untuk dibagikan secara bebas.</span>
              </div>
            )}

            <div className="create-field">
              <label htmlFor="invite-role">Peran akun</label>
              <select
                id="invite-role"
                value={createForm.role}
                onChange={e => setCreateForm(p => ({ ...p, role: e.target.value }))}
              >
                <option value="voter">Pemilih</option>
                <option value="admin">Admin</option>
              </select>
            </div>
          </div>

          {createError && <p className="invite-error" role="alert">{createError}</p>}

          <div className="create-actions">
            <button type="submit" className="create-submit" disabled={creating}>
              {creating ? 'Membuat…' : inviteMode === 'single' ? 'Buat undangan' : 'Buat Undangan Massal'}
            </button>
            <button type="button" className="create-cancel" onClick={() => setShowForm(false)}>
              Batal
            </button>
          </div>
        </form>
      )}

      {/* ── Tautan undangan baru (Tunggal maupun Banyak) ── */}
      {freshLinks.length > 0 && (
        <div className="link-box" role="status" style={{ display: 'flex', flexDirection: 'column', gap: '0.6rem' }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
            <span className="link-box-label" style={{ fontWeight: 700 }}>
              {freshLinks.length} Undangan Berhasil Dibuat - Bagikan Tautan:
            </span>
            <button
              className="copy-btn"
              onClick={handleCopyAllFresh}
              title="Salin semua tautan sekaligus"
              style={{ fontSize: '0.78rem', padding: '0.3rem 0.7rem' }}
            >
              {copiedId === 'all_fresh' ? <CheckIcon /> : <CopyIcon />}
              {copiedId === 'all_fresh' ? 'Semua Tersalin' : 'Salin Semua Link'}
            </button>
          </div>

          <div style={{ maxHeight: '140px', overflowY: 'auto', display: 'flex', flexDirection: 'column', gap: '0.35rem', background: 'var(--white)', padding: '0.5rem', borderRadius: '6px', border: '1px solid var(--border)' }}>
            {freshLinks.map((link, idx) => (
              <div key={idx} style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: '0.5rem', fontSize: '0.78rem' }}>
                <code style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{link}</code>
                <button
                  type="button"
                  className="copy-btn"
                  onClick={() => { copyText(link); setCopiedId(`fresh_${idx}`); setTimeout(() => setCopiedId(null), 1500) }}
                  style={{ fontSize: '0.72rem', padding: '0.15rem 0.5rem' }}
                >
                  {copiedId === `fresh_${idx}` ? 'Tersalin' : 'Salin'}
                </button>
              </div>
            ))}
          </div>
        </div>
      )}

      {listError && <p className="invite-error" role="alert">{listError}</p>}

      {/* ── Statistik ── */}
      {stats && (
        <div className="stat-grid">
          {statCards.map(s => (
            <div className={`stat-card stat-card--${s.key}`} key={s.key}>
              <div className="stat-head">
                <span className="stat-icon">
                  <Icon name={s.icon} size={16} strokeWidth={1.8} />
                </span>
              </div>
              <span className="stat-num">{stats[s.key] ?? 0}</span>
              <span className="stat-label">{s.label}</span>
            </div>
          ))}
        </div>
      )}

      {/* ── Search & Filter ── */}
      <div className="invite-toolbar">
        <div className="toolbar-search">
          <label htmlFor="invite-search" className="visually-hidden">Cari undangan</label>
          <input
            id="invite-search"
            type="search"
            placeholder="Cari email, token, atau pembuat…"
            value={searchQuery}
            onChange={e => setSearchQuery(e.target.value)}
            className="search-input"
          />
        </div>
        <div className="toolbar-filter">
          <label htmlFor="invite-filter" className="visually-hidden">Filter status</label>
          <select
            id="invite-filter"
            value={statusFilter}
            onChange={e => setStatusFilter(e.target.value)}
            className="filter-select"
          >
            {statusOptions.map(opt => (
              <option key={opt.value} value={opt.value}>{opt.label}</option>
            ))}
          </select>
        </div>
        <span className="toolbar-count">
          {filteredInvites.length} dari {invites.length} undangan
        </span>
      </div>

      {/* ── Daftar undangan ── */}
      <div className="invite-card">
        <div className="invite-list-head" aria-hidden="true">
          <span>Email</span>
          <span>Peran</span>
          <span>Status</span>
          <span>Pembuat</span>
          <span>Dibuat</span>
          <span>Kedaluwarsa</span>
          <span>Aksi</span>
        </div>

        {loading && (
          <div className="skeleton-pane">
            <div className="skeleton skeleton-text--title" />
            <SkeletonRow />
            <SkeletonRow />
            <SkeletonRow />
          </div>
        )}

        {!loading && !listError && filteredInvites.length === 0 && (
          <p className="invite-list-note">
            {invites.length === 0
              ? 'Belum ada undangan. Buat yang pertama untuk mengundang pengguna.'
              : 'Tidak ada undangan yang cocok dengan pencarian/filter.'}
          </p>
        )}

        {/* ── Daftar baris undangan (Paginasi) ── */}
        <div>
          {!loading && paginatedInvites.map(inv => (
            <div className="invite-row" key={inv.id}>
              <div className="invite-cell invite-cell--email">
                <span className="invite-cell-label">Email</span>
                <span className="invite-email" title={inv.used_by_username ? `Diklaim oleh: ${inv.used_by_username}` : undefined}>
                  {inv.email ?? '-'}
                </span>
              </div>
              <div className="invite-cell">
                <span className="invite-cell-label">Peran</span>
                <span className="invite-role">{ROLE_LABEL[inv.role] ?? inv.role}</span>
              </div>
              <div className="invite-cell">
                <span className="invite-cell-label">Status</span>
                <span className={`badge badge--${inv.status}`}>
                  {STATUS_META[inv.status]?.label ?? inv.status}
                </span>
              </div>
              <div className="invite-cell">
                <span className="invite-cell-label">Pembuat</span>
                <span className="invite-creator">{inv.created_by_username ?? '-'}</span>
              </div>
              <div className="invite-cell">
                <span className="invite-cell-label">Dibuat</span>
                <span className="invite-date">{formatDate(inv.created_at)}</span>
              </div>
              <div className="invite-cell">
                <span className="invite-cell-label">Kedaluwarsa</span>
                <span className="invite-date">{formatDate(inv.expires_at)}</span>
              </div>
              <div className="invite-cell invite-cell--action">
                <span className="invite-cell-label">Aksi</span>
                <div className="invite-actions">
                  <button
                    className="copy-btn"
                    onClick={() => handleCopy(inv, inv.id)}
                    title="Salin tautan undangan"
                    disabled={inv.status === 'diterima' || inv.status === 'kedaluwarsa' || inv.status === 'dibatalkan'}
                  >
                    {copiedId === inv.id ? <CheckIcon /> : <CopyIcon />}
                    {copiedId === inv.id ? 'Tersalin' : 'Salin'}
                  </button>
                  {inv.status === 'menunggu' && (
                    <button
                      className="revoke-btn"
                      onClick={() => handleRevoke(inv)}
                      title="Batalkan undangan"
                      disabled={revokingId === inv.id}
                    >
                      {revokingId === inv.id ? 'Membatalkan…' : <RevokeIcon />}
                    </button>
                  )}
                </div>
              </div>
            </div>
          ))}
        </div>

        {/* ── Kontrol Paginasi ── */}
        {!loading && filteredInvites.length > pageSize && (
          <div className="table-pagination">
            <span className="pagination-info">
              Halaman <strong>{currentPage}</strong> dari <strong>{totalPages}</strong> ({filteredInvites.length} data)
            </span>
            <div className="pagination-nav">
              <button
                type="button"
                className="copy-btn"
                style={{ fontSize: '0.78rem', padding: '0.35rem 0.75rem' }}
                disabled={currentPage === 1}
                onClick={() => setCurrentPage(p => Math.max(1, p - 1))}
              >
                ← Sebelumnya
              </button>
              <div className="pagination-pages">
                {/* Halaman Pertama (1) */}
                <button
                  type="button"
                  className={`pagination-num ${currentPage === 1 ? 'pagination-num--active' : ''}`}
                  onClick={() => setCurrentPage(1)}
                >
                  1
                </button>

                {/* Ellipsis / Shortcut Loncat Kiri (jika currentPage > 2) */}
                {currentPage > 2 && (
                  <button
                    type="button"
                    className="pagination-ellipsis-btn"
                    onClick={() => handlePromptJump(Math.floor((1 + currentPage) / 2))}
                    title="Klik untuk loncat halaman"
                  >
                    …
                  </button>
                )}

                {/* Halaman Saat Ini (jika bukan halaman pertama dan bukan halaman terakhir) */}
                {currentPage !== 1 && currentPage !== totalPages && (
                  <button
                    type="button"
                    className="pagination-num pagination-num--active"
                  >
                    {currentPage}
                  </button>
                )}

                {/* Ellipsis / Shortcut Loncat Kanan (jika currentPage < totalPages - 1) */}
                {currentPage < totalPages - 1 && (
                  <button
                    type="button"
                    className="pagination-ellipsis-btn"
                    onClick={() => handlePromptJump(Math.floor((currentPage + totalPages) / 2))}
                    title="Klik untuk loncat halaman"
                  >
                    …
                  </button>
                )}

                {/* Halaman Terakhir */}
                {totalPages > 1 && (
                  <button
                    type="button"
                    className={`pagination-num ${currentPage === totalPages ? 'pagination-num--active' : ''}`}
                    onClick={() => setCurrentPage(totalPages)}
                  >
                    {totalPages}
                  </button>
                )}
              </div>
              <button
                type="button"
                className="copy-btn"
                style={{ fontSize: '0.78rem', padding: '0.35rem 0.75rem' }}
                disabled={currentPage === totalPages}
                onClick={() => setCurrentPage(p => Math.min(totalPages, p + 1))}
              >
                Selanjutnya →
              </button>
            </div>
          </div>
        )}
      </div>

      <p className="admin-footnote">
        Undangan yang belum diklaim otomatis kedaluwarsa setelah 7 hari.
      </p>
    </section>
  )
}

/* ── Panel Pencarian User (admin) ──────────────────────────── */
/* Klik user → navigasi ke halaman Log Keamanan User (/log-keamanan/:id) */
function UserSecuritySearchPanel() {
  const navigate = useNavigate()
  const [users, setUsers] = useState([])
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [query, setQuery] = useState('')
  const [searched, setSearched] = useState(false)

  const token = localStorage.getItem('tc_token')

  const loadUsers = useCallback(async (q) => {
    setLoading(true)
    setError('')
    try {
      const res = await fetch(apiUrl(`/users/search?q=${encodeURIComponent(q)}`), {
        headers: { Authorization: `Bearer ${token}` },
      })
      const data = await readJson(res)
      if (!res.ok) { setError(data.error || 'Gagal mencari pengguna.'); return }
      setUsers(data.users ?? [])
      setSearched(true)
    } catch (err) {
      setError(err?.message === 'Failed to fetch'
        ? 'Tidak dapat terhubung ke server.'
        : (err?.message || 'Gagal mencari pengguna.'))
    } finally {
      setLoading(false)
    }
  }, [token])

  // Cari otomatis (debounce 400ms) saat query berubah
  useEffect(() => {
    const q = query.trim()
    if (q === '') {
      setUsers([])
      setSearched(false)
      setError('')
      return
    }
    const timer = setTimeout(() => loadUsers(q), 400)
    return () => clearTimeout(timer)
  }, [query, loadUsers])

  return (
    <section className="admin-panel" aria-label="Pencarian pengguna">
      <div className="admin-head">
        <div className="admin-title admin-title--icon">
          <span className="admin-title-icon" aria-hidden="true"><Lock size={22} strokeWidth={1.75} /></span>
          <div>
            <h1>Log Keamanan Pengguna</h1>
            <p>Cari pengguna untuk melihat riwayat percobaan login beserta foto kamera pada setiap percobaan.</p>
          </div>
        </div>
      </div>

      {/* ── Search Bar ── */}
      <div className="invite-toolbar">
        <div className="toolbar-search" style={{ flex: '1 1 300px' }}>
          <label htmlFor="user-search" className="visually-hidden">Cari pengguna</label>
          <input
            id="user-search"
            type="search"
            placeholder="Cari username atau email…"
            value={query}
            onChange={e => setQuery(e.target.value)}
            className="search-input"
          />
        </div>
        {searched && !loading && (
          <span className="toolbar-count">
            {users.length} pengguna ditemukan
          </span>
        )}
      </div>

      {error && <p className="invite-error" role="alert">{error}</p>}

      {/* ── Daftar hasil pencarian ── */}
      <div className="invite-card">
        {loading && (
          <div className="skeleton-pane">
            <div className="skeleton skeleton-text--title" />
            <SkeletonRow />
            <SkeletonRow />
          </div>
        )}

        {!loading && searched && users.length === 0 && (
          <p className="invite-list-note">Tidak ada pengguna yang cocok dengan pencarian.</p>
        )}

        {!loading && !searched && (
          <p className="invite-list-note">Ketik username atau email untuk mulai mencari.</p>
        )}

        {!loading && users.map(u => (
          <button
            type="button"
            className="invite-row user-search-row"
            key={u.id}
            onClick={() => navigate(`/log-keamanan/${u.id}`)}
            style={{ width: '100%', textAlign: 'left', background: 'none', border: 'none', cursor: 'pointer' }}
          >
            <div className="invite-cell invite-cell--email">
              <span className="invite-cell-label">Pengguna</span>
              <span className="invite-email">{u.username}</span>
            </div>
            <div className="invite-cell">
              <span className="invite-cell-label">Email</span>
              <span className="invite-date">{u.email ?? '-'}</span>
            </div>
            <div className="invite-cell">
              <span className="invite-cell-label">Peran</span>
              <span className={`badge ${u.role === 'admin' ? 'badge--active' : 'badge--draft'}`}>
                {u.role === 'admin' ? 'Admin' : 'Pemilih'}
              </span>
            </div>
            <div className="invite-cell invite-cell--action">
              <span className="invite-cell-label">Aksi</span>
              <span className="copy-btn" aria-hidden="true">Lihat Log →</span>
            </div>
          </button>
        ))}
      </div>
    </section>
  )
}

/* ── Main ────────────────────────────────────────────────── */
/* ══════════════════════════════════════════════════════════
   ELECTIONS PANEL - manajemen pemilihan untuk admin
   ══════════════════════════════════════════════════════════ */


/* ── Anchor on-chain helpers (Issue #79) ─────────────────── */

function explorerUrl(txHash, network) {
  const host =
    network === 'mainnet' ? 'nearblocks.io' : 'testnet.nearblocks.io'
  return `https://${host}/txns/${txHash}`
}

const ANCHOR_LABELS = {
  none: 'Belum di-anchor',
  pending: 'Pending (belum terkirim)',
  anchored: 'Anchored ✓',
  failed: 'Gagal',
}

function AnchorBadge({ status }) {
  const color =
    status === 'anchored' ? '#15803d'
    : status === 'pending' ? '#b45309'
    : status === 'failed' ? '#b91c1c'
    : '#64748b'
  return (
    <span
      style={{
        color,
        fontWeight: 600,
        background: status === 'anchored' ? '#dcfce7' : '#fee2e2',
        padding: '0.1rem 0.5rem',
        borderRadius: '999px',
        fontSize: '0.8rem',
      }}
    >
      {ANCHOR_LABELS[status] || status}
    </span>
  )
}

const ONCHAIN_LABELS = {
  match: 'Cocok ✓',
  mismatch: 'TIDAK cocok ✗',
  not_anchored: 'Belum di-anchor',
  unreachable: 'Sidecar tidak terjangkau',
  read_failed: 'Gagal membaca RPC',
  disabled: 'Anchor dinonaktifkan',
  not_sealed: 'Belum di-seal',
}

function OnChainBadge({ status, valid }) {
  const color =
    valid === true ? '#15803d'
    : valid === false && status === 'mismatch' ? '#b91c1c'
    : '#b45309'
  return (
    <span
      style={{
        color,
        fontWeight: 600,
        background: valid === true ? '#dcfce7' : '#fef3c7',
        padding: '0.1rem 0.5rem',
        borderRadius: '999px',
        fontSize: '0.8rem',
      }}
    >
      {ONCHAIN_LABELS[status] || status}
    </span>
  )
}

function BlockchainAuditPanel() {
  const [elections, setElections] = useState([])
  const [selectedId, setSelectedId] = useState('')
  const [loading, setLoading] = useState(true)
  const [processing, setProcessing] = useState(false)
  const [error, setError] = useState('')
  const [result, setResult] = useState(null)
  const [action, setAction] = useState('')
  const [notSealed, setNotSealed] = useState(false)

  const token = localStorage.getItem('tc_token')

  useEffect(() => {
    async function loadElections() {
      try {
        const res = await fetch(apiUrl('/elections'), {
          headers: { Authorization: `Bearer ${token}` },
        })

        const data = await readJson(res)

        if (!res.ok) {
          throw new Error(data.error || 'Gagal memuat election.')
        }

        setElections(data.elections ?? [])
      } catch (err) {
        setError(err.message || 'Gagal memuat election.')
      } finally {
        setLoading(false)
      }
    }

    loadElections()
  }, [token])

  const selectedElection = elections.find(
    el => String(el.id) === String(selectedId)
  )

  async function handleBlockchainAction(type) {
    if (!selectedElection) return

    if (
      type === 'seal' &&
      selectedElection.status !== 'closed'
    ) {
      setError('Election harus berstatus closed sebelum sealing.')
      return
    }

    if (
      type === 'seal' &&
      !window.confirm(
        `Seal election "${selectedElection.title}" ke blockchain? Tindakan ini tidak dapat diulang.`
      )
    ) {
      return
    }

    if (
      type === 'anchor' &&
      !window.confirm(
        `Terbitkan / ulangi anchor on-chain untuk election "${selectedElection.title}"?`
      )
    ) {
      return
    }

    setProcessing(true)
    setError('')
    setResult(null)
    setAction(type)

    try {
      const endpoint =
        type === 'seal' ? '/elections/blockchain/seal'
        : type === 'anchor' ? '/elections/blockchain/anchor'
        : '/elections/blockchain/verify'

      const url =
        apiUrl(endpoint) + `?id=${encodeURIComponent(selectedElection.id)}`

      const res = await fetch(url, {
        method: type === 'verify' ? 'GET' : 'POST',
        headers: {
          Authorization: `Bearer ${token}`,
        },
      })

      const data = await readJson(res)

      // HTTP 409 pada verify berarti chain tidak valid.
      // HTTP 409 pada seal/anchor berarti gerbang integritas menolak
      // anchoring (data lokal korup) — error, sidecar tidak dipanggil.
      // HTTP 502 pada anchor berarti transaksi NEAR gagal.
      // HTTP 422 pada anchor berarti state belum memungkinkan (mis. belum
      // di-seal) — kondisi wajar, bukan kegagalan sistem.
      if (
        !res.ok &&
        res.status !== 409 &&
        res.status !== 502 &&
        res.status !== 422
      ) {
        throw new Error(
          data.error || data.message || 'Operasi blockchain gagal.'
        )
      }

      // Sinyal "belum di-seal" dari response terstruktur — dipakai untuk
      // menonaktifkan tombol anchor (retry percuma sebelum seal).
      if (data.data?.onchain_status === 'not_sealed' || res.status === 422) {
        setNotSealed(true)
      } else if (res.ok) {
        setNotSealed(false)
      }

      setResult({
        ...data,
        message: data.message || data.error,
        notice:
          res.status === 422 || data.data?.onchain_status === 'not_sealed',
        action: type,
      })
    } catch (err) {
      setError(err.message || 'Terjadi kesalahan.')
    } finally {
      setProcessing(false)
    }
  }

  const isInvalid = Boolean(result) && !result.success && !result.notice
  const statusColor = result?.success
    ? '#15803d'
    : isInvalid
    ? '#b91c1c'
    : '#b45309'

  return (
    <section
      className="admin-panel"
      aria-label="Blockchain audit"
    >
      <div className="admin-head">
        <div className="admin-title admin-title--icon">
          <span className="admin-title-icon" aria-hidden="true"><Shield size={22} strokeWidth={1.75} /></span>
          <div>
            <h2>Blockchain Audit</h2>
            <p>Sealing dan verifikasi integritas blockchain election.</p>
          </div>
        </div>
      </div>

      <div style={{ padding: '1rem 0' }}>
        <label
          htmlFor="blockchain-election"
          style={{ display: 'block', marginBottom: '0.5rem' }}
        >
          Pilih Election
        </label>

        <select
          id="blockchain-election"
          value={selectedId}
          onChange={e => {
            setSelectedId(e.target.value)
            setResult(null)
            setError('')
            setNotSealed(false)
          }}
          disabled={loading || processing}
          style={{
            width: '100%',
            padding: '0.75rem',
            borderRadius: '8px',
            border: '1px solid #ccc',
          }}
        >
          <option value="">
            {loading ? 'Memuat election...' : 'Pilih election'}
          </option>

          {elections.map(el => (
            <option key={el.id} value={el.id}>
              {el.title} — {el.status}
            </option>
          ))}
        </select>

        {selectedElection && (
          <p style={{ marginTop: '0.75rem', fontSize: '0.85rem' }}>
            Status: <strong>{selectedElection.status}</strong>
          </p>
        )}

        {selectedElection && notSealed && (
          <p style={{ marginTop: '0.5rem', fontSize: '0.85rem', color: '#b45309' }}>
            Election ini belum di-seal — jalankan Seal Election lebih dulu
            sebelum meng-anchor ke NEAR.
          </p>
        )}

        <div
          style={{
            display: 'flex',
            gap: '0.75rem',
            flexWrap: 'wrap',
            marginTop: '1rem',
          }}
        >
          <button
            type="button"
            className="create-submit"
            disabled={
              processing ||
              !selectedElection ||
              selectedElection.status !== 'closed'
            }
            onClick={() => handleBlockchainAction('seal')}
          >
            {processing && action === 'seal'
              ? 'Sealing...'
              : 'Seal Election'}
          </button>

          <button
            type="button"
            className="create-submit"
            disabled={processing || !selectedElection}
            onClick={() => handleBlockchainAction('verify')}
            style={{
              background: '#3468b0',
              borderColor: '#3468b0',
            }}
          >
            {processing && action === 'verify'
              ? 'Memverifikasi...'
              : 'Verify Blockchain'}
          </button>

          <button
            type="button"
            className="create-submit"
            disabled={processing || !selectedElection || notSealed}
            onClick={() => handleBlockchainAction('anchor')}
            style={{
              background: '#7c3aed',
              borderColor: '#7c3aed',
            }}
            title={
              notSealed
                ? 'Election belum di-seal — belum ada Merkle root yang bisa di-anchor'
                : 'Terbitkan / ulangi anchor Merkle root ke NEAR testnet'
            }
          >
            {processing && action === 'anchor'
              ? 'Meng-anchor...'
              : 'Anchor on-chain'}
          </button>
        </div>

        {error && (
          <div
            role="alert"
            style={{
              marginTop: '1rem',
              padding: '0.75rem',
              background: '#fef2f2',
              color: '#b91c1c',
              borderRadius: '8px',
            }}
          >
            {error}
          </div>
        )}

        {result && (
          <div
            role={isInvalid ? 'alert' : 'status'}
            style={{
              marginTop: '1.25rem',
              padding: '1rem',
              border: isInvalid ? '1px solid #fca5a5' : '1px solid #ddd',
              borderRadius: '10px',
              background: isInvalid ? '#fef2f2' : undefined,
            }}
          >
            <h3 style={{ marginTop: 0, color: isInvalid ? '#b91c1c' : undefined }}>
              {result.action === 'seal'
                ? 'Hasil Sealing'
                : result.action === 'anchor'
                ? 'Hasil Anchor On-chain'
                : 'Hasil Verifikasi'}
            </h3>

            <p>
              <strong>Status: </strong>
              <span style={{ color: statusColor, fontWeight: 700 }}>
                {result.success
                  ? 'Berhasil / Valid'
                  : result.notice
                  ? 'Belum Dapat Dilakukan'
                  : 'Tidak Valid'}
              </span>
            </p>

            <p
              style={{
                color: isInvalid ? '#b91c1c' : undefined,
                fontWeight: isInvalid ? 600 : undefined,
              }}
            >
              {result.message}
            </p>

            {result.data && (
              <div style={{ fontSize: '0.85rem', overflowWrap: 'anywhere' }}>
                {result.data.ballot_count !== undefined &&
                  result.data.ballot_count !== null && (
                  <p>
                    Ballot Count: {result.data.ballot_count}
                  </p>
                )}

                {result.data.blocks_checked !== undefined && (
                  <p>
                    Blocks Checked: {result.data.blocks_checked}
                  </p>
                )}

                {result.data.block_index !== undefined && (
                  <p>
                    Sealed Block Index: {result.data.block_index}
                  </p>
                )}

                {result.data.merkle_root && (
                  <p>
                    Merkle Root: <code>{result.data.merkle_root}</code>
                  </p>
                )}

                {result.data.block_hash && (
                  <p>
                    Block Hash: <code>{result.data.block_hash}</code>
                  </p>
                )}

                {result.data.last_hash && (
                  <p>
                    Last Hash: <code>{result.data.last_hash}</code>
                  </p>
                )}

                {result.data.failed_block !== undefined && (
                  <p
                    style={{
                      color: isInvalid ? '#b91c1c' : undefined,
                      fontWeight: isInvalid ? 600 : undefined,
                    }}
                  >
                    Failed Block: {result.data.failed_block}
                  </p>
                )}

                {/* ── Anchor on-chain (Issue #79) ─────────────── */}
                {result.data.anchor_status !== undefined && (
                  <div
                    style={{
                      marginTop: '0.75rem',
                      padding: '0.75rem',
                      borderRadius: '8px',
                      background: '#f5f3ff',
                      border: '1px solid #ddd6fe',
                    }}
                  >
                    <p style={{ marginTop: 0 }}>
                      <strong>Anchor NEAR: </strong>
                      <AnchorBadge status={result.data.anchor_status} />
                    </p>

                    {result.data.tx_hash && (
                      <p style={{ marginBottom: '0.35rem' }}>
                        Tx Hash:{' '}
                        <a
                          href={
                            result.data.explorer_url ||
                            explorerUrl(
                              result.data.tx_hash,
                              result.data.near_network
                            )
                          }
                          target="_blank"
                          rel="noreferrer"
                          style={{ wordBreak: 'break-all' }}
                        >
                          {result.data.tx_hash} ↗
                        </a>
                      </p>
                    )}

                    {result.data.near_account && (
                      <p style={{ marginBottom: '0.35rem' }}>
                        Akun: <code>{result.data.near_account}</code>
                        {result.data.near_network
                          ? ` (${result.data.near_network})`
                          : ''}
                      </p>
                    )}

                    {result.data.anchor_error && (
                      <p style={{ marginBottom: 0, color: '#b45309' }}>
                        Error: {result.data.anchor_error}
                      </p>
                    )}
                  </div>
                )}

                {/* ── Hasil perbandingan on-chain (verify) ───── */}
                {result.data.onchain_status !== undefined && (
                  <div
                    style={{
                      marginTop: '0.75rem',
                      padding: '0.75rem',
                      borderRadius: '8px',
                      background:
                        result.data.onchain_valid === true
                          ? '#f0fdf4'
                          : result.data.onchain_valid === false
                          ? '#fef2f2'
                          : '#f8fafc',
                      border: '1px solid #e2e8f0',
                    }}
                  >
                    <p style={{ marginTop: 0 }}>
                      <strong>Verifikasi On-chain: </strong>
                      <OnChainBadge
                        status={result.data.onchain_status}
                        valid={result.data.onchain_valid}
                      />
                    </p>

                    {result.data.onchain_merkle_root && (
                      <p style={{ marginBottom: '0.35rem' }}>
                        Root On-chain:{' '}
                        <code>{result.data.onchain_merkle_root}</code>
                      </p>
                    )}

                    {result.data.onchain_status === 'mismatch' && (
                      <p style={{ marginBottom: 0, color: '#b91c1c' }}>
                        Root di NEAR berbeda dengan data lokal — hasil lokal
                        tidak dapat dipercaya.
                      </p>
                    )}

                    {(result.data.onchain_status === 'unreachable' ||
                      result.data.onchain_status === 'read_failed' ||
                      result.data.onchain_status === 'not_anchored') && (
                      <p style={{ marginBottom: 0, color: '#b45309' }}>
                        Belum bisa dicek on-chain
                        {result.data.onchain_error
                          ? `: ${result.data.onchain_error}`
                          : '.'}{' '}
                        Jalankan <em>Anchor on-chain</em> bila status anchor
                        masih pending/failed.
                      </p>
                    )}
                  </div>
                )}
              </div>
            )}
          </div>
        )}
      </div>
    </section>
  )
}


function ElectionsPanel() {
  const [elections,   setElections]   = useState([])
  const [loading,     setLoading]     = useState(true)
  const [listError,   setListError]   = useState('')

  // ── Form buat election ────────────────────────────────────
  const [showForm,  setShowForm]  = useState(false)
  const [creating,  setCreating]  = useState(false)
  const [createErr, setCreateErr] = useState('')
  const [form, setForm] = useState({
    title: '', description: '', start_time: '', end_time: '',
  })

  // ── Form edit election (draft) ────────────────────────────
  const [editingElection,  setEditingElection]  = useState(null)
  const [updatingElection, setUpdatingElection] = useState(false)
  const [editErr,          setEditErr]          = useState('')
  const [editForm, setEditForm] = useState({
    title: '', description: '', start_time: '', end_time: '',
  })

  // ── Edit status / inline ──────────────────────────────────
  const [updatingId, setUpdatingId] = useState(null)

  // ── Modals: Paslon & Voters ───────────────────────────────
  const [selectedCandidatesEl, setSelectedCandidatesEl] = useState(null)
  const [selectedVotersEl, setSelectedVotersEl]         = useState(null)

  const token = localStorage.getItem('tc_token')

  const loadElections = useCallback(async () => {
    setLoading(true)
    setListError('')
    try {
      const res  = await fetch(apiUrl('/elections'), {
        headers: { Authorization: `Bearer ${token}` },
      })
      const data = await readJson(res)
      if (!res.ok) { setListError(data.error || 'Gagal memuat pemilihan.'); return }
      setElections(data.elections ?? [])
    } catch (err) {
      setListError(err?.message === 'Failed to fetch'
        ? 'Tidak dapat terhubung ke server.'
        : (err?.message || 'Gagal memuat pemilihan.'))
    } finally {
      setLoading(false)
    }
  }, [token])

  useEffect(() => { loadElections() }, [loadElections])

  async function handleCreate(e) {
    e.preventDefault()
    setCreating(true)
    setCreateErr('')
    // Konversi datetime-local (format "2026-11-10T08:00") ke ISO 8601 dengan detik
    const payload = {
      ...form,
      start_time: form.start_time ? new Date(form.start_time).toISOString() : '',
      end_time:   form.end_time   ? new Date(form.end_time).toISOString()   : '',
    }
    try {
      const res  = await fetch(apiUrl('/elections'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${token}` },
        body: JSON.stringify(payload),
      })
      const data = await readJson(res)
      if (!res.ok) { setCreateErr(data.error || 'Gagal membuat pemilihan.'); return }
      setForm({ title: '', description: '', start_time: '', end_time: '' })
      setShowForm(false)
      loadElections()
    } catch (err) {
      setCreateErr(err?.message === 'Failed to fetch'
        ? 'Tidak dapat terhubung ke server.'
        : (err?.message || 'Gagal membuat pemilihan.'))
    } finally {
      setCreating(false)
    }
  }

  async function handleSetStatus(election, newStatus) {
    if (!window.confirm(`Ubah status "${election.title}" menjadi ${newStatus}?`)) return
    setUpdatingId(election.id)
    try {
      const res  = await fetch(apiUrl(`/elections/${election.id}`), {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${token}` },
        body: JSON.stringify({ status: newStatus }),
      })
      const data = await readJson(res)
      if (!res.ok) { alert(data.error || 'Gagal memperbarui status.'); return }
      loadElections()
    } catch (err) {
      alert(err?.message || 'Gagal memperbarui status.')
    } finally {
      setUpdatingId(null)
    }
  }

  function toDatetimeLocal(isoStr) {
    if (!isoStr) return ''
    try {
      const d = new Date(isoStr)
      if (isNaN(d.getTime())) return ''
      const pad = n => String(n).padStart(2, '0')
      return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
    } catch {
      return ''
    }
  }

  function startEditElection(election) {
    setEditingElection(election)
    setEditErr('')
    setEditForm({
      title: election.title ?? '',
      description: election.description ?? '',
      start_time: toDatetimeLocal(election.start_time),
      end_time: toDatetimeLocal(election.end_time),
    })
  }

  function cancelEditElection() {
    setEditingElection(null)
    setEditErr('')
  }

  async function handleUpdateElection(e) {
    e.preventDefault()
    if (!editingElection) return
    setUpdatingElection(true)
    setEditErr('')

    const payload = {
      title: editForm.title.trim(),
      description: editForm.description.trim(),
      start_time: editForm.start_time ? new Date(editForm.start_time).toISOString() : '',
      end_time:   editForm.end_time   ? new Date(editForm.end_time).toISOString()   : '',
    }

    try {
      const res = await fetch(apiUrl(`/elections/${editingElection.id}`), {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${token}` },
        body: JSON.stringify(payload),
      })
      const data = await readJson(res)
      if (!res.ok) {
        setEditErr(data.error || 'Gagal memperbarui pemilihan.')
        return
      }
      setEditingElection(null)
      loadElections()
    } catch (err) {
      setEditErr(err?.message === 'Failed to fetch'
        ? 'Tidak dapat terhubung ke server.'
        : (err?.message || 'Gagal memperbarui pemilihan.'))
    } finally {
      setUpdatingElection(false)
    }
  }

  async function handleDelete(election) {
    if (!window.confirm(`Hapus pemilihan "${election.title}"?\nTindakan ini tidak dapat dibatalkan.`)) return
    try {
      const res  = await fetch(apiUrl(`/elections/${election.id}`), {
        method: 'DELETE',
        headers: { Authorization: `Bearer ${token}` },
      })
      const data = await readJson(res)
      if (!res.ok) { alert(data.error || 'Gagal menghapus.'); return }
      loadElections()
    } catch (err) {
      alert(err?.message || 'Gagal menghapus.')
    }
  }

  const STATUS_EL = {
    draft:  { label: 'Draft',   cls: 'badge--draft'  },
    active: { label: 'Aktif',   cls: 'badge--active' },
    closed: { label: 'Selesai', cls: 'badge--closed' },
  }

  return (
    <section className="admin-panel" aria-label="Manajemen pemilihan">
      <div className="admin-head">
        <div className="admin-title admin-title--icon">
          <span className="admin-title-icon" aria-hidden="true"><BarChart3 size={22} strokeWidth={1.75} /></span>
          <div>
            <h1>Pemilihan</h1>
            <p>Buat dan kelola sesi pemilihan, kandidat, serta peserta pemilih.</p>
          </div>
        </div>
        <button
          className="admin-create-btn"
          onClick={() => { setShowForm(v => !v); setCreateErr('') }}
          aria-expanded={showForm}
        >
          <PlusIcon />
          Buat pemilihan
        </button>
      </div>

      {/* ── Form buat election ── */}
      {showForm && (
        <form className="create-panel" onSubmit={handleCreate}>
          {createErr && <p className="invite-error" role="alert">{createErr}</p>}
          <div className="create-fields el-create-fields">
            <div className="create-field" style={{ gridColumn: '1 / -1' }}>
              <label htmlFor="el-title">Judul pemilihan <span style={{ color: '#c0392b' }}>*</span></label>
              <input
                id="el-title"
                type="text"
                placeholder="Contoh: Pemilihan Ketua BEM 2026"
                value={form.title}
                required
                maxLength={255}
                onChange={e => { setForm(p => ({ ...p, title: e.target.value })); setCreateErr('') }}
              />
            </div>
            <div className="create-field" style={{ gridColumn: '1 / -1' }}>
              <label htmlFor="el-desc">Deskripsi (opsional)</label>
              <input
                id="el-desc"
                type="text"
                placeholder="Keterangan singkat tentang pemilihan ini"
                value={form.description}
                onChange={e => setForm(p => ({ ...p, description: e.target.value }))}
              />
            </div>
            <div className="create-field">
              <label htmlFor="el-start">Waktu mulai <span style={{ color: '#c0392b' }}>*</span></label>
              <input
                id="el-start"
                type="datetime-local"
                value={form.start_time}
                required
                onChange={e => setForm(p => ({ ...p, start_time: e.target.value }))}
              />
            </div>
            <div className="create-field">
              <label htmlFor="el-end">Waktu selesai <span style={{ color: '#c0392b' }}>*</span></label>
              <input
                id="el-end"
                type="datetime-local"
                value={form.end_time}
                required
                onChange={e => setForm(p => ({ ...p, end_time: e.target.value }))}
              />
            </div>
          </div>
          <div className="create-actions">
            <button type="submit" className="create-submit" disabled={creating}>
              {creating ? 'Menyimpan…' : 'Buat pemilihan'}
            </button>
            <button type="button" className="create-cancel" onClick={() => { setShowForm(false); setCreateErr('') }}>
              Batal
            </button>
          </div>
        </form>
      )}

      {/* ── Form edit election (draft only) ── */}
      {editingElection && (
        <form className="create-panel" onSubmit={handleUpdateElection} style={{ border: '2px solid #3468b0' }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '1rem' }}>
            <h3 style={{ margin: 0, fontSize: '1rem', fontWeight: 700, color: '#3468b0' }}>
              Edit Pemilihan (Draft): {editingElection.title}
            </h3>
            <span style={{ fontSize: '0.75rem', color: 'var(--muted)' }}>
              Hanya pemilihan berstatus draft yang dapat diedit
            </span>
          </div>
          {editErr && <p className="invite-error" role="alert">{editErr}</p>}
          <div className="create-fields el-create-fields">
            <div className="create-field" style={{ gridColumn: '1 / -1' }}>
              <label htmlFor="edit-el-title">Judul pemilihan <span style={{ color: '#c0392b' }}>*</span></label>
              <input
                id="edit-el-title"
                type="text"
                placeholder="Contoh: Pemilihan Ketua BEM 2026"
                value={editForm.title}
                required
                maxLength={255}
                onChange={e => { setEditForm(p => ({ ...p, title: e.target.value })); setEditErr('') }}
              />
            </div>
            <div className="create-field" style={{ gridColumn: '1 / -1' }}>
              <label htmlFor="edit-el-desc">Deskripsi (opsional)</label>
              <input
                id="edit-el-desc"
                type="text"
                placeholder="Keterangan singkat tentang pemilihan ini"
                value={editForm.description}
                onChange={e => setEditForm(p => ({ ...p, description: e.target.value }))}
              />
            </div>
            <div className="create-field">
              <label htmlFor="edit-el-start">Waktu mulai <span style={{ color: '#c0392b' }}>*</span></label>
              <input
                id="edit-el-start"
                type="datetime-local"
                value={editForm.start_time}
                required
                onChange={e => setEditForm(p => ({ ...p, start_time: e.target.value }))}
              />
            </div>
            <div className="create-field">
              <label htmlFor="edit-el-end">Waktu selesai <span style={{ color: '#c0392b' }}>*</span></label>
              <input
                id="edit-el-end"
                type="datetime-local"
                value={editForm.end_time}
                required
                onChange={e => setEditForm(p => ({ ...p, end_time: e.target.value }))}
              />
            </div>
          </div>
          <div className="create-actions">
            <button type="submit" className="create-submit" disabled={updatingElection}>
              {updatingElection ? 'Menyimpan perubahan…' : 'Simpan Perubahan'}
            </button>
            <button type="button" className="create-cancel" onClick={cancelEditElection}>
              Batal
            </button>
          </div>
        </form>
      )}

      {listError && <p className="invite-error" role="alert">{listError}</p>}

      {/* ── Daftar election ── */}
      <div
        className="invite-card"
        style={{
          maxHeight: '430px',
          overflowY: 'auto',
          overflowX: 'hidden',
          display: 'flex',
          flexDirection: 'column',
        }}
      >
        {loading && <p className="invite-list-note">Memuat pemilihan…</p>}

        {!loading && elections.length === 0 && (
          <p className="invite-list-note">Belum ada pemilihan. Klik "Buat pemilihan" untuk memulai.</p>
        )}

        {!loading && elections.map(el => {
          const st = STATUS_EL[el.status] ?? { label: el.status, cls: '' }
          const isUpdating = updatingId === el.id
          return (
            <div className="invite-row el-row" key={el.id}>

              {/* Info */}
              <div className="el-info">
                <div className="el-title-row">
                  <span className="invite-email" style={{ fontWeight: 700 }}>{el.title}</span>
                  <span className={`badge ${st.cls}`}>{st.label}</span>
                </div>
                {el.description && (
                  <span className="invite-date" style={{ marginTop: '0.1rem' }}>{el.description}</span>
                )}
                <div className="el-meta">
                  <span>{formatDate(el.start_time)} → {formatDate(el.end_time)}</span>
                  <span>{el.candidate_count} paslon</span>
                  <span>{el.voter_count ?? 0} pemilih terdaftar</span>
                </div>
              </div>

              {/* Aksi Paslon, Pemilih, & Status */}
              <div className="el-actions">
                <button
                  type="button"
                  className="copy-btn"
                  onClick={() => setSelectedCandidatesEl(el)}
                  title="Kelola Paslon & Foto"
                >
                  Paslon ({el.candidate_count})
                </button>
                <button
                  type="button"
                  className="copy-btn"
                  onClick={() => setSelectedVotersEl(el)}
                  title="Tentukan Peserta Pemilih"
                >
                  Peserta ({el.voter_count ?? 0})
                </button>

                {el.status === 'draft' && (
                  <>
                    <button
                      type="button"
                      className="copy-btn"
                      style={{ fontSize: '0.78rem', padding: '0.35rem 0.75rem', fontWeight: 600 }}
                      disabled={isUpdating}
                      onClick={() => startEditElection(el)}
                      title="Edit informasi pemilihan"
                    >
                      Edit
                    </button>
                    <button
                      className="create-submit"
                      style={{ fontSize: '0.78rem', padding: '0.35rem 0.9rem' }}
                      disabled={isUpdating}
                      onClick={() => handleSetStatus(el, 'active')}
                      title="Buka pemilihan untuk voting"
                    >
                      {isUpdating ? '…' : 'Buka'}
                    </button>
                  </>
                )}
                {el.status === 'active' && (
                  <button
                    className="create-submit"
                    style={{ fontSize: '0.78rem', padding: '0.35rem 0.9rem', background: '#2a7a3b', borderColor: '#2a7a3b' }}
                    disabled={isUpdating}
                    onClick={() => handleSetStatus(el, 'closed')}
                    title="Tutup dan hitung hasil"
                  >
                    {isUpdating ? '…' : 'Tutup'}
                  </button>
                )}
                {el.status === 'closed' && (
                  <Link
                    to={`/hasil/${el.id}`}
                    className="create-submit"
                    style={{ fontSize: '0.78rem', padding: '0.35rem 0.9rem', background: '#3468b0', borderColor: '#3468b0', textDecoration: 'none' }}
                  >
                    Hasil
                  </Link>
                )}
                {el.status === 'draft' && (
                  <button
                    className="revoke-btn"
                    disabled={isUpdating}
                    onClick={() => handleDelete(el)}
                    title="Hapus pemilihan (hanya draft)"
                  >
                    <RevokeIcon />
                  </button>
                )}
              </div>
            </div>
          )
        })}
      </div>

      <p className="admin-footnote">
        Status: <strong>Draft</strong> = belum dibuka · <strong>Aktif</strong> = sedang voting · <strong>Selesai</strong> = hasil tersedia.
        Kelola pasangan calon serta tentukan akun pemilih yang berhak mengikuti pemilihan sebelum pemilihan dibuka.
      </p>

      {/* Modal Paslon */}
      {selectedCandidatesEl && (
        <CandidatesModal
          election={selectedCandidatesEl}
          onClose={() => setSelectedCandidatesEl(null)}
          onRefreshElection={loadElections}
        />
      )}

      {/* Modal Pemilih */}
      {selectedVotersEl && (
        <VotersModal
          election={selectedVotersEl}
          onClose={() => setSelectedVotersEl(null)}
          onRefreshElection={loadElections}
        />
      )}
    </section>
  )
}

/* ── Voter Elections Overview Panel (Dashboard Pemilih) ─────────────── */
function VoterDashboardView() {
  const navigate = useNavigate()
  const token    = localStorage.getItem('tc_token')
  const [elections, setElections] = useState([])
  const [loading, setLoading]     = useState(true)
  const [error, setError]         = useState('')

  const loadVoterElections = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const res = await fetch(apiUrl('/elections?with_candidates=1'), {
        headers: { Authorization: `Bearer ${token}` },
      })
      const data = await readJson(res)
      if (!res.ok) throw new Error(data.error || 'Gagal memuat pemilihan.')
      setElections(data.elections ?? [])
    } catch (err) {
      setError(err?.message || 'Gagal memuat pemilihan.')
    } finally {
      setLoading(false)
    }
  }, [token])

  useEffect(() => { loadVoterElections() }, [loadVoterElections])

  const registeredElections = elections.filter(e => e.is_registered)

  if (loading) {
    return (
      <main className="dash-main" style={{ maxWidth: '980px', width: '100%', margin: '0 auto', padding: '2rem 1.5rem' }}>
        <p style={{ color: 'var(--muted)' }}>Memuat agenda pemilihan Anda…</p>
      </main>
    )
  }

  if (error) {
    return (
      <main className="dash-main" style={{ maxWidth: '980px', width: '100%', margin: '0 auto', padding: '2rem 1.5rem' }}>
        <div style={{ background: '#fef2f2', border: '1px solid #fca5a5', borderRadius: '10px', padding: '1rem', color: '#b91c1c' }}>
          {error}
        </div>
      </main>
    )
  }

  if (registeredElections.length === 0) {
    return (
      <main className="dash-main">
        <div className="dash-empty">
          <div className="dash-empty-icon" aria-hidden="true">
            <BallotIcon />
          </div>
          <h1>Belum Terdaftar di Pemilihan</h1>
          <p>Anda belum diikutsertakan ke dalam pemilihan apa pun oleh admin/panitia.</p>
        </div>
      </main>
    )
  }

  return (
    <main className="dash-main dash-main--voter" style={{ display: 'block', maxWidth: '980px', width: '100%', margin: '0 auto', padding: '2.5rem 1.5rem 4rem' }}>
      <header className="admin-head" style={{ marginBottom: '2rem' }}>
        <div className="admin-title">
          <h1>Agenda Pemilihan Anda</h1>
          <p>
            Berikut adalah daftar pemilihan yang Anda ikuti. Silakan geser paslon ke samping untuk melihat visi & misi, atau buka bilik suara untuk menentukan pilihan.
          </p>
        </div>
      </header>

      <div style={{ display: 'flex', flexDirection: 'column', gap: '2rem' }}>
        {registeredElections.map((el) => {
          const candidates = el.candidates ?? []
          return (
            <section
              key={el.id}
              style={{
                background: 'var(--white)',
                border: '1px solid var(--border)',
                borderRadius: '16px',
                padding: '1.75rem',
                boxShadow: '0 4px 16px rgba(0,0,0,0.03)',
              }}
            >
              {/* Header Pemilihan */}
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', flexWrap: 'wrap', gap: '1rem', paddingBottom: '1.25rem', borderBottom: '1px solid var(--border)' }}>
                <div>
                  <div style={{ display: 'flex', alignItems: 'center', gap: '0.6rem', flexWrap: 'wrap' }}>
                    <h2 style={{ fontSize: '1.3rem', fontWeight: 800, margin: 0, color: 'var(--black)' }}>
                      {el.title}
                    </h2>
                    <span className={`badge badge--${el.status}`}>
                      {el.status === 'active' ? 'Sedang Berlangsung' : el.status === 'closed' ? 'Selesai' : 'Persiapan'}
                    </span>
                    {el.has_voted ? (
                      <span style={{ fontSize: '0.75rem', fontWeight: 700, padding: '0.2rem 0.6rem', borderRadius: '6px', background: '#e8f5e9', color: '#2a7a3b' }}>
                        Suara Telah Diinput
                      </span>
                    ) : (
                      <span style={{ fontSize: '0.75rem', fontWeight: 700, padding: '0.2rem 0.6rem', borderRadius: '6px', background: '#fef2f2', color: '#b91c1c' }}>
                        Belum Memberikan Suara
                      </span>
                    )}
                  </div>
                  {el.description && (
                    <p style={{ fontSize: '0.88rem', color: 'var(--muted)', marginTop: '0.35rem' }}>
                      {el.description}
                    </p>
                  )}
                  <div style={{ fontSize: '0.8rem', color: 'var(--muted)', marginTop: '0.4rem' }}>
                    Periode: <strong>{formatDate(el.start_time)}</strong> s/d <strong>{formatDate(el.end_time)}</strong>
                  </div>
                </div>

                {el.status === 'active' && (
                  <button
                    className="create-submit"
                    onClick={() => navigate('/pilih')}
                    style={{
                      background: el.has_voted ? '#4b5563' : '#F13C35',
                      borderColor: el.has_voted ? '#4b5563' : '#F13C35',
                      fontSize: '0.88rem',
                      padding: '0.6rem 1.25rem',
                      whiteSpace: 'nowrap',
                    }}
                  >
                    {el.has_voted ? 'Lihat Pilihan Anda' : 'Buka Bilik Suara →'}
                  </button>
                )}
                {el.status === 'closed' && (
                  <Link
                    to={`/hasil/${el.id}`}
                    className="create-submit"
                    style={{
                      background: '#3468b0',
                      borderColor: '#3468b0',
                      fontSize: '0.88rem',
                      padding: '0.6rem 1.25rem',
                      textDecoration: 'none',
                      whiteSpace: 'nowrap',
                    }}
                  >
                    Lihat Hasil Akhir
                  </Link>
                )}
              </div>

              {/* Daftar Pasangan Calon & Visi Misi */}
              <div style={{ marginTop: '1.25rem' }}>
                <h3 style={{ fontSize: '0.95rem', fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.04em', color: 'var(--muted)', marginBottom: '1rem' }}>
                  Daftar Pasangan Calon ({candidates.length})
                </h3>

                {candidates.length === 0 ? (
                  <p style={{ fontSize: '0.85rem', color: 'var(--muted)' }}>Belum ada pasangan calon yang terdaftar pada pemilihan ini.</p>
                ) : (
                  <div style={{
                    display: 'flex',
                    gap: '1.25rem',
                    overflowX: 'auto',
                    paddingBottom: '0.85rem',
                    scrollSnapType: 'x mandatory',
                    WebkitOverflowScrolling: 'touch',
                  }}>
                    {candidates.map((c, i) => (
                      <div
                        key={c.id}
                        style={{
                          flex: '0 0 320px',
                          maxWidth: '320px',
                          scrollSnapAlign: 'start',
                          background: 'var(--cream)',
                          border: '1px solid var(--border)',
                          borderRadius: '12px',
                          padding: '1.25rem',
                          display: 'flex',
                          flexDirection: 'column',
                          gap: '0.75rem',
                        }}
                      >
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.85rem' }}>
                          <CandidatePhoto
                            candidate={c}
                            electionId={el.id}
                            token={token}
                            style={{
                              width: '64px',
                              height: '64px',
                              borderRadius: '10px',
                            }}
                            fallbackSize="1.8rem"
                          />
                          <div style={{ minWidth: 0 }}>
                            <span style={{ fontSize: '0.72rem', fontWeight: 700, color: 'var(--muted)', letterSpacing: '0.05em' }}>
                              PASLON {String(i + 1).padStart(2, '0')}
                            </span>
                            <h4 style={{
                              fontSize: '1.05rem',
                              fontWeight: 800,
                              margin: '0.1rem 0 0 0',
                              color: 'var(--black)',
                              overflow: 'hidden',
                              textOverflow: 'ellipsis',
                              whiteSpace: 'nowrap'
                            }}>
                              {c.name}
                            </h4>
                          </div>
                        </div>

                        {c.vision && (
                          <div style={{
                            background: 'var(--white)',
                            padding: '0.65rem 0.85rem',
                            borderRadius: '8px',
                            border: '1px solid var(--border)',
                            fontSize: '0.82rem',
                          }}>
                            <span style={{ fontWeight: 700, color: 'var(--black)', display: 'block', marginBottom: '0.15rem' }}>
                              Visi:
                            </span>
                            <span style={{ color: 'var(--muted)', fontStyle: 'italic', display: '-webkit-box', WebkitLineClamp: 3, WebkitBoxOrient: 'vertical', overflow: 'hidden' }}>
                              "{c.vision}"
                            </span>
                          </div>
                        )}

                        {c.mission && (
                          <div style={{ fontSize: '0.8rem', color: 'var(--black)', lineHeight: 1.5 }}>
                            <span style={{ fontWeight: 700, display: 'block', marginBottom: '0.2rem' }}>Misi:</span>
                            <p style={{ margin: 0, color: '#374151', whiteSpace: 'pre-line', display: '-webkit-box', WebkitLineClamp: 5, WebkitBoxOrient: 'vertical', overflow: 'hidden' }}>
                              {c.mission}
                            </p>
                          </div>
                        )}
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </section>
          )
        })}
      </div>
    </main>
  )
}

const ADMIN_TABS = [
  { id: 'pemilihan', label: 'Pemilihan' },
  { id: 'undangan',  label: 'Undangan' },
  { id: 'audit',     label: 'Blockchain Audit' },
  { id: 'keamanan',  label: 'Log Keamanan' },
]

export default function DashboardPage() {
  const navigate   = useNavigate()
  const [showEgg, setShowEgg] = useState(false)
  const { user } = useAuth()
  const isAdmin = user?.role === 'admin'
  const [searchParams, setSearchParams] = useSearchParams()

  // Tab aktif dari URL (?tab=...) — fallback ke 'pemilihan'
  const rawTab = searchParams.get('tab')
  const activeTab = ADMIN_TABS.some(t => t.id === rawTab) ? rawTab : 'pemilihan'

  // Track tab yang pernah dibuka agar tetap ter-mount (state/filter tidak hilang)
  const [openedTabs, setOpenedTabs] = useState(() => new Set([activeTab]))
  useEffect(() => {
    setOpenedTabs(prev => {
      if (prev.has(activeTab)) return prev
      const next = new Set(prev)
      next.add(activeTab)
      return next
    })
  }, [activeTab])

  // Auth guard - tanpa token langsung ke halaman login
  // (letakkan SETELAH semua hooks agar urutan hooks tetap konsisten)
  if (!localStorage.getItem('tc_token')) {
    return <Navigate to="/masuk" replace />
  }

  function handleLogout() {
    localStorage.removeItem('tc_token')
    navigate('/masuk')
  }

  function selectTab(tabId) {
    setSearchParams({ tab: tabId }, { replace: true })
  }

  function handleTabKeyDown(e, currentId) {
    const idx = ADMIN_TABS.findIndex(t => t.id === currentId)
    let next = null
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
      next = ADMIN_TABS[(idx + 1) % ADMIN_TABS.length].id
    } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
      next = ADMIN_TABS[(idx - 1 + ADMIN_TABS.length) % ADMIN_TABS.length].id
    } else if (e.key === 'Home') {
      next = ADMIN_TABS[0].id
    } else if (e.key === 'End') {
      next = ADMIN_TABS[ADMIN_TABS.length - 1].id
    }
    if (next) {
      e.preventDefault()
      selectTab(next)
      document.getElementById(`dash-tab-${next}`)?.focus()
    }
  }

  return (
    <div className="dash-shell">

      {/* Easter egg overlay */}
      {showEgg && (
        <EasterEgg
          username={user?.username}
          onClose={() => setShowEgg(false)}
        />
      )}

      {isAdmin ? (
        <main className="dash-main dash-main--admin">
          {/* Tab bar */}
          <div className="dash-tabs" role="tablist" aria-label="Panel dasbor admin">
            {ADMIN_TABS.map(({ id, label }) => {
              const Icon = TAB_ICONS[id]
              const isActive = activeTab === id
              return (
                <button
                  key={id}
                  id={`dash-tab-${id}`}
                  type="button"
                  role="tab"
                  className={`dash-tab ${isActive ? 'dash-tab--active' : ''}`}
                  aria-selected={isActive}
                  aria-controls={`dash-panel-${id}`}
                  tabIndex={isActive ? 0 : -1}
                  onClick={() => selectTab(id)}
                  onKeyDown={(e) => handleTabKeyDown(e, id)}
                >
                  <Icon size={16} strokeWidth={1.8} aria-hidden="true" />
                  {label}
                </button>
              )
            })}
          </div>

          {/* Panel aktif — hanya tab yang pernah dibuka yang di-mount */}
          <div
            id="dash-panel-pemilihan"
            role="tabpanel"
            aria-labelledby="dash-tab-pemilihan"
            hidden={activeTab !== 'pemilihan'}
          >
            {openedTabs.has('pemilihan') && <ElectionsPanel />}
          </div>
          <div
            id="dash-panel-undangan"
            role="tabpanel"
            aria-labelledby="dash-tab-undangan"
            hidden={activeTab !== 'undangan'}
          >
            {openedTabs.has('undangan') && <InvitesPanel />}
          </div>
          <div
            id="dash-panel-audit"
            role="tabpanel"
            aria-labelledby="dash-tab-audit"
            hidden={activeTab !== 'audit'}
          >
            {openedTabs.has('audit') && <BlockchainAuditPanel />}
          </div>
          <div
            id="dash-panel-keamanan"
            role="tabpanel"
            aria-labelledby="dash-tab-keamanan"
            hidden={activeTab !== 'keamanan'}
          >
            {openedTabs.has('keamanan') && <UserSecuritySearchPanel />}
          </div>
        </main>
      ) : (
        <VoterDashboardView />
      )}
    </div>
  )
}
