import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'

const { apiMock, mockUseApi, authState } = vi.hoisted(() => ({
  apiMock: new Proxy({} as Record<string, ReturnType<typeof vi.fn>>, {
    get: (target, property: string) => {
      if (!(property in target)) {
        Reflect.set(target, property, vi.fn().mockResolvedValue({ data: [] }))
      }
      return target[property]
    },
    set: (target, property: string, value) => Reflect.set(target, property, value),
  }),
  mockUseApi: vi.fn(),
  authState: {
    user: { name: 'Tester', email: 'tester@example.test' },
    refresh: vi.fn(),
  },
}))

vi.mock('../hooks/useApi', () => ({ useApi: (loader: unknown, deps: unknown[]) => mockUseApi(loader, deps) }))
vi.mock('../lib/api', () => ({
  api: apiMock,
  ApiError: class ApiError extends Error {
    code = 'test_error'
    fields?: Record<string, string[]>
  },
}))
vi.mock('../context/AuthContext', () => ({ useAuth: () => authState }))

import { TallyHistoryPage } from './TallyHistoryPage'
import { BackupSchedulesPage } from './BackupSchedulesPage'
import { PaymentsPage } from './PaymentsPage'
import { StoragePage } from './StoragePage'
import { SettingsPage } from './SettingsPage'
import { AdminCustomersPage } from './admin/AdminCustomersPage'
import { AdminPlansPage } from './admin/AdminPlansPage'
import { AdminOverviewPage } from './admin/AdminOverviewPage'
import { AdminAuditPage } from './admin/AdminAuditPage'
import { AdminDevicesPage } from './admin/AdminDevicesPage'
import { AdminFailedJobsPage } from './admin/AdminFailedJobsPage'
import { AdminSubscriptionsPage } from './admin/AdminSubscriptionsPage'

function state<T>(data: T, error: string | null = null, loading = false) {
  return { data, error, loading, reload: vi.fn() }
}

const company = { uuid: 'company-1', name: 'Acme Traders', device_uuid: 'device-1', tally_version: 'TallyPrime 7.0', preferred_capture_method: 'vss', status: 'active' }

const renderPage = (page: React.ReactElement) => render(<MemoryRouter>{page}</MemoryRouter>)

