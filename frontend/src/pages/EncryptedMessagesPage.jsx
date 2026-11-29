import { useEffect } from 'react'
import { Navigate, useSearchParams } from 'react-router-dom'
import { FolderLock, MessageSquareText, Mic, ShieldCheck } from 'lucide-react'
import { useAuth } from '../hooks/useAuthSession'
import TextMessagesPanel from '../components/TextMessagesPanel'
import VoiceMessagesPanel from '../components/VoiceMessagesPanel'
import AdminStoragePanel from '../components/AdminStoragePanel'
import './EncryptedMessagesPage.css'

/* Sub-tab utama Safe Zone: komunikasi (pesan) atau penyimpanan file.
   Penyimpanan file hanya untuk admin (endpoint dibungkus requireAdmin). */
const TOP_TABS = [
  { id: 'komunikasi', label: 'Komunikasi Terenkripsi', icon: MessageSquareText },
  { id: 'file', label: 'Penyimpanan File', icon: FolderLock },
]

const SUB_TABS = [
  { id: 'teks', label: 'Pesan Teks', icon: MessageSquareText },
  { id: 'suara', label: 'Pesan Suara', icon: Mic },
]

/**
 * Samakan isi URL dengan kondisi sebenarnya.
 * - Nilai lama `?tab=teks` / `?tab=suara` dipetakan ke
 *   `?tab=komunikasi&sub=teks|suara`.
 * - `file` hanya untuk admin; `suara` hanya untuk admin.
 */
function normalizeParams(top, sub, isAdmin) {
  let nextTop = top
  let nextSub = sub

  if (nextTop === 'teks' || nextTop === 'suara') {
    nextSub = nextTop
    nextTop = 'komunikasi'
  }

  if (nextTop !== 'komunikasi' && nextTop !== 'file') {
    nextTop = 'komunikasi'
  }

  if (nextTop === 'file' && !isAdmin) {
    nextTop = 'komunikasi'
  }

  if (nextSub !== 'teks' && nextSub !== 'suara') {
    nextSub = 'teks'
  }

  if (nextSub === 'suara' && !isAdmin) {
    nextSub = 'teks'
  }

  return { top: nextTop, sub: nextSub }
}

function handleTabListKeyDown(event, tabs, onSelect, getActiveIndex) {
  const currentIndex = getActiveIndex()
  let nextIndex = null

  if (event.key === 'ArrowRight') {
    nextIndex = (currentIndex + 1) % tabs.length
  } else if (event.key === 'ArrowLeft') {
    nextIndex = (currentIndex - 1 + tabs.length) % tabs.length
  } else if (event.key === 'Home') {
    nextIndex = 0
  } else if (event.key === 'End') {
    nextIndex = tabs.length - 1
  }

  if (nextIndex === null) return

  event.preventDefault()
  onSelect(tabs[nextIndex].id)
}

