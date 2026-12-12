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
    user: null as { name: string; email: string } | null,
    login: vi.fn(),
    register: vi.fn(),
    logout: vi.fn(),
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

import { PlansPage } from './PlansPage'
import { SubscriptionPage } from './SubscriptionPage'
import { FolderHistoryPage } from './FolderHistoryPage'
import { RegisterPage } from './RegisterPage'

function state<T>(data: T, error: string | null = null, loading = false) {
  return { data, error, loading, reload: vi.fn() }
}

const plan = {
  id: 1,
  code: 'starter',
  name: 'Starter',
  storage_bytes: 5 * 1024 * 1024 * 1024,
  max_devices: 2,
  max_backup_sets: 5,
  retention_days: 30,
  price: '999.00',
  currency: 'INR',
  interval: 'monthly',
  features: { backup: true, restore: true },
  sort_order: 1,
  active: true,
}
const yearlyPlan = { ...plan, id: 2, code: 'starter_yearly', name: 'Starter Annual', interval: 'yearly', price: '9990.00' }
const subscription = {
  uuid: 'sub-1',
  status: 'active',
  plan,
  usage: { used_bytes: 100, snapshot_count: 1, chunk_count: 1, computed_at: null },
  allows_new_backups: true,
  trial_ends_at: '2026-12-31T00:00:00Z',
  current_period_start: '2026-12-01T00:00:00Z',
  current_period_end: '2027-01-01T00:00:00Z',
  cancel_at_period_end: false,
}

const renderPage = (page: React.ReactElement) => render(<MemoryRouter>{page}</MemoryRouter>)

function planStates(plans: unknown[] = [plan, yearlyPlan], sub: unknown = subscription) {
  mockUseApi.mockImplementation((loader: () => Promise<unknown>) =>
    String(loader).includes('api.subscription') ? state(sub) : state(plans))
}

