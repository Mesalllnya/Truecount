import { useState, useEffect } from 'react';
import { Link, useNavigate, useLocation } from 'react-router-dom';
import { useWebAuthnRegister } from '../hooks/useWebAuthn';
import { useUsbRegisterFlow } from '../hooks/useUsbRegisterFlow';
import { useAuth } from '../hooks/useAuthSession';
import navLogoLight from '/logo/TrueCount_navLogo_lightmode.svg';
import './AuthPage.css';

/* ── Ikon SVG ───────────────────────────────────────────────── */
function FingerprintIcon() {
  return (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M4 16v-2a4 4 0 0 1 4-4h1v-4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v4h1a4 4 0 0 1 4 4v2" />
      <path d="M8 8c0-1.5.5-3 2-3s2 1.5 2 3" />
      <path d="M12 12v8" />
    </svg>
  );
}

function KeyIcon() {
  return (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <circle cx="7.5" cy="15.5" r="3.5" />
      <path d="M10.5 12.5 20 3M17 6l3 3M14 9l3 3" />
    </svg>
  );
}

function ShieldIcon() {
  return (
    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
    </svg>
  );
}

function CheckIcon() {
  return (
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <polyline points="20 6 9 17 4 12" />
    </svg>
  );
}

function AlertIcon() {
  return (
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <circle cx="12" cy="12" r="10" />
      <line x1="12" y1="8" x2="12" y2="12" />
      <line x1="12" y1="16" x2="12.01" y2="16" />
    </svg>
  );
}

function CameraIcon() {
  return (
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z" />
      <circle cx="12" cy="13" r="4" />
    </svg>
  );
}

function ChevronRightIcon() {
  return (
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M5 12h14M12 5l7 7-7 7" />
    </svg>
  );
}

function LoaderIcon() {
  return (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
      <circle cx="12" cy="12" r="10" strokeOpacity="0.25" />
      <path d="M12 2a10 10 0 0 1 10 10" strokeLinecap="round">
        <animateTransform attributeName="transform" type="rotate" dur="1s" from="0 12 12" to="360 12 12" repeatCount="indefinite" />
      </path>
    </svg>
  );
}

