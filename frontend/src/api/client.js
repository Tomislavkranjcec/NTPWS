/**
 * Klijent za vlastiti REST API (/api/v1).
 * - šalje kolačić sesije (isti origin) i X-CSRF-Token za zahtjeve koji mijenjaju podatke
 * - pogreške pretvara u ApiError s porukom i pogreškama po poljima
 */

let csrfToken = null

export function setCsrfToken(token) {
  csrfToken = token
}

export class ApiError extends Error {
  constructor(status, code, message, details = {}) {
    super(message)
    this.status = status
    this.code = code
    this.details = details
  }
}

async function refreshCsrf() {
  const res = await fetch('/api/v1/auth/me', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
  const json = await res.json()
  csrfToken = json?.data?.csrfToken ?? null
  return json?.data
}

export async function api(path, { method = 'GET', body, form, signal, retry = true, headers: extraHeaders } = {}) {
  const headers = { Accept: 'application/json', ...extraHeaders }
  if (method !== 'GET') {
    if (!csrfToken) await refreshCsrf()
    headers['X-CSRF-Token'] = csrfToken
  }
  let payload
  if (form) {
    payload = form // multipart – preglednik sam postavlja Content-Type s granicom
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
    payload = JSON.stringify(body)
  }

  let res
  try {
    res = await fetch('/api/v1' + path, { method, headers, body: payload, credentials: 'same-origin', signal })
  } catch (e) {
    if (e.name === 'AbortError') throw e
    throw new ApiError(0, 'NETWORK', 'Poslužitelj nije dostupan. Provjerite internetsku vezu i pokušajte ponovno.')
  }

  if (res.status === 204) return null

  let json = null
  try {
    json = await res.json()
  } catch {
    // tijelo nije JSON (npr. pogreška proxyja)
  }

  if (!res.ok) {
    const err = json?.error
    if (err?.code === 'CSRF_INVALID' && retry) {
      await refreshCsrf()
      return api(path, { method, body, form, signal, retry: false, headers: extraHeaders })
    }
    if (!err && res.status >= 500) {
      throw new ApiError(res.status, 'SERVER', 'Poslužitelj trenutno nije dostupan. Pokušajte ponovno za nekoliko trenutaka.')
    }
    throw new ApiError(res.status, err?.code ?? `HTTP_${res.status}`, err?.message ?? 'Došlo je do pogreške.', err?.details ?? {})
  }
  return json
}

/** Pretvara objekt u query string, preskače prazne vrijednosti. */
export function qs(params) {
  const s = new URLSearchParams()
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== '' && v !== false) s.set(k, v)
  })
  const str = s.toString()
  return str ? `?${str}` : ''
}
