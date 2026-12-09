// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { getAttachmentUrl, leavesApi, type LeaveInput } from './leaves'

const input: LeaveInput = { type: 'Medical', period: 'Full', from: '2026-03-02', to: '2026-03-03', reason: null }
const fetchMock = vi.fn()

// The outgoing request for the API call (the XSRF cookie is preset, so no csrf-cookie fetch).
const sent = () => {
  const [url, init] = fetchMock.mock.calls.at(-1) as [string, RequestInit]
  return { url, init, headers: init.headers as Record<string, string> }
}

describe('leavesApi bodies', () => {
  beforeEach(() => {
    document.cookie = 'XSRF-TOKEN=token'
    fetchMock.mockResolvedValue(new Response(JSON.stringify({ data: { id: 1 } }), { status: 200 }))
    vi.stubGlobal('fetch', fetchMock)
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    fetchMock.mockReset()
  })

  it('sends JSON without an attachment key when no file is picked', async () => {
    await leavesApi.update(1, { ...input, attachment: null })
    const { url, init, headers } = sent()
    expect(url).toBe('/api/v1/leaves/1')
    expect(init.method).toBe('PATCH')
    expect(headers['Content-Type']).toBe('application/json')
    expect(JSON.parse(String(init.body))).not.toHaveProperty('attachment')
  })

  it('sends multipart POST with _method=PATCH when updating with a file', async () => {
    const file = new File(['x'], 'mc.pdf', { type: 'application/pdf' })
    await leavesApi.update(1, { ...input, attachment: file })
    const { url, init, headers } = sent()
    expect(url).toBe('/api/v1/leaves/1')
    expect(init.method).toBe('POST')
    expect(headers['Content-Type']).toBeUndefined()
    expect(headers['X-XSRF-TOKEN']).toBe('token')
    const form = init.body as FormData
    expect(form.get('_method')).toBe('PATCH')
    expect((form.get('attachment') as File).name).toBe('mc.pdf')
    expect(form.get('reason')).toBe('')
  })

  it('creates with multipart but no _method override', async () => {
    const file = new File(['x'], 'mc.pdf', { type: 'application/pdf' })
    await leavesApi.create({ ...input, attachment: file })
    const { init } = sent()
    expect(init.method).toBe('POST')
    expect((init.body as FormData).has('_method')).toBe(false)
  })

  it('builds the attachment download URL', () => {
    expect(getAttachmentUrl(7)).toBe('/api/v1/leaves/7/attachment')
  })
})