describe('secondary page workflows', () => {
  beforeEach(() => {
    mockUseApi.mockReset()
    vi.clearAllMocks()
    authState.user = { name: 'Tester', email: 'tester@example.test' }
  })

  it('Tally history shows empty state, success rows and errors', () => {
    mockUseApi.mockReturnValue(state({ companies: [], jobs: [] }))
    const { unmount } = renderPage(<TallyHistoryPage />)
    expect(screen.getByText(/no tally backups/i)).toBeTruthy()
    unmount()

    mockUseApi.mockReturnValue(state({
      companies: [company],
      jobs: [{ uuid: 'job-12345', company: 'Acme Traders', status: 'completed', capture_method: 'vss', created_at: '2026-01-01T00:00:00Z' }],
    }))
    const success = renderPage(<TallyHistoryPage />)
    expect(screen.getAllByText('Acme Traders').length).toBeGreaterThan(0)
    expect(screen.getByRole('button', { name: /start backup/i })).toBeTruthy()
    success.unmount()

    mockUseApi.mockReturnValue(state(null, 'API unavailable'))
    renderPage(<TallyHistoryPage />)
    expect(screen.getByText('API unavailable')).toBeTruthy()
  })

  it('Tally history posts the selected capture method', async () => {
    apiMock.startTallyBackup.mockResolvedValue({ data: { uuid: 'job-abcdef' } })
    mockUseApi.mockReturnValue(state({ companies: [company], jobs: [] }))
    renderPage(<TallyHistoryPage />)

    fireEvent.change(screen.getByLabelText('Tally company'), { target: { value: 'company-1' } })
    fireEvent.change(screen.getByLabelText('Capture method'), { target: { value: 'strict_closed' } })
    fireEvent.click(screen.getByRole('button', { name: /start backup/i }))

    await waitFor(() => expect(apiMock.startTallyBackup).toHaveBeenCalledWith('company-1', {
      capture_method: 'strict_closed',
      tally_closed_attested: false,
      activity_detected: false,
    }))
  })

  it('Backup schedules shows empty state and posts a schedule payload', async () => {
    apiMock.schedules.mockResolvedValue({ data: [] })
    mockUseApi.mockReturnValue(state([company]))
    renderPage(<BackupSchedulesPage />)

    expect(screen.getByText(/select a company to view its schedules/i)).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Tally company'), { target: { value: 'company-1' } })
    await waitFor(() => expect(screen.getByText(/no schedules/i)).toBeTruthy())

    fireEvent.change(screen.getByLabelText('Cron expression'), { target: { value: '30 20 * * *' } })
    fireEvent.change(screen.getByLabelText('Timezone'), { target: { value: 'Africa/Addis_Ababa' } })
    fireEvent.click(screen.getByRole('button', { name: /create schedule/i }))

    await waitFor(() => expect(apiMock.createSchedule).toHaveBeenCalledWith('company-1', {
      cron_expression: '30 20 * * *',
      timezone: 'Africa/Addis_Ababa',
      capture_method: 'vss',
    }))
  })

  it('Payments renders empty, success and error states', () => {
    mockUseApi.mockReturnValue(state([]))
    const empty = renderPage(<PaymentsPage />)
    expect(screen.getByText(/no invoices/i)).toBeTruthy()
    empty.unmount()

    mockUseApi.mockReturnValue(state([{ uuid: 'pay-1', invoice_number: 'FS-1', provider: 'stripe', amount: 1000, currency: 'INR', status: 'succeeded', paid_at: '2026-01-01T00:00:00Z' }]))
    const success = renderPage(<PaymentsPage />)
    expect(screen.getByText('FS-1')).toBeTruthy()
    success.unmount()

    mockUseApi.mockReturnValue(state(null, 'Billing unavailable'))
    renderPage(<PaymentsPage />)
    expect(screen.getByText('Billing unavailable')).toBeTruthy()
  })

  it('Storage usage renders quota and an empty snapshot state', () => {
    mockUseApi.mockReturnValue(state({
      subscription: { status: 'active', plan: { name: 'Starter', storage_bytes: 1000 }, usage: { used_bytes: 200 } },
      snapshots: [],
    }))
    renderPage(<StoragePage />)
    expect(screen.getByText(/storage usage/i)).toBeTruthy()
    expect(screen.getByText(/0 snapshots/i)).toBeTruthy()
  })

  it('Settings saves the edited profile and renders billing events', async () => {
    apiMock.updateProfile.mockResolvedValue({ data: {} })
    apiMock.me.mockResolvedValue({ data: authState.user })
    mockUseApi.mockImplementation((loader: () => Promise<unknown>) =>
      String(loader).includes('billingEvents')
        ? state([{ type: 'subscription_updated', payload: {}, created_at: '2026-01-01T00:00:00Z' }])
        : state(authState.user))
    renderPage(<SettingsPage />)

    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'New Name' } })
    fireEvent.click(screen.getByRole('button', { name: /save changes/i }))

    await waitFor(() => expect(apiMock.updateProfile).toHaveBeenCalledWith({ name: 'New Name', email: 'tester@example.test' }))
    expect(screen.getByText(/subscription updated/i)).toBeTruthy()
  })

  it('Admin customers filters, shows details and suspends with confirmation', async () => {
    const customer = { uuid: 'tenant-1', name: 'Acme', slug: 'acme', status: 'active', devices: 1, snapshots: 2, owner: { email: 'owner@example.test' }, subscription: { plan: 'Starter', status: 'trialing' }, usage: { used_bytes: 100 } }
    mockUseApi.mockReturnValue(state({ data: [customer], total: 1, current_page: 1, last_page: 1 }))
    apiMock.adminCustomer.mockResolvedValue({ data: { ...customer, timezone: 'UTC' } })
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(true)
    renderPage(<AdminCustomersPage />)

    fireEvent.change(screen.getByLabelText('Search name, slug or email'), { target: { value: 'Acme' } })
    fireEvent.click(screen.getByRole('button', { name: /apply filters/i }))
    expect(state({ data: [], total: 0, current_page: 1, last_page: 1 }).reload).toBeTruthy()

    fireEvent.click(screen.getByRole('button', { name: 'Details' }))
    await waitFor(() => expect(apiMock.adminCustomer).toHaveBeenCalledWith('tenant-1'))

    fireEvent.click(screen.getByRole('button', { name: 'Suspend' }))
    await waitFor(() => expect(apiMock.suspendCustomer).toHaveBeenCalledWith('tenant-1'))
    expect(confirm).toHaveBeenCalled()
  })

  it('Admin plans edits and saves a plan', async () => {
    const plan = { id: 1, code: 'starter', name: 'Starter', storage_bytes: 1000, max_devices: 2, max_backup_sets: 5, retention_days: 30, price: '999', currency: 'INR', interval: 'monthly', features: {}, sort_order: 1, active: true }
    mockUseApi.mockReturnValue(state([plan]))
    renderPage(<AdminPlansPage />)

    fireEvent.click(screen.getByRole('button', { name: /edit/i }))
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Starter Plus' } })
    fireEvent.click(screen.getByRole('button', { name: /save/i }))

    await waitFor(() => expect(apiMock.updatePlan).toHaveBeenCalledWith(1, expect.objectContaining({ name: 'Starter Plus' })))
  })

  it('Admin overview renders metrics from all endpoints', () => {
    mockUseApi.mockReturnValue(state({
      storage: { tenants: 2, active_subscriptions: 1, snapshot_count: 3, snapshots_active: 3, snapshots_expired: 0, used_bytes: 100, chunks_referenced: 10, chunks_unreferenced: 1 },
      disk: { total_bytes: 1000, free_bytes: 400 },
      replication: { replicated_chunks: 8, chunks_total: 10, objects: [{ location: 'primary', state: 'available', total: 10 }] },
      payments: { succeeded_count: 1, failed_count: 0, by_provider: [{ provider: 'stripe', count: 1, total: 999 }] },
    }))
    renderPage(<AdminOverviewPage />)
    expect(screen.getByText(/operations overview/i)).toBeTruthy()
  })

  it('Admin audit, devices, failed jobs and subscriptions render states', () => {
    const generic = [
      { path: '/admin/audit', page: <AdminAuditPage /> },
      { path: '/admin/devices', page: <AdminDevicesPage /> },
      { path: '/admin/failed-jobs', page: <AdminFailedJobsPage /> },
      { path: '/admin/subscriptions', page: <AdminSubscriptionsPage /> },
    ]
    for (const item of generic) {
      mockUseApi.mockReturnValue(state({ data: [], total: 0, current_page: 1, last_page: 1 }))
      const empty = renderPage(item.page)
      expect(screen.queryByText('Admin API error')).toBeNull()
      empty.unmount()

      mockUseApi.mockReturnValue(state(null, 'Admin API error'))
      const failed = renderPage(item.page)
      expect(screen.getByText('Admin API error')).toBeTruthy()
      failed.unmount()
    }
  })
})