export default function EncryptedMessagesPage() {
  const { user, token, isLoading } = useAuth()
  const [searchParams, setSearchParams] = useSearchParams()

  const isAdmin = user?.role === 'admin'

  const topTabs = isAdmin
    ? TOP_TABS
    : TOP_TABS.filter(tab => tab.id === 'komunikasi')

  const subTabs = isAdmin
    ? SUB_TABS
    : SUB_TABS.filter(tab => tab.id === 'teks')

  const rawTop = searchParams.get('tab')
  const rawSub = searchParams.get('sub')
  const { top: activeTop, sub: activeSub } = normalizeParams(
    rawTop,
    rawSub,
    isAdmin,
  )

  /* Samakan URL bila parameter tidak dikenal / tidak diizinkan.
     Tunggu pemuatan sesi agar nilai default tidak ditulis saat reload. */
  useEffect(() => {
    if (isLoading) return

    if (rawTop !== activeTop || rawSub !== activeSub) {
      setSearchParams({ tab: activeTop, sub: activeSub }, { replace: true })
    }
  }, [isLoading, rawTop, rawSub, activeTop, activeSub, setSearchParams])

  function selectTop(tabId) {
    setSearchParams({ tab: tabId, sub: activeSub }, { replace: true })
  }

  function selectSub(tabId) {
    setSearchParams({ tab: 'komunikasi', sub: tabId }, { replace: true })
  }

  function handleTopKeyDown(event) {
    handleTabListKeyDown(event, topTabs, selectTop, () =>
      topTabs.findIndex(tab => tab.id === activeTop),
    )
  }

  function handleSubKeyDown(event) {
    handleTabListKeyDown(event, subTabs, selectSub, () =>
      subTabs.findIndex(tab => tab.id === activeSub),
    )
  }

  if (isLoading) {
    return (
      <div className="dash-shell">
        <main className="encrypted-page">
          <p className="encrypted-loading">Memuat sesi…</p>
        </main>
      </div>
    )
  }

  if (!token) return <Navigate to="/masuk" replace />

  return (
    <div className="dash-shell">
      <main className="encrypted-page">
        <header className="encrypted-heading">
          <h1>
            <ShieldCheck size={30} strokeWidth={1.6} aria-hidden="true" />
            Safe Zone
          </h1>
          <p>
            {isAdmin
              ? 'Area aman admin: kirim pesan terenkripsi antaradministrator, dan simpan file pribadi yang terenkripsi otomatis.'
              : 'Kirim dan simpan pesan menggunakan enkripsi authenticated encryption.'}
          </p>
        </header>

        <div
          className="encrypted-tabs"
          role="tablist"
          aria-label="Bagian Safe Zone"
          onKeyDown={handleTopKeyDown}
        >
          {topTabs.map(tab => {
            const Icon = tab.icon
            const isActive = activeTop === tab.id

            return (
              <button
                key={tab.id}
                id={`section-${tab.id}`}
                type="button"
                role="tab"
                className="encrypted-tab"
                aria-selected={isActive}
                aria-controls={`section-panel-${tab.id}`}
                tabIndex={isActive ? 0 : -1}
                onClick={() => selectTop(tab.id)}
              >
                <Icon size={17} strokeWidth={1.8} aria-hidden="true" />
                {tab.label}
              </button>
            )
          })}
        </div>

        <div
          id="section-panel-komunikasi"
          role="tabpanel"
          aria-labelledby="section-komunikasi"
          hidden={activeTop !== 'komunikasi'}
        >
          <div
            className="encrypted-tabs encrypted-tabs--sub"
            role="tablist"
            aria-label="Jenis komunikasi terenkripsi"
            onKeyDown={handleSubKeyDown}
          >
            {subTabs.map(tab => {
              const Icon = tab.icon
              const isActive = activeSub === tab.id

              return (
                <button
                  key={tab.id}
                  id={`tab-${tab.id}`}
                  type="button"
                  role="tab"
                  className="encrypted-tab"
                  aria-selected={isActive}
                  aria-controls={`panel-${tab.id}`}
                  tabIndex={isActive ? 0 : -1}
                  onClick={() => selectSub(tab.id)}
                >
                  <Icon size={17} strokeWidth={1.8} aria-hidden="true" />
                  {tab.label}
                </button>
              )
            })}
          </div>

          <div
            id="panel-teks"
            role="tabpanel"
            aria-labelledby="tab-teks"
            hidden={activeSub !== 'teks'}
          >
            <TextMessagesPanel />
          </div>

          {isAdmin && (
            <div
              id="panel-suara"
              role="tabpanel"
              aria-labelledby="tab-suara"
              hidden={activeSub !== 'suara'}
            >
              <VoiceMessagesPanel />
            </div>
          )}
        </div>

        {isAdmin && (
          <div
            id="section-panel-file"
            role="tabpanel"
            aria-labelledby="section-file"
            hidden={activeTop !== 'file'}
          >
            <AdminStoragePanel />
          </div>
        )}
      </main>
    </div>
  )
}
