import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'

const { apiState, apiMock, authState } = vi.hoisted(() => ({
  apiState: {
    data: null as unknown,
    loading: false,
    error: null as string | null,
    reload: vi.fn(),
  },
  apiMock: new Proxy({}, {
    get: (_target, property) => {
      const fn = vi.fn().mockResolvedValue({ data: [] })
      Reflect.set(apiMock, property, fn)
      return fn
    },
  }) as Record<string, ReturnType<typeof vi.fn>>,
  authState: {
    user: null as { name: string } | null,
    login: vi.fn(),
    register: vi.fn(),
    logout: vi.fn(),
  },
}))

vi.mock('../hooks/useApi', () => ({ useApi: () => apiState }))
vi.mock('../lib/api', () => ({
  api: apiMock,
  ApiError: class ApiError extends Error {
    code = 'test_error'
    fields?: Record<string, string[]>
  },
}))
vi.mock('../context/AuthContext', () => ({
  useAuth: () => authState,
}))

import { DashboardPage } from './DashboardPage'
import { DevicesPage } from './DevicesPage'
import { RegisterPage } from './RegisterPage'
import { RestoresPage } from './RestoresPage'
import { SyncConflictsPage } from './SyncConflictsPage'
import { AdminRetentionPage } from './admin/AdminRetentionPage'

describe('major dashboard workflows', () => {
  beforeEach(() => {
    apiState.loading = false
    apiState.error = null
    apiState.data = null
    authState.user = { name: 'Tester' }
  })

  it('renders the dashboard with an empty state', () => {
    apiState.data = {
      subscription: null,
      devices: [],
      companies: [],
      jobs: [],
      snapshots: [],
      restores: [],
      payments: [],
    }

    render(<MemoryRouter><DashboardPage /></MemoryRouter>)

    expect(screen.getByRole('heading', { name: /welcome, tester/i })).toBeTruthy()
    expect(screen.getByText(/no tally companies/i)).toBeTruthy()
  })

  it('renders a device empty state', () => {
    apiState.data = []

    render(<MemoryRouter><DevicesPage /></MemoryRouter>)

    expect(screen.getByText(/no computers/i)).toBeTruthy()
  })

  it('shows restore history and snapshot selection', () => {
    apiState.data = { restores: [], snapshots: [] }

    render(<MemoryRouter><RestoresPage /></MemoryRouter>)

    expect(screen.getByText(/start a restore/i)).toBeTruthy()
    expect(screen.getByText(/no restores/i)).toBeTruthy()
  })

  it('shows conflict empty state and sync folder selector', () => {
    apiState.data = { folders: [] }

    render(<MemoryRouter><SyncConflictsPage /></MemoryRouter>)

    expect(screen.getByRole('heading', { name: /sync conflicts/i })).toBeTruthy()
    expect(screen.getByText(/no sync folders/i)).toBeTruthy()
  })

  it('opens the retention policy editor', () => {
    apiState.data = {
      data: [{
        id: 1,
        tenant_id: 1,
        tally_company_id: null,
        daily_count: 7,
        weekly_count: 4,
        monthly_count: 12,
        max_age_days: 365,
        tenant: { name: 'Acme' },
      }],
    }

    render(<MemoryRouter><AdminRetentionPage /></MemoryRouter>)

    fireEvent.click(screen.getByRole('button', { name: 'Edit' }))
    expect(screen.getByText(/edit policy for acme/i)).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Save policy' })).toBeTruthy()
  })

  it('rejects mismatched registration passwords locally', async () => {
    authState.user = null
    render(<MemoryRouter><RegisterPage /></MemoryRouter>)

    fireEvent.change(screen.getByLabelText('Your name'), { target: { value: 'Tester' } })
    fireEvent.change(screen.getByLabelText('Company name'), { target: { value: 'Acme' } })
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'tester@example.test' } })
    fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'StrongPass123' } })
    fireEvent.change(screen.getByLabelText('Confirm password'), { target: { value: 'Different123' } })
    fireEvent.click(screen.getByRole('button', { name: /create account/i }))

    expect(await screen.findByText(/passwords do not match/i)).toBeTruthy()
    expect(authState.register).not.toHaveBeenCalled()
  })

  it('renders loading and error states', () => {
    apiState.loading = true
    const { unmount } = render(<MemoryRouter><DevicesPage /></MemoryRouter>)
    expect(screen.getByRole('status')).toBeTruthy()
    unmount()

    apiState.loading = false
    apiState.error = 'Network down'
    render(<MemoryRouter><DevicesPage /></MemoryRouter>)
    expect(screen.getByText('Network down')).toBeTruthy()
  })
})
