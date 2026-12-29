// Thin fetch wrapper for the Laravel API. Sends the session cookie on every request.

export class ApiError extends Error {
  status: number
  // Laravel returns 422 as { message, errors: { field: [msg] } }.
  errors: Record<string, string[]>

  constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
    super(message)
    this.status = status
    this.errors = errors
  }
}

let unauthorizedHandler: (() => void) | null = null

// AuthProvider registers a callback that clears the session. Returns an unregister function.
export function setUnauthorizedHandler(handler: (() => void) | null): () => void {
  unauthorizedHandler = handler
  return () => {
    if (unauthorizedHandler === handler) unauthorizedHandler = null
  }
}

function readCookie(name: string): string | null {
  const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`))
  return match ? decodeURIComponent(match[1]) : null
}

// Sanctum sets the XSRF-TOKEN cookie; Laravel checks it against the X-XSRF-TOKEN header.
// Exported for api/directories.ts, whose uploads use XMLHttpRequest to report progress.
export async function csrfToken(): Promise<string> {
  if (!readCookie('XSRF-TOKEN')) {
    await fetch('/sanctum/csrf-cookie', { credentials: 'include', headers: { Accept: 'application/json' } })
  }
  return readCookie('XSRF-TOKEN') ?? ''
}

async function request<T>(path: string, init: RequestInit = {}): Promise<T> {
  const method = init.method ?? 'GET'
  const unsafe = method !== 'GET' && method !== 'HEAD'

  const res = await fetch(`/api${path}`, {
    ...init,
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      // FormData needs the browser to set the multipart boundary, so no Content-Type here.
      ...(init.body && !(init.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
      ...(unsafe ? { 'X-XSRF-TOKEN': await csrfToken() } : {}),
      ...init.headers,
    },
  })

  if (res.status === 204) return undefined as T

  const body = await res.json().catch(() => ({}))
  if (!res.ok) {
    // An expired session on any call except login (where 401 means bad credentials) ends the session.
    if (res.status === 401 && path !== '/login') unauthorizedHandler?.()
    throw new ApiError(res.status, body.message ?? res.statusText, body.errors ?? {})
  }
  return body as T
}

const withBody = (method: string, data?: unknown): RequestInit => ({
  method,
  body: data === undefined ? undefined : data instanceof FormData ? data : JSON.stringify(data),
})

// "?a=1&b=2" from a params object, skipping empty values. Empty string when nothing is set.
export function queryString(params: object): string {
  const q = new URLSearchParams()
  for (const [k, v] of Object.entries(params)) {
    if (v === undefined || v === null || v === '' || v === false) continue
    q.set(k, v === true ? '1' : String(v))
  }
  const s = q.toString()
  return s ? `?${s}` : ''
}

export const api = {
  get: <T>(path: string) => request<T>(path),
  post: <T>(path: string, data?: unknown) => request<T>(path, withBody('POST', data)),
  put: <T>(path: string, data?: unknown) => request<T>(path, withBody('PUT', data)),
  patch: <T>(path: string, data?: unknown) => request<T>(path, withBody('PATCH', data)),
  // Resolves to undefined on 204.
  delete: <T = void>(path: string) => request<T>(path, { method: 'DELETE' }),
}
