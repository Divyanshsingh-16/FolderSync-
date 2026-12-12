import type {
  AdminAuditLog,
  AdminCustomer,
  AdminDevice,
  AdminIdentity,
  AdminMetrics,
  ApiItem,
  ApiList,
  ApiProblem,
  DiskMetrics,
  Paginated,
  PaymentStatistics,
  RetentionPolicy,
  ReplicationMetrics,
  BackupJob,
  BillingEvent,
  Checkout,
  BackupSchedule,
  Device,
  FolderConfig,
  FolderSyncConflict,
  FolderSyncRun,
  Payment,
  Plan,
  Restore,
  RestoreDownloadToken,
  Snapshot,
  SnapshotFile,
  Subscription,
  TallyCompany,
  User,
} from '../types/api'

const BASE_URL = (import.meta.env.VITE_API_BASE_URL as string | undefined)?.replace(/\/$/, '') || 'http://localhost:8001'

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
  // GET /auth/me returns { user, active_tenant } rather than a wrapped resource.
  me: async (): Promise<ApiItem<User>> => {
    const response = await request<{ user: User }>('/api/v1/auth/me')
    return { data: response.user }
  },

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

  forgotPassword: (email: string) =>
    request<{ status?: string; message?: string }>('/api/v1/auth/forgot-password', {
      method: 'POST',
      body: JSON.stringify({ email }),
    }),

  resetPassword: (payload: {
    token: string
    email: string
    password: string
    password_confirmation: string
  }) => request<{ status?: string; message?: string }>('/api/v1/auth/reset-password', {
    method: 'POST',
    body: JSON.stringify(payload),
  }),

  verifyEmail: (id: string, hash: string) =>
    request<Record<string, unknown>>(`/api/v1/auth/email/verify/${encodeURIComponent(id)}/${encodeURIComponent(hash)}`),

  resendVerification: () =>
    request<Record<string, unknown>>('/api/v1/auth/email/verification-notification', { method: 'POST', body: '{}' }),

  acceptInvitation: (token: string) =>
    request<Record<string, unknown>>(`/api/v1/invitations/${encodeURIComponent(token)}/accept`, {
      method: 'POST',
      body: '{}',
    }),

  createTenant: (name: string) =>
    request<Record<string, unknown>>('/api/v1/tenants', { method: 'POST', body: JSON.stringify({ name }) }),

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

  snapshotFiles: (uuid: string) =>
    request<ApiList<SnapshotFile>>(`/api/v1/snapshots/${encodeURIComponent(uuid)}/files`),

  restores: () => request<ApiList<Restore>>('/api/v1/tally/restores'),

  restore: (uuid: string) =>
    request<ApiItem<Restore>>(`/api/v1/tally/restores/${encodeURIComponent(uuid)}`),

  createRestore: (payload: {
    snapshot_uuid: string
    mode: string
    target_path: string
    file_ids?: number[]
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

  adminMe: () => request<ApiItem<AdminIdentity>>('/api/v1/admin/me'),

  adminCustomers: (params: { q?: string; status?: string; plan?: string; per_page?: number }) =>
    request<Paginated<AdminCustomer>>(`/api/v1/admin/customers?${new URLSearchParams(
      Object.entries(params).filter(([, value]) => value !== undefined && value !== '')
        .map(([key, value]) => [key, String(value)]),
    ).toString()}`),

  adminCustomer: (uuid: string) => request<ApiItem<AdminCustomer>>(`/api/v1/admin/customers/${uuid}`),

  suspendCustomer: (uuid: string) =>
    request<ApiItem<AdminCustomer>>(`/api/v1/admin/customers/${uuid}/suspend`, { method: 'POST', body: '{}' }),

  reactivateCustomer: (uuid: string) =>
    request<ApiItem<AdminCustomer>>(`/api/v1/admin/customers/${uuid}/reactivate`, { method: 'POST', body: '{}' }),

  adminSubscriptions: () => request<Paginated<Subscription>>('/api/v1/admin/subscriptions'),

  adminPlans: () => request<ApiList<Plan>>('/api/v1/admin/plans'),

  updatePlan: (id: number, payload: Partial<Plan>) =>
    request<ApiItem<Plan>>(`/api/v1/admin/plans/${id}`, { method: 'PATCH', body: JSON.stringify(payload) }),

  adminDevices: () => request<Paginated<AdminDevice>>('/api/v1/admin/devices'),

  adminStorage: () => request<ApiItem<AdminMetrics>>('/api/v1/admin/storage'),

  adminDisk: () => request<ApiItem<DiskMetrics>>('/api/v1/admin/system/disk'),

  adminReplication: () => request<ApiItem<ReplicationMetrics>>('/api/v1/admin/system/replication'),

  adminFailedJobs: (type: 'backup' | 'restore') => request<Paginated<Record<string, unknown>>>(`/api/v1/admin/jobs/failed/${type}`),

  adminAuditLogs: (params: { action?: string; tenant_id?: number }) =>
    request<Paginated<AdminAuditLog>>(`/api/v1/admin/audit-logs?${new URLSearchParams(
      Object.entries(params).filter(([, value]) => value !== undefined && value !== '')
        .map(([key, value]) => [key, String(value)]),
    ).toString()}`),

  adminRetention: () => request<ApiList<RetentionPolicy>>('/api/v1/admin/retention-policies'),

  adminUpdateRetention: (id: number, payload: Record<string, number>) =>
    request<{ data: Record<string, unknown> }>(`/api/v1/admin/retention-policies/${id}`, {
      method: 'PATCH',
      body: JSON.stringify(payload),
    }),

  adminPaymentStatistics: () => request<ApiItem<PaymentStatistics>>('/api/v1/admin/payment-statistics'),

  folders: () => request<ApiList<FolderConfig>>('/api/v1/folders'),

  createFolder: (payload: {
    name: string
    path: string
    mode: 'backup' | 'sync'
    include_rules?: string[]
    exclude_rules?: string[]
    extension_filters?: string[]
    conflict_policy?: string
    cron_expression?: string
    timezone?: string
  }) => request<ApiItem<FolderConfig>>('/api/v1/folders', { method: 'POST', body: JSON.stringify(payload) }),

  updateFolder: (uuid: string, payload: Partial<FolderConfig>) =>
    request<ApiItem<FolderConfig>>(`/api/v1/folders/${uuid}`, { method: 'PATCH', body: JSON.stringify(payload) }),

  deleteFolder: (uuid: string) =>
    request<Record<string, never>>(`/api/v1/folders/${uuid}`, { method: 'DELETE', body: '{}' }),

  startFolderBackup: (uuid: string) =>
    request<ApiItem<BackupJob>>(`/api/v1/folders/${uuid}/backups`, { method: 'POST', body: '{}' }),

  folderVersions: (uuid: string) => request<ApiList<Snapshot>>(`/api/v1/folders/${uuid}/versions`),

  folderConflicts: (uuid: string) => request<ApiList<FolderSyncConflict>>(`/api/v1/folders/${uuid}/conflicts`),

  folderSyncRuns: (uuid: string) => request<ApiList<FolderSyncRun>>(`/api/v1/folders/${uuid}/sync-runs`),

  resolveConflict: (folderUuid: string, conflictUuid: string, resolution: string) =>
    request<ApiItem<FolderSyncConflict>>(
      `/api/v1/folders/${folderUuid}/conflicts/${conflictUuid}/resolve`,
      { method: 'POST', body: JSON.stringify({ resolution }) },
    ),

  schedules: (companyUuid: string) =>
    request<ApiList<BackupSchedule>>(`/api/v1/tally/companies/${companyUuid}/schedules`),

  createSchedule: (companyUuid: string, payload: {
    cron_expression: string
    timezone: string
    capture_method: string
  }) => request<ApiItem<BackupSchedule>>(
    `/api/v1/tally/companies/${companyUuid}/schedules`,
    { method: 'POST', body: JSON.stringify(payload) },
  ),

  startTallyBackup: (companyUuid: string, payload: {
    capture_method: string
    tally_closed_attested: boolean
    activity_detected: boolean
  }) => request<ApiItem<BackupJob>>(
    `/api/v1/tally/companies/${companyUuid}/backups`,
    { method: 'POST', body: JSON.stringify(payload) },
  ),

  restoreDownloadToken: (restoreUuid: string, fileId: number) =>
    request<ApiItem<RestoreDownloadToken>>(
      `/api/v1/tally/restores/${restoreUuid}/download-tokens`,
      { method: 'POST', body: JSON.stringify({ file_id: fileId }) },
    ),
}

export { ApiError as ClientError }
