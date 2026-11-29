import { useCallback, useEffect, useRef, useState } from 'react'
import {
  useUsbToken,
  listUsbDrives,
  createTokenFile,
  startUsbRegister,
  verifyUsbRegister,
} from './useUsbToken'
import type { RegisterStartResponse, UsbDriveInfo } from './useUsbToken'

/**
 * Flow registrasi USB token — dipakai bersama oleh ProfileSettingsPage,
 * SecuritySetupPage, dan UsbTokenPanel supaya logikanya tidak diduplikasi.
 *
 * Alurnya kini SATU langkah (auto-provision):
 *   waiting-usb → (drive kosong) create-pin → signing → done
 *               → (drive sudah ada token) enter-pin → signing → done
 *
 * Artinya flashdisk kosong tidak perlu lagi lewat modal "Buat Token" terpisah:
 * begitu dicolok, user tinggal membuat PIN, file token ditulis lalu langsung
 * didaftarkan ke akun.
 */

export type UsbRegisterStep =
  | 'idle'
  | 'waiting-usb'
  /** Drive sudah punya file token → minta PIN yang sudah ada. */
  | 'enter-pin'
  /** Drive kosong → minta PIN BARU + konfirmasi, lalu tulis token. */
  | 'create-pin'
  | 'signing'
  | 'done'
  | 'error'

const DRIVE_POLL_MS = 2000

/** Drive fisik = bukan entri debug (current working directory pada build debug). */
const isPhysical = (d: UsbDriveInfo) => d.is_removable !== false

/**
 * Pilih drive otomatis:
 * - Tepat 1 drive fisik → langsung dipakai (auto-detect ±2 detik, seperti lalu).
 * - Lebih dari 1 → null, biar UI minta user memilih. Mencegah token tertulis
 *   ke flashdisk yang salah kalau ada lebih dari satu terpasang.
 * - Tidak ada drive fisik → fallback ke drive non-fisik yang SUDAH punya token
 *   (membangun debug tetap bisa dipakai tanpa flashdisk). Drive non-fisik
 *   tidak pernah dipilih kalau belum punya token, supaya build debug tidak
 *   menulis `.truecount_token` ke folder proyek tanpa sengaja.
 */
function pickDriveAutomatically(list: UsbDriveInfo[]): UsbDriveInfo | null {
  const physical = list.filter(isPhysical)
  if (physical.length === 1) return physical[0]
  if (physical.length > 1) return null
  return list.find((d) => d.has_token) ?? null
}

/** Pesan error dari server, atau fallback. */
function messageOf(err: unknown, fallback: string): string {
  return err instanceof Error && err.message ? err.message : fallback
}

/** Ambil user_id dari JWT (hanya untuk disimpan sebagai metadata di file token). */
function userIdFromJwt(): number {
  try {
    const raw = localStorage.getItem('tc_token')
    if (!raw) return 0
    const payload = JSON.parse(atob(raw.split('.')[1]))
    return payload.sub ?? 0
  } catch {
    return 0
  }
}

export interface UseUsbRegisterFlowOptions {
  /** Dipanggil setelah registrasi berhasil (mis. untuk muat ulang daftar token). */
  onDone?: () => void
}