export default function SecuritySetupPage() {
  const navigate = useNavigate();
  const location = useLocation();
  const returnTo = location.state?.returnTo || '/dasbor';
  const { user } = useAuth();
  // Kebijakan: dongle hanya untuk role admin — non-admin hanya melihat Windows Hello.
  const dongleAllowed = user?.role === 'admin';

  // ── State ─────────────────────────────────────────────────────
  const [activeStep, setActiveStep] = useState<'choose' | 'webauthn' | 'dongle' | 'complete'>('choose');
  const [webauthnName, setWebauthnName] = useState('');
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const [isLoading, setIsLoading] = useState(false);

  // ── WebAuthn Register Hook ───────────────────────────────────
  const {
    isLoading: webauthnLoading,
    error: webauthnError,
    register: registerWebAuthn,
    clearError: clearWebAuthnError,
  } = useWebAuthnRegister();

  // ── USB Register Flow (auto-provision) ───────────────────────
  // Deteksi drive, pembuatan token untuk flashdisk kosong, signing, dan
  // submit ke server semuanya ditangani hook ini. onDone dipanggil dari
  // dalam event handler submit, jadi aman untuk setState + timer.
  const usbRegister = useUsbRegisterFlow({
    onDone: () => {
      setSuccess('Dongle keamanan berhasil dikonfigurasi!');
      window.setTimeout(() => setStep('complete'), 1500);
    },
  });

  // ── Kamera TIDAK diaktifkan di halaman ini ───────────────────
  // Sesuai kebijakan: kamera hanya boleh nyala di halaman Masuk (/masuk).
  // Registrasi Windows Hello tidak memerlukan stream kamera — verifikasi
  // biometrik ditangani langsung oleh Windows Hello (WebAuthn).

  // ── Mulai/hentikan flow dongle mengikut langkah aktif ────────
  useEffect(() => {
    if (activeStep === 'dongle' && usbRegister.step === 'idle') {
      usbRegister.start();
    }
    if (activeStep !== 'dongle' && usbRegister.step !== 'idle') {
      usbRegister.close();
    }
    // usbRegister.start/close stabil (useCallback) — bergantung pada seluruh
    // objek usbRegister justru akan memicu loop, jadi sengaja tidak dimasukkan.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [activeStep]);

  // ── Handlers ──────────────────────────────────────────────────
  function handleBack() {
    if (activeStep === 'choose') {
      navigate(-1);
    } else if (activeStep === 'webauthn') {
      setActiveStep('choose');
      setError('');
      clearWebAuthnError();
    } else if (activeStep === 'dongle') {
      setActiveStep('choose');
      usbRegister.close();
      setError('');
    }
  }

  function setStep(step: typeof activeStep) {
    setActiveStep(step);
    setError('');
    setSuccess('');
    clearWebAuthnError();
  }

  // ── WebAuthn Registration ────────────────────────────────────
  const handleWebAuthnRegister = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!webauthnName.trim()) {
      setError('Masukkan nama untuk Windows Hello (misal: "Laptop Kantor")');
      return;
    }

    setIsLoading(true);
    setError('');
    try {
      const result = await registerWebAuthn(webauthnName.trim());
      if (result) {
        setSuccess('Windows Hello berhasil dikonfigurasi!');
        setTimeout(() => setStep('complete'), 1500);
      } else {
        setError(webauthnError || 'Registrasi Windows Hello gagal');
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Terjadi kesalahan');
    } finally {
      setIsLoading(false);
    }
  };

  // ── Dongle Registration ──────────────────────────────────────
  // Alur (deteksi drive → buat token bila kosong → sign → submit) ditangani
  // usbRegister. Di sini hanya memetakan hasilnya ke pesan/redirectTo halaman.
  const handleDongleDrivePick = (drive: string) => {
    usbRegister.chooseDrive(drive);
  };

  const handleDongleSubmit = async () => {
    setError('');
    await usbRegister.submit();
  };

  // ── Complete & Navigate ──────────────────────────────────────
  const handleComplete = () => {
    navigate(returnTo, { replace: true });
  };

  // ── Render ────────────────────────────────────────────────────
  const loadingAny = isLoading || webauthnLoading || usbRegister.isSigning;

  return (
    <div className="auth-shell">
      <div className="auth-brand">
        <button
          type="button"
          className="back-btn"
          onClick={handleBack}
          aria-label="Kembali"
          title="Kembali"
          disabled={activeStep !== 'choose' && loadingAny}
        >
          <svg width="15" height="15" viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <path d="M10 3.5 5.5 8 10 12.5" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" />
          </svg>
        </button>
        <Link to="/" className="nav-brand" aria-label="TrueCount - Beranda">
          <img src={navLogoLight} alt="TrueCount" className="nav-logo" />
        </Link>
      </div>

      <div className="auth-card">
        {/* ── Header ──────────────────────────────────────────── */}
        <div className="auth-header">
          <div className="setup-icon" aria-hidden="true">
            <ShieldIcon />
          </div>
          <h1>{activeStep === 'complete' ? 'Siap Digunakan' : 'Atur Keamanan Akun'}</h1>
          <p>
            {activeStep === 'choose'
              ? 'Pilih metode keamanan untuk melindungi akun Anda. Minimal satu wajib dikonfigurasi.'
              : activeStep === 'complete'
              ? 'Keamanan akun Anda sudah dikonfigurasi. Anda dapat mengakses TrueCount.'
              : 'Ikuti langkah-langkah di bawah untuk menyelesaikan pengaturan.'}
          </p>
        </div>

        {/* ── Messages ────────────────────────────────────────── */}
        {error && (
          <p className="field-error" role="alert"><AlertIcon />{error}</p>
        )}
        {success && (
          <p className="auth-success" role="status"><CheckIcon />{success}</p>
        )}

        {/* ── Camera Notice (informatif — kamera TIDAK dinyalakan di sini) ── */}
        {(activeStep === 'choose' || activeStep === 'webauthn') && (
          <div 
            className="camera-notice camera-notice--success"
            role="status"
          >
            <CameraIcon />
            <span>
              <strong>Kamera hanya aktif di halaman Masuk.</strong> Pendaftaran
              Windows Hello tidak menyalakan kamera — verifikasi wajah/sidik jari
              ditangani langsung oleh Windows Hello.
            </span>
          </div>
        )}

        {/* ── Step: Choose Method ─────────────────────────────── */}
        {activeStep === 'choose' && (
          <div className="setup-methods" role="radiogroup" aria-label="Pilih metode keamanan">
            <button
              type="button"
              className="setup-method-btn"
              onClick={() => setStep('webauthn')}
              disabled={loadingAny}
            >
              <span className="setup-method-icon"><FingerprintIcon /></span>
              <div className="setup-method-info">
                <span className="setup-method-label">Windows Hello</span>
                <span className="setup-method-desc">Sidik jari, wajah, atau PIN Windows</span>
              </div>
              <ChevronRightIcon />
              <span className="setup-method-require">Wajib: Kamera</span>
            </button>

            {dongleAllowed && (
            <button
              type="button"
              className="setup-method-btn"
              onClick={() => setStep('dongle')}
              disabled={loadingAny}
            >
              <span className="setup-method-icon"><KeyIcon /></span>
              <div className="setup-method-info">
                <span className="setup-method-label">Dongle Keamanan</span>
                <span className="setup-method-desc">USB token fisik (TrueCount Token, khusus admin)</span>
              </div>
              <ChevronRightIcon />
              <span className="setup-method-require">Wajib: Aplikasi Desktop</span>
            </button>
            )}

            <p className="setup-note">
              <AlertIcon /> Anda harus mengkonfigurasi <strong>minimal satu</strong> metode untuk masuk ke TrueCount.
            </p>
          </div>
        )}

        {/* ── Step: Windows Hello ─────────────────────────────── */}
        {activeStep === 'webauthn' && (
          <form onSubmit={handleWebAuthnRegister} noValidate>
            <div className="field">
              <label htmlFor="webauthn-name">Nama perangkat</label>
              <input
                id="webauthn-name"
                name="webauthn-name"
                type="text"
                autoComplete="off"
                placeholder="Contoh: Laptop Kantor, PC Rumah"
                value={webauthnName}
                onChange={e => { setWebauthnName(e.target.value); setError(''); }}
                required
                disabled={loadingAny}
              />
            </div>

            {webauthnError && <p className="field-error" role="alert"><AlertIcon />{webauthnError}</p>}

            <div className="webauthn-requirements">
              <h4>Persyaratan:</h4>
              <ul>
                <li><CheckIcon /> Windows 10/11 dengan Windows Hello sudah dikonfigurasi</li>
                <li><CheckIcon /> Kamera berfungsi untuk verifikasi wajah</li>
                <li><CheckIcon /> Atau sensor sidik jari / PIN Windows</li>
                <li><CheckIcon /> Browser mendukung WebAuthn (Chrome, Edge, Firefox terbaru)</li>
              </ul>
            </div>

            <button
              type="submit"
              className="btn-submit btn-submit--webauthn"
              disabled={loadingAny || !webauthnName.trim()}
            >
              {loadingAny ? (
                <span className="btn-loading"><LoaderIcon />Mendaftarkan…</span>
              ) : (
                <>
                  <FingerprintIcon className="btn-submit-icon" />
                  Daftarkan Windows Hello
                </>
              )}
            </button>
          </form>
        )}

        {/* ── Step: Dongle (hanya admin) ───────────────────────── */}
        {dongleAllowed && activeStep === 'dongle' && (
          <div className="dongle-setup">
            {(usbRegister.step === 'idle' || usbRegister.step === 'waiting-usb') && (
              <div className="dongle-drive-select">
                <h3>{usbRegister.physicalDrives.length > 0 ? 'USB Terdeteksi' : 'Colokkan Dongle'}</h3>
                <p>
                  Colokkan dongle TrueCount ke port USB. Sistem mendeteksi otomatis
                  dalam ±2 detik — flashdisk kosong akan dibuatkan token di langkah berikutnya.
                </p>

                {usbRegister.physicalDrives.length === 0 ? (
                  <div className="dongle-no-drives">
                    <KeyIcon className="dongle-waiting-icon" />
                    <p>Menunggu drive USB…</p>
                    <span className="dongle-hint">Colokkan dongle dan tunggu beberapa detik…</span>
                  </div>
                ) : usbRegister.physicalDrives.length > 1 ? (
                  <>
                    <p className="dongle-hint">Lebih dari satu flashdisk terdeteksi — pilih yang akan dipakai:</p>
                    <div className="drive-list" role="listbox" aria-label="Drive USB tersedia">
                      {usbRegister.physicalDrives.map((drive) => (
                        <button
                          key={drive.drive}
                          type="button"
                          className={`drive-option ${drive.has_token ? 'drive-option--has-token' : ''}`}
                          onClick={() => handleDongleDrivePick(drive.drive)}
                          disabled={loadingAny}
                          role="option"
                          aria-selected={usbRegister.selectedDrive === drive.drive}
                        >
                          <span className="drive-letter">{drive.drive}</span>
                          <span className="drive-desc">
                            {drive.has_token ? (
                              <>
                                <CheckIcon className="drive-check-icon" /> Token terdeteksi
                              </>
                            ) : 'Kosong — akan dibuatkan token'}
                          </span>
                          <ChevronRightIcon />
                        </button>
                      ))}
                    </div>
                  </>
                ) : (
                  <div className="dongle-no-drives">
                    <KeyIcon className="dongle-waiting-icon" />
                    <p>Sedang membuka {usbRegister.physicalDrives[0].drive}…</p>
                  </div>
                )}

                {usbRegister.error && <p className="field-error" role="alert"><AlertIcon />{usbRegister.error}</p>}
              </div>
            )}

            {(usbRegister.step === 'enter-pin' || usbRegister.step === 'create-pin' || usbRegister.step === 'signing') && (
              <form onSubmit={e => { e.preventDefault(); handleDongleSubmit(); }} noValidate>
                <div className="field">
                  <label htmlFor="dongle-drive-input">Drive USB</label>
                  <input
                    id="dongle-drive-input"
                    type="text"
                    value={usbRegister.selectedDrive || 'Belum dipilih'}
                    readOnly
                    disabled
                  />
                  <p className="dongle-hint">
                    {usbRegister.hasToken
                      ? 'Flashdisk sudah berisi token — masukkan PIN yang sudah ada.'
                      : 'Flashdisk kosong — token baru akan dibuat lalu langsung didaftarkan.'}
                  </p>
                </div>

                <div className="field">
                  <label htmlFor="dongle-pin">{usbRegister.hasToken ? 'PIN Dongle' : 'Buat PIN Dongle'}</label>
                  <input
                    id="dongle-pin"
                    name="dongle-pin"
                    type="password"
                    autoComplete="new-password"
                    placeholder="Minimal 4 karakter"
                    value={usbRegister.pin}
                    onChange={e => { usbRegister.setPin(e.target.value); usbRegister.setError(''); }}
                    required
                    minLength={4}
                    disabled={loadingAny}
                  />
                </div>

                {!usbRegister.hasToken && (
                  <div className="field">
                    <label htmlFor="dongle-confirm-pin">Konfirmasi PIN</label>
                    <input
                      id="dongle-confirm-pin"
                      name="dongle-confirm-pin"
                      type="password"
                      autoComplete="new-password"
                      placeholder="Ulangi PIN"
                      value={usbRegister.pinConfirm}
                      onChange={e => { usbRegister.setPinConfirm(e.target.value); usbRegister.setError(''); }}
                      required
                      disabled={loadingAny}
                    />
                    <p className="dongle-hint">
                      Simpan PIN ini — tanpa PIN, file token di flashdisk tidak bisa dipakai.
                    </p>
                  </div>
                )}

                <div className="field">
                  <label htmlFor="dongle-label">Label (opsional)</label>
                  <input
                    id="dongle-label"
                    name="dongle-label"
                    type="text"
                    placeholder="contoh: Dongle Kantor"
                    value={usbRegister.label}
                    onChange={e => usbRegister.setLabel(e.target.value)}
                    disabled={loadingAny}
                  />
                </div>

                {(error || usbRegister.error) && (
                  <p className="field-error" role="alert"><AlertIcon />{error || usbRegister.error}</p>
                )}

                <button
                  type="submit"
                  className="btn-submit btn-submit--dongle"
                  disabled={loadingAny || !usbRegister.pin}
                >
                  {usbRegister.isSigning ? (
                    <span className="btn-loading"><LoaderIcon />Mendaftarkan Dongle…</span>
                  ) : (
                    <>
                      <KeyIcon />
                      {usbRegister.hasToken ? 'Daftarkan Dongle' : 'Buat & Daftarkan Dongle'}
                    </>
                  )}
                </button>
              </form>
            )}

            {usbRegister.step === 'done' && (
              <div className="setup-complete">
                <div className="complete-icon"><CheckIcon /></div>
                <h3>Dongle Berhasil Didaftarkan</h3>
                <p>Dongle keamanan Anda siap digunakan untuk masuk ke TrueCount.</p>
              </div>
            )}

            {usbRegister.step === 'error' && (
              <>
                <p className="field-error" role="alert"><AlertIcon />{usbRegister.error || 'Registrasi dongle gagal.'}</p>
                <button
                  type="button"
                  className="btn-submit btn-submit--secondary"
                  onClick={() => usbRegister.start()}
                  disabled={loadingAny}
                >
                  Coba Lagi
                </button>
              </>
            )}
          </div>
        )}

        {/* ── Step: Complete ──────────────────────────────────── */}
        {activeStep === 'complete' && (
          <div className="setup-complete">
            <div className="complete-icon"><CheckIcon /></div>
            <h3>Pengaturan Keamanan Selesai</h3>
            <p>Akun Anda sekarang dilindungi. Anda dapat masuk menggunakan metode yang dipilih.</p>
            <button
              type="button"
              className="btn-submit"
              onClick={handleComplete}
              disabled={loadingAny}
            >
              Lanjutkan ke Dasbor
            </button>
          </div>
        )}

        <p className="auth-footer-text">
          Butuh bantuan?{' '}
          <Link to="/tentang" style={{ color: 'var(--red)', textDecoration: 'underline' }}>Hubungi Panitia</Link>
        </p>
      </div>

      <div className="auth-mosaic" aria-hidden="true" />
    </div>
  );
}