import type {
  ApiItem,
  ApiList,
  ApiProblem,
  BackupJob,
  BillingEvent,
  Checkout,
  Device,
  Payment,
  Plan,
  Restore,
  Snapshot,
  Subscription,
  TallyCompany,
  User,
} from '../types/api'

const BASE_URL = (import.meta.env.VITE_API_BASE_URL as string | undefined)?.replace(/\/$/, '') || 'http://localhost:8000'

export class ApiError extends Error {
  readonly status: number
  readonly code: string
  readonly fields?: Record<string, string[]>

  constructor(status: number, code: string, message: string, fields?: Record<string, string[]>) {
    super(message)
    this.status = status
    this.code = code
    this.fields = fields
    this.name = 'ApiError'
  }
}

function readCookie(name: string): string | null {
  const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`))
  return match ? decodeURIComponent(match[1] ?? '') : null
}

/**
 * Laravel Sanctum SPA flow: obtain the CSRF cookie, then send its value on
 * every state-changing request. All data comes from the documented API.
 */
export async function ensureCsrf(): Promise<void> {
  if (readCookie('XSRF-TOKEN')) return
  await fetch(`${BASE_URL}/sanctum/csrf-cookie`, { credentials: 'include' })
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  await ensureCsrf()
  const method = (options.method ?? 'GET').toUpperCase()

  const response = await fetch(`${BASE_URL}${path}`, {
    ...options,
    method,
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(method === 'GET' || method === 'HEAD' ? {} : { 'X-XSRF-TOKEN': readCookie('XSRF-TOKEN') ?? '' }),
      ...options.headers,
    },
  })

  const bodyText = await response.text()
  const body = bodyText ? (JSON.parse(bodyText) as ApiProblem & Record<string, unknown>) : {}

  if (!response.ok) {
    throw new ApiError(
      response.status,
      body.code ?? `http_${response.status}`,
      body.detail ?? body.message ?? body.title ?? `Request failed (${response.status})`,
      body.errors,
    )
  }

  return body as T
}

export const api = {
  me: () => request<ApiItem<User>>('/api/v1/auth/me'),

  login: (email: string, password: string) =>
    request<ApiItem<User>>('/api/v1/auth/login', {
      method: 'POST',
      body: JSON.stringify({ email, password }),
    }),

  register: (payload: {
    name: string
    email: string
    password: string
    password_confirmation: string
    company_name: string
    timezone: string
  }) => request<ApiItem<User>>('/api/v1/auth/register', { method: 'POST', body: JSON.stringify(payload) }),

  logout: () => request<Record<string, never>>('/api/v1/auth/logout', { method: 'POST', body: '{}' }),

  updateProfile: (payload: { name?: string; email?: string }) =>
    request<ApiItem<User>>('/api/v1/auth/me', { method: 'PATCH', body: JSON.stringify(payload) }),

  plans: () => request<ApiList<Plan>>('/api/v1/plans'),

  subscription: () => request<ApiItem<Subscription>>('/api/v1/subscription'),

  devices: () => request<ApiList<Device>>('/api/v1/devices'),

  revokeDevice: (uuid: string) =>
    request<Record<string, never>>(`/api/v1/devices/${encodeURIComponent(uuid)}`, { method: 'DELETE', body: '{}' }),

  companies: () => request<ApiList<TallyCompany>>('/api/v1/tally/companies'),

  backupHistory: (companyUuid: string) =>
    request<ApiList<BackupJob>>(`/api/v1/tally/companies/${encodeURIComponent(companyUuid)}/backups`),

  snapshots: () => request<ApiList<Snapshot>>('/api/v1/snapshots'),

  restores: () => request<ApiList<Restore>>('/api/v1/tally/restores'),

  createRestore: (payload: {
    snapshot_uuid: string
    mode: string
    target_path: string
    tally_closed_attested: boolean
    warn_acknowledged: boolean
  }) => request<ApiItem<Restore>>('/api/v1/tally/restores', { method: 'POST', body: JSON.stringify(payload) }),

  payments: () => request<ApiList<Payment>>('/api/v1/billing/payments'),

  billingEvents: () => request<ApiList<BillingEvent>>('/api/v1/billing/events'),

  checkout: (payload: { plan_code: string; provider: string; intent: string }) =>
    request<ApiItem<Checkout>>('/api/v1/billing/checkout', { method: 'POST', body: JSON.stringify(payload) }),

  cancelSubscription: (immediate: boolean) =>
    request<ApiItem<Subscription>>('/api/v1/billing/cancel', { method: 'POST', body: JSON.stringify({ immediate }) }),

  resumeSubscription: () =>
    request<ApiItem<Subscription>>('/api/v1/billing/resume', { method: 'POST', body: '{}' }),
}

export { ApiError as ClientError }