export function useUsbRegisterFlow(options: UseUsbRegisterFlowOptions = {}) {
  const { onDone } = options
  const onDoneRef = useRef<(() => void) | undefined>(undefined)
  // Sinkronkan via effect (bukan saat render) supaya tidak membaca ref saat render.
  useEffect(() => {
    onDoneRef.current = onDone
  }, [onDone])

  const {
    decryptPrivateKey,
    importPrivateKey,
    signChallenge,
    base64urlToBytes,
    bytesToBase64url,
    errorRef,
    clearPending,
  } = useUsbToken()

  const [step, setStep] = useState<UsbRegisterStep>('idle')
  const [error, setError] = useState('')
  const [challengeData, setChallengeData] = useState<RegisterStartResponse | null>(null)

  const [drives, setDrives] = useState<UsbDriveInfo[]>([])
  const [selectedDrive, setSelectedDrive] = useState('')
  const [hasToken, setHasToken] = useState<boolean | null>(null)

  const [pin, setPin] = useState('')
  const [pinConfirm, setPinConfirm] = useState('')
  const [label, setLabel] = useState('')

  /**
   * Nomor urut untuk mendeteksi operasi yang sudah kedaluwarsa.
   *
   * `start()` menunggu jaringan. Kalau user keluar dari langkah registrasi
   * di tengah penungguan itu, `close()` jalan lebih dulu, lalu promise lama
   * resolve dan menulis state → flow terjebak di `waiting-usb` dengan
   * challenge basi. Guard ini membatalkan hasil start/submit lama.
   */
  const runIdRef = useRef(0)

  /** Drive fisik terdeteksi — dipakai UI untuk menampilkan pilihan kalau > 1. */
  const physicalDrives = drives.filter(isPhysical)

  /* ── Polling drive ─────────────────────────────────────────── */

  // Menunggu USB: deteksi drive lalu auto-pilih.
  useEffect(() => {
    if (step !== 'waiting-usb') return
    let cancelled = false

    const poll = async () => {
      const list = await listUsbDrives()
      if (cancelled) return
      setDrives(list)
      const picked = pickDriveAutomatically(list)
      if (picked) {
        setSelectedDrive(picked.drive)
        setHasToken(picked.has_token)
        setStep(picked.has_token ? 'enter-pin' : 'create-pin')
      }
    }

    poll()
    const intervalId = window.setInterval(poll, DRIVE_POLL_MS)
    return () => {
      cancelled = true
      window.clearInterval(intervalId)
    }
  }, [step])

  // Menunggu PIN: deteksi kalau USB dicabut → kembali ke waiting-usb.
  useEffect(() => {
    if (step !== 'enter-pin' && step !== 'create-pin') return
    let cancelled = false

    const poll = async () => {
      const list = await listUsbDrives()
      if (cancelled) return
      setDrives(list)
      if (selectedDrive && !list.some((d) => d.drive === selectedDrive)) {
        setSelectedDrive('')
        setHasToken(null)
        setPin('')
        setPinConfirm('')
        setError('USB dicabut. Colokkan kembali untuk melanjutkan.')
        setStep('waiting-usb')
      }
    }

    poll()
    const intervalId = window.setInterval(poll, DRIVE_POLL_MS)
    return () => {
      cancelled = true
      window.clearInterval(intervalId)
    }
  }, [step, selectedDrive])

  /* ── Aksi ──────────────────────────────────────────────────── */

  const start = useCallback(async () => {
    const runId = ++runIdRef.current
    setStep('idle')
    setError('')
    setSelectedDrive('')
    setHasToken(null)
    setPin('')
    setPinConfirm('')
    setLabel('')
    setChallengeData(null)

    try {
      const data = await startUsbRegister()
      if (runId !== runIdRef.current) return // user sudah keluar / start baru
      setChallengeData(data)
      setStep('waiting-usb')
    } catch (err) {
      if (runId !== runIdRef.current) return
      // Pesan server dipertahankan — mis. 409 "Anda sudah memiliki 1 dongle
      // aktif", supaya user tahu harus revoke dulu sebelum colok USB.
      setStep('error')
      setError(messageOf(err, 'Gagal memulai registrasi. Coba lagi.'))
    }
  }, [])

  /** Pilih drive secara manual (dipakai UI kalau terdeteksi lebih dari satu). */
  const chooseDrive = useCallback((drive: string) => {
    const found = drives.find((d) => d.drive === drive)
    if (!found) return
    setSelectedDrive(found.drive)
    setHasToken(found.has_token)
    setPin('')
    setPinConfirm('')
    setError('')
    setStep(found.has_token ? 'enter-pin' : 'create-pin')
  }, [drives])

  const submit = useCallback(async () => {
    if (!challengeData || !selectedDrive || !pin) return

    const runId = ++runIdRef.current
    const needsCreation = hasToken === false
    if (needsCreation) {
      if (pin.length < 4) {
        setError('PIN minimal 4 karakter.')
        return
      }
      if (pin !== pinConfirm) {
        setError('PIN dan konfirmasi PIN tidak sama.')
        return
      }
    }

    setStep('signing')
    setError('')

    try {
      // 1. Auto-provision: flashdisk belum punya token → tulis dulu.
      if (needsCreation) {
        const created = await createTokenFile(selectedDrive, userIdFromJwt(), pin)
        if (runId !== runIdRef.current) return
        if (!created) {
          setStep('error')
          setError('Fitur ini hanya tersedia di aplikasi desktop.')
          return
        }
        // Tandai drive sudah punya token supaya retry tidak menimpa lagi.
        setHasToken(true)
        setDrives((prev) =>
          prev.map((d) => (d.drive === selectedDrive ? { ...d, has_token: true } : d))
        )
      }

      // 2. Decrypt private key (juga memastikan file token terbaca & PIN benar).
      const decryptResult = await decryptPrivateKey(selectedDrive, pin)
      if (runId !== runIdRef.current) return
      if (!decryptResult) {
        const msg = errorRef.current ?? ''
        if (/not found|tidak ditemukan|Read file/i.test(msg)) {
          setSelectedDrive('')
          setHasToken(null)
          setPin('')
          setPinConfirm('')
          setError('USB dicabut. Colokkan kembali untuk melanjutkan.')
          setStep('waiting-usb')
        } else {
          setStep('error')
          setError(msg || 'Gagal mendekripsi. PIN salah?')
        }
        return
      }

      // 3. Sign challenge dengan private key dari USB.
      const privateKey = await importPrivateKey(decryptResult.private_key_jwk)
      const challengeBytes = base64urlToBytes(challengeData.challenge)
      const signature = await signChallenge(privateKey, challengeBytes)

      // 4. Kirim ke server untuk verifikasi + simpan credential.
      const result = await verifyUsbRegister(
        challengeData.challenge_id,
        bytesToBase64url(signature),
        decryptResult.public_key_spki,
        label || undefined
      )
      if (runId !== runIdRef.current) return
      if (!result) {
        setStep('error')
        setError('Verifikasi gagal di server.')
        return
      }

      setStep('done')
      setPin('')
      setPinConfirm('')
      onDoneRef.current?.()
    } catch (err) {
      if (runId !== runIdRef.current) return
      setStep('error')
      setError(messageOf(err, 'Terjadi kesalahan.'))
    }
  }, [
    challengeData,
    selectedDrive,
    hasToken,
    pin,
    pinConfirm,
    label,
    decryptPrivateKey,
    importPrivateKey,
    signChallenge,
    base64urlToBytes,
    bytesToBase64url,
    errorRef,
  ])

  const close = useCallback(() => {
    // Batalkan start/submit yang masih tertunda di jaringan.
    runIdRef.current++
    setStep('idle')
    setError('')
    setSelectedDrive('')
    setHasToken(null)
    setPin('')
    setPinConfirm('')
    setLabel('')
    setChallengeData(null)
    clearPending()
  }, [clearPending])

  return {
    // State
    step,
    error,
    drives,
    physicalDrives,
    selectedDrive,
    hasToken,
    pin,
    pinConfirm,
    label,
    isSigning: step === 'signing',
    // Setter
    setError,
    setPin,
    setPinConfirm,
    setLabel,
    // Aksi
    start,
    chooseDrive,
    submit,
    close,
  }
}
