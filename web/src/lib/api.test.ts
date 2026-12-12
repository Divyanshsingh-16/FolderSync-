import { afterEach, describe, expect, it, vi } from 'vitest'
import { api, ApiError } from './api'
import { formatBytes, statusTone } from './format'

afterEach(() => {
  vi.unstubAllGlobals()
  vi.unstubAllEnvs()
  vi.resetModules()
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

  it('reads the current user from the auth/me response shape', async () => {
    document.cookie = 'XSRF-TOKEN=test%20token; path=/'
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      status: 200,
      text: async () => JSON.stringify({
        user: { id: 7, name: 'Asha', email: 'asha@example.test', tenants: [] },
        active_tenant: { uuid: 'tenant-1', name: 'Asha Traders' },
      }),
    })
    vi.stubGlobal('fetch', fetchMock)

    const response = await api.me()

    expect(response.data.name).toBe('Asha')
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

  it('lists snapshot files and sends file-scoped restore payloads', async () => {
    document.cookie = 'XSRF-TOKEN=test%20token; path=/'
    const fetchMock = vi.fn()
      .mockResolvedValueOnce({
        ok: true,
        status: 200,
        text: async () => JSON.stringify({ data: [{ id: 7, path: 'company/ledger.dat', chunks: [] }] }),
      })
      .mockResolvedValueOnce({
        ok: true,
        status: 201,
        text: async () => JSON.stringify({ data: { uuid: 'restore-1', status: 'pending' } }),
      })
    vi.stubGlobal('fetch', fetchMock)

    const files = await api.snapshotFiles('snap-1')
    await api.createRestore({
      snapshot_uuid: 'snap-1',
      mode: 'alternate',
      target_path: 'C:\\Restore',
      file_ids: [7],
      tally_closed_attested: false,
      warn_acknowledged: true,
    })

    expect(String(fetchMock.mock.calls[0]?.[0])).toContain('/api/v1/snapshots/snap-1/files')
    expect(files.data[0].path).toBe('company/ledger.dat')
    expect(String(fetchMock.mock.calls[1]?.[0])).toContain('/api/v1/tally/restores')
    expect(fetchMock.mock.calls[1]?.[1]?.body).toContain('"file_ids":[7]')
  })

  it('posts conflict resolutions with the expected values', async () => {
    document.cookie = 'XSRF-TOKEN=test%20token; path=/'
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      status: 200,
      text: async () => JSON.stringify({ data: { uuid: 'conflict-1', resolution: 'keep_local' } }),
    })
    vi.stubGlobal('fetch', fetchMock)

    await api.resolveConflict('folder-1', 'conflict-1', 'keep_local')

    expect(String(fetchMock.mock.calls[0]?.[0])).toContain('/api/v1/folders/folder-1/conflicts/conflict-1/resolve')
    expect(fetchMock.mock.calls[0]?.[1]?.body).toContain('keep_local')
  })

  it('uses the documented local API port when no base URL is configured', async () => {
    document.cookie = 'XSRF-TOKEN=test%20token; path=/'
    vi.stubEnv('VITE_API_BASE_URL', '')
    vi.resetModules()
    const { api: freshApi } = await import('./api')
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      status: 200,
      text: async () => JSON.stringify({ user: { id: 1, name: 'Asha', email: 'asha@example.test', tenants: [] } }),
    })
    vi.stubGlobal('fetch', fetchMock)

    await freshApi.me()

    expect(String(fetchMock.mock.calls[0]?.[0])).toBe('http://localhost:8001/api/v1/auth/me')
  })

  it('honours an explicitly configured API base URL', async () => {
    document.cookie = 'XSRF-TOKEN=test%20token; path=/'
    vi.stubEnv('VITE_API_BASE_URL', 'https://api.example.test/')
    vi.resetModules()
    const { api: freshApi } = await import('./api')
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      status: 200,
      text: async () => JSON.stringify({ user: { id: 1, name: 'Asha', email: 'asha@example.test', tenants: [] } }),
    })
    vi.stubGlobal('fetch', fetchMock)

    await freshApi.me()

    expect(String(fetchMock.mock.calls[0]?.[0])).toBe('https://api.example.test/api/v1/auth/me')
  })
})
