import { afterEach, describe, expect, it, vi } from 'vitest'
import { api, ApiError } from './api'
import { formatBytes, statusTone } from './format'

afterEach(() => {
  vi.unstubAllGlobals()
  document.cookie.split('; ').forEach((item) => {
    const name = item.split('=')[0]
    if (name) document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`
  })
})

describe('formatting helpers', () => {
  it('formats byte values', () => {
    expect(formatBytes(0)).toBe('0 B')
    expect(formatBytes(2048)).toBe('2.0 KB')
    expect(formatBytes(5 * 1024 * 1024)).toBe('5.0 MB')
  })

  it('maps server statuses to visual tones', () => {
    expect(statusTone('completed')).toBe('success')
    expect(statusTone('past_due')).toBe('warning')
    expect(statusTone('failed')).toBe('danger')
  })
})

describe('api client', () => {
  it('sends the CSRF token and parses a login response', async () => {
    document.cookie = 'XSRF-TOKEN=test%20token; path=/'
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      status: 200,
      text: async () => JSON.stringify({ data: { id: 1, name: 'Asha', email: 'asha@example.test', tenants: [] } }),
    })
    vi.stubGlobal('fetch', fetchMock)

    const response = await api.login('asha@example.test', 'StrongPass123')

    expect(response.data.name).toBe('Asha')
    const [, init] = fetchMock.mock.calls[0] ?? []
    expect((init?.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('test token')
  })

  it('creates a folder configuration through the API', async () => {
    document.cookie = 'XSRF-TOKEN=test%20token; path=/'
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      status: 201,
      text: async () => JSON.stringify({ data: { uuid: 'folder-1', name: 'Docs', mode: 'backup' } }),
    })
    vi.stubGlobal('fetch', fetchMock)

    const response = await api.createFolder({ name: 'Docs', path: 'C:\\Docs', mode: 'backup' })

    expect(response.data.uuid).toBe('folder-1')
    const [url, init] = fetchMock.mock.calls[0] ?? []
    expect(String(url)).toContain('/api/v1/folders')
    expect(init?.method).toBe('POST')
  })

  it('throws ApiError with the server code', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
      ok: false,
      status: 422,
      text: async () => JSON.stringify({ code: 'validation_failed', detail: 'Invalid input.' }),
    }))

    await expect(api.checkout({ plan_code: 'starter', provider: 'razorpay', intent: 'new' }))
      .rejects.toMatchObject({ status: 422, code: 'validation_failed', message: 'Invalid input.' } satisfies Partial<ApiError>)
  })
})
