
import { useCallback, useEffect, useState } from 'react'
import { apiUrl } from '../lib/appConfig'
import { useAuth } from '../hooks/useAuthSession'

const ALGORITHM_LABELS = {
  aes256gcm: 'AES-256-GCM',
  chacha20: 'ChaCha20-Poly1305',
  vigenere: 'Vigenère Cipher',
}

async function readJson(response) {
  const text = await response.text()

  try {
    return text ? JSON.parse(text) : {}
  } catch {
    throw new Error('Respons server tidak valid.')
  }
}

export default function TextMessagesPanel() {
  const { token } = useAuth()

  const [message, setMessage] = useState('')
  const [algorithm, setAlgorithm] = useState('aes256gcm')
  const [vigenereKey, setVigenereKey] = useState('')
  const [decryptKey, setDecryptKey] = useState('')
  const [messageId, setMessageId] = useState('')
  const [encryptedCiphertext, setEncryptedCiphertext] = useState('')
  const [decryptCiphertext, setDecryptCiphertext] = useState('')
  const [plaintext, setPlaintext] = useState('')
  const [decryptedMeta, setDecryptedMeta] = useState(null)
  const [savedPath, setSavedPath] = useState('')
  const [recordedMessages, setRecordedMessages] = useState([])
  const [listLoading, setListLoading] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')

  const loadRecordedMessages = useCallback(async () => {
    if (!token) return
    setListLoading(true)
    try {
      const response = await fetch(apiUrl('/encrypted-messages'), {
        headers: {
          Authorization: `Bearer ${token}`,
        },
      })
      const data = await readJson(response)
      if (response.ok && Array.isArray(data.messages)) {
        setRecordedMessages(data.messages)
      }
    } catch {
      // Abaikan error load riwayat agar form utama tetap bisa dipakai.
    } finally {
      setListLoading(false)
    }
  }, [token])

  useEffect(() => {
    loadRecordedMessages()
  }, [loadRecordedMessages])

  async function handleEncrypt(e) {
    e.preventDefault()
    setError('')
    setSuccess('')
    setPlaintext('')
    setSavedPath('')

    if (!message.trim()) {
      setError('Pesan tidak boleh kosong.')
      return
    }

    if (
      algorithm === 'vigenere' &&
      !/^[a-zA-Z]+$/.test(vigenereKey)
    ) {
      setError('Key Vigenère wajib berisi huruf A-Z tanpa spasi atau angka.')
      return
    }

    setLoading(true)

    try {
      const response = await fetch(apiUrl('/encrypted-messages'), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Authorization: `Bearer ${token}`,
        },
        body: JSON.stringify({
          message,
          algorithm,
          vigenere_key: algorithm === 'vigenere' ? vigenereKey : '',
        }),
      })

      const data = await readJson(response)

      if (!response.ok) {
        throw new Error(data.error || 'Gagal mengenkripsi pesan.')
      }

      const id = data.data?.id
      const ciphertext = data.data?.ciphertext ?? ''

      if (!id || !ciphertext) {
        throw new Error('Data hasil enkripsi tidak lengkap pada respons.')
      }

      setMessageId(String(id))
      setEncryptedCiphertext(ciphertext)
      setDecryptCiphertext(ciphertext)
      setDecryptKey('')

      setSuccess(
        `Pesan berhasil dienkripsi menggunakan ${ALGORITHM_LABELS[algorithm]}.`
      )

      setMessage('')
      loadRecordedMessages()
    } catch (err) {
      setError(err.message || 'Terjadi kesalahan.')
    } finally {
      setLoading(false)
    }
  }

  async function handleDecrypt(e) {
    e.preventDefault()
    setError('')
    setSuccess('')
    setPlaintext('')
    setDecryptedMeta(null)
    setSavedPath('')

    const trimmedCiphertext = decryptCiphertext.trim()

    if (!trimmedCiphertext) {
      setError('Masukkan ciphertext hasil enkripsi terlebih dahulu.')
      return
    }

    if (decryptKey && !/^[a-zA-Z]+$/.test(decryptKey)) {
      setError('Key Vigenère hanya boleh berisi huruf A-Z.')
      return
    }

    setLoading(true)

    try {
      const response = await fetch(
        apiUrl('/encrypted-messages/decrypt'),
        {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            Authorization: `Bearer ${token}`,
          },
          body: JSON.stringify({
            ciphertext: trimmedCiphertext,
            vigenere_key: decryptKey,
          }),
        }
      )

      const data = await readJson(response)

      if (!response.ok) {
        throw new Error(data.error || 'Gagal mendekripsi pesan.')
      }

      setPlaintext(data.data?.plaintext ?? '')
      setDecryptedMeta({
        id: data.data?.id,
        algorithm: data.data?.algorithm,
      })
      setSavedPath(data.data?.relative_path ?? '')
      setSuccess('Pesan berhasil didekripsi dan disimpan ke folder arsip.')
      loadRecordedMessages()
    } catch (err) {
      setError(err.message || 'Terjadi kesalahan.')
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="text-messages-panel">
      {error && (
        <div className="encrypted-alert error" role="alert">
          {error}
        </div>
      )}

      {success && (
        <div className="encrypted-alert success" role="status">
          {success}
        </div>
      )}

      <section className="encrypted-card">
        <div className="encrypted-card-heading">
          <h2>Enkripsi Pesan</h2>
          <p>Pesan akan dienkripsi sebelum disimpan ke database.</p>
        </div>

        <form onSubmit={handleEncrypt}>
          <label htmlFor="message-algorithm">Algoritma enkripsi</label>

          <select
            id="message-algorithm"
            value={algorithm}
            onChange={e => setAlgorithm(e.target.value)}
            disabled={loading}
          >
            <option value="aes256gcm">AES-256-GCM</option>
            <option value="chacha20">ChaCha20-Poly1305</option>
            <option value="vigenere">Vigenère Cipher</option>
          </select>

          {algorithm === 'vigenere' && (
            <>
              <label htmlFor="vigenere-key">Key Vigenère</label>

              <input
                id="vigenere-key"
                type="password"
                value={vigenereKey}
                onChange={e => setVigenereKey(e.target.value)}
                placeholder="Masukkan key, contoh: KUNCI"
                autoComplete="off"
                required
                disabled={loading}
              />

              <small>
                Gunakan huruf A-Z saja. Simpan key ini karena diperlukan
                untuk dekripsi.
              </small>
            </>
          )}

          <label htmlFor="message-content">Isi pesan</label>

          <textarea
            id="message-content"
            value={message}
            onChange={e => setMessage(e.target.value)}
            placeholder="Tulis pesan rahasia di sini..."
            rows={5}
            required
            disabled={loading}
          />

          <button
            className="encrypted-button"
            type="submit"
            disabled={loading}
          >
            {loading ? 'Memproses...' : 'Enkripsi & Simpan'}
          </button>
        </form>

        {messageId && encryptedCiphertext && (
          <div className="encrypted-result">
            <strong>Pesan berhasil disimpan!</strong>
            <p>ID pesan: <code>#{messageId}</code></p>
            <p className="encrypted-cipher-label">Hasil enkripsi (Ciphertext):</p>
            <code className="encrypted-cipher-box">{encryptedCiphertext}</code>

            <button
              type="button"
              className="encrypted-secondary-button"
              onClick={() => {
                setDecryptCiphertext(encryptedCiphertext)
                setDecryptKey('')
                setPlaintext('')
                setDecryptedMeta(null)
                setSavedPath('')
              }}
            >
              Gunakan Ciphertext untuk Dekripsi
            </button>
          </div>
        )}
      </section>

      <section className="encrypted-card">
        <div className="encrypted-card-heading">
          <h2>Dekripsi Pesan</h2>
          <p>
            Masukkan ciphertext hasil enkripsi dari database. Jika menggunakan
            Vigenère, masukkan juga key-nya.
          </p>
        </div>

        <form onSubmit={handleDecrypt}>
          <label htmlFor="decrypt-ciphertext">Ciphertext</label>

          <textarea
            id="decrypt-ciphertext"
            value={decryptCiphertext}
            onChange={e => setDecryptCiphertext(e.target.value)}
            placeholder="Tempel ciphertext hasil enkripsi dari database..."
            rows={4}
            required
            disabled={loading}
          />

          <label htmlFor="decrypt-key">
            Key Vigenère (jika diperlukan)
          </label>

          <input
            id="decrypt-key"
            type="password"
            value={decryptKey}
            onChange={e => setDecryptKey(e.target.value)}
            placeholder="Masukkan key untuk pesan Vigenère"
            autoComplete="off"
            disabled={loading}
          />

          <small>
            Kosongkan jika pesan menggunakan AES-256-GCM
            atau ChaCha20-Poly1305.
          </small>

          <button
            className="encrypted-button"
            type="submit"
            disabled={loading}
          >
            {loading ? 'Memproses...' : 'Dekripsi Pesan'}
          </button>
        </form>

        {plaintext !== '' && (
          <div className="encrypted-plaintext">
            <strong>
              Plaintext hasil dekripsi
              {decryptedMeta?.id
                ? ` (ID #${decryptedMeta.id} · ${ALGORITHM_LABELS[decryptedMeta.algorithm] || decryptedMeta.algorithm})`
                : ''}
            </strong>
            <p>{plaintext}</p>
            {savedPath && (
              <small className="encrypted-archive-path">
                Tersimpan di folder arsip: <code>{savedPath}</code>
              </small>
            )}
          </div>
        )}
      </section>

      <section className="encrypted-card">
        <div className="encrypted-card-heading encrypted-card-heading--row">
          <div>
            <h2>Daftar Hasil Enkripsi Terdata</h2>
            <p>
              Ciphertext yang tersimpan di database dapat disalin atau langsung
              digunakan ulang untuk dekripsi.
            </p>
          </div>
          <button
            type="button"
            className="encrypted-secondary-button"
            onClick={loadRecordedMessages}
            disabled={listLoading || loading}
          >
            {listLoading ? 'Memuat...' : 'Muat Ulang'}
          </button>
        </div>

        {recordedMessages.length === 0 ? (
          <p className="encrypted-note">
            {listLoading
              ? 'Memuat daftar hasil enkripsi...'
              : 'Belum ada hasil enkripsi terdata di database.'}
          </p>
        ) : (
          <ul className="encrypted-history-list">
            {recordedMessages.map(item => (
              <li key={item.id} className="encrypted-history-item">
                <div className="encrypted-history-meta">
                  <strong>
                    ID #{item.id} ·{' '}
                    {ALGORITHM_LABELS[item.algorithm] || item.algorithm}
                    {item.username ? ` · ${item.username}` : ''}
                  </strong>
                  <code className="encrypted-cipher-box encrypted-cipher-box--compact">
                    {item.ciphertext}
                  </code>
                  <span>
                    {item.has_decrypted_file
                      ? `Arsip tersimpan (${item.decrypted_relative_path})`
                      : item.last_decrypted_at
                        ? 'Terdata di database (klik Dekripsi untuk simpan ulang ke folder lokal)'
                        : 'Belum pernah didekripsi'}
                  </span>
                </div>
                <button
                  type="button"
                  className="encrypted-secondary-button"
                  onClick={() => {
                    setDecryptCiphertext(item.ciphertext || '')
                    setDecryptKey('')
                    setPlaintext('')
                    setDecryptedMeta(null)
                    setSavedPath('')
                    setError('')
                  }}
                >
                  Gunakan Ciphertext
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>

      <p className="encrypted-note">
        Untuk dekripsi, masukkan ciphertext hasil enkripsi dari database (dan
        key Vigenère jika pesan menggunakan Vigenère).
      </p>
    </div>
  )
}