describe('remaining page workflows', () => {
  beforeEach(() => {
    mockUseApi.mockReset()
    vi.clearAllMocks()
    authState.user = null
    authState.register.mockResolvedValue(undefined)
  })

  it('PlansPage lists plans, filters by interval and starts checkout with intent', async () => {
    planStates()
    apiMock.checkout.mockResolvedValue({ data: { provider: 'stripe', checkout_id: 'co_1', payment_uuid: 'pay-1', amount: 99900, currency: 'INR', public_key: 'pk_test', checkout_url: 'https://checkout.test/c/1' } })
    renderPage(<PlansPage />)

    expect(screen.getByText('Starter')).toBeTruthy()
    expect(screen.queryByText('Starter Annual')).toBeNull()

    fireEvent.click(screen.getByRole('button', { name: 'Annual' }))
    expect(screen.getByText('Starter Annual')).toBeTruthy()

    fireEvent.change(screen.getByLabelText('Payment provider'), { target: { value: 'stripe' } })
    fireEvent.click(screen.getAllByRole('button', { name: 'Choose plan' })[0] as HTMLElement)

    await waitFor(() => expect(apiMock.checkout).toHaveBeenCalledWith({
      plan_code: 'starter_yearly',
      provider: 'stripe',
      intent: 'upgrade',
    }))
    expect(await screen.findByText(/continue to secure payment/i)).toBeTruthy()
  })

  it('PlansPage handles loading, empty, errors and checkout failures', async () => {
    mockUseApi.mockReturnValue(state([], null, true))
    const loading = renderPage(<PlansPage />)
    expect(screen.getByRole('status')).toBeTruthy()
    loading.unmount()

    planStates([], subscription)
    const empty = renderPage(<PlansPage />)
    expect(screen.queryByText('Starter')).toBeNull()
    empty.unmount()

    mockUseApi.mockImplementation((loader: () => Promise<unknown>) =>
      String(loader).includes('api.subscription') ? state(subscription) : state([], 'Plans unavailable'))
    const failed = renderPage(<PlansPage />)
    expect(screen.getByText('Plans unavailable')).toBeTruthy()
    failed.unmount()

    planStates()
    apiMock.checkout.mockRejectedValue(new Error('Checkout failed'))
    renderPage(<PlansPage />)
    fireEvent.click(screen.getAllByRole('button', { name: 'Choose plan' })[0] as HTMLElement)
    expect(await screen.findByText('Unable to start checkout.')).toBeTruthy()
  })

  it('SubscriptionPage displays plan details and handles missing subscription', () => {
    mockUseApi.mockReturnValue(state(subscription))
    const active = renderPage(<SubscriptionPage />)
    expect(screen.getAllByText('Starter').length).toBeGreaterThan(0)
    expect(screen.getByText(/backups allowed/i)).toBeTruthy()
    expect(screen.getByRole('button', { name: /cancel at period end/i })).toBeTruthy()
    active.unmount()

    mockUseApi.mockReturnValue(state(null))
    const missing = renderPage(<SubscriptionPage />)
    expect(screen.getByText(/no subscription/i)).toBeTruthy()
    missing.unmount()

    mockUseApi.mockReturnValue(state(null, 'Billing unavailable'))
    renderPage(<SubscriptionPage />)
    expect(screen.getByText('Billing unavailable')).toBeTruthy()
  })

  it('SubscriptionPage cancels and resumes with the correct actions', async () => {
    mockUseApi.mockReturnValue(state(subscription))
    const view = renderPage(<SubscriptionPage />)
    fireEvent.click(screen.getByRole('button', { name: /cancel at period end/i }))
    await waitFor(() => expect(apiMock.cancelSubscription).toHaveBeenCalledWith(false))

    view.unmount()
    mockUseApi.mockReturnValue(state({ ...subscription, cancel_at_period_end: true }))
    renderPage(<SubscriptionPage />)
    fireEvent.click(screen.getByRole('button', { name: /resume subscription/i }))
    await waitFor(() => expect(apiMock.resumeSubscription).toHaveBeenCalled())
  })

  it('FolderHistoryPage renders empty, success, loading and error states', () => {
    mockUseApi.mockReturnValue(state([]))
    const empty = renderPage(<FolderHistoryPage />)
    expect(screen.getByText(/no folder snapshots/i)).toBeTruthy()
    empty.unmount()

    mockUseApi.mockReturnValue(state([{ uuid: 'snap-abcdef', status: 'active', file_count: 2, chunk_count: 3, total_bytes: 1000, stored_bytes: 500, legal_hold: false, created_at: '2026-01-01T00:00:00Z' }]))
    const success = renderPage(<FolderHistoryPage />)
    expect(screen.getByText('snap-abc')).toBeTruthy()
    expect(screen.getByText('2')).toBeTruthy()
    success.unmount()

    mockUseApi.mockReturnValue(state([], null, true))
    const loading = renderPage(<FolderHistoryPage />)
    expect(screen.getByRole('status')).toBeTruthy()
    loading.unmount()

    mockUseApi.mockReturnValue(state(null, 'Storage unavailable'))
    renderPage(<FolderHistoryPage />)
    expect(screen.getByText('Storage unavailable')).toBeTruthy()
  })

  it('RegisterPage sends the full registration payload and reports API failures', async () => {
    const fill = () => {
      fireEvent.change(screen.getByLabelText('Your name'), { target: { value: 'Tester' } })
      fireEvent.change(screen.getByLabelText('Company name'), { target: { value: 'Acme' } })
      fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'tester@example.test' } })
      fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'StrongPass123' } })
      fireEvent.change(screen.getByLabelText('Confirm password'), { target: { value: 'StrongPass123' } })
    }

    const first = renderPage(<RegisterPage />)
    fill()
    fireEvent.click(screen.getByRole('button', { name: /create account/i }))
    await waitFor(() => expect(authState.register).toHaveBeenCalledWith({
      name: 'Tester',
      company_name: 'Acme',
      email: 'tester@example.test',
      password: 'StrongPass123',
      password_confirmation: 'StrongPass123',
      timezone: 'Asia/Kolkata',
    }))

    first.unmount()
    authState.register.mockRejectedValue(new Error('Email already registered'))
    renderPage(<RegisterPage />)
    fill()
    fireEvent.click(screen.getByRole('button', { name: /create account/i }))
    expect(await screen.findByText('Email already registered')).toBeTruthy()
  })
})
