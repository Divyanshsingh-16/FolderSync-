export interface Tenant {
  id: number
  uuid: string
  name: string
  slug: string
  role: string
}

export interface User {
  id: number
  name: string
  email: string
  email_verified_at: string | null
  tenants: Tenant[]
}

export interface Plan {
  id: number
  code: string
  name: string
  storage_bytes: number
  max_devices: number
  max_backup_sets: number
  retention_days: number
  price: string
  currency: string
  interval: 'monthly' | 'yearly'
  features: Record<string, boolean>
}

export interface Usage {
  used_bytes: number
  snapshot_count: number
  chunk_count: number
  computed_at: string | null
}

export interface Subscription {
  uuid: string
  status: string
  plan: Plan
  usage: Usage | null
  allows_new_backups: boolean
  trial_ends_at: string | null
  current_period_start: string | null
  current_period_end: string | null
  cancel_at_period_end: boolean
}

export interface FolderConfig {
  uuid: string
  name: string
  path: string
  device_uuid: string | null
  mode: 'backup' | 'sync'
  include_rules: string[]
  exclude_rules: string[]
  extension_filters: string[]
  conflict_policy: string
  enabled: boolean
  cron_expression: string | null
  timezone: string
  next_run_at: string | null
  last_run_at: string | null
}

export interface FolderSyncConflict {
  uuid: string
  folder_uuid?: string
  folder_name?: string
  folder_path?: string
  relative_path: string
  local_sha256: string | null
  remote_sha256: string | null
  local_modified_at: string | null
  remote_modified_at: string | null
  resolution: string | null
  resolved_at: string | null
  created_at: string
}

export interface BackupSchedule {
  uuid: string
  cron_expression: string
  timezone: string
  capture_method: string
  enabled: boolean
  next_run_at: string | null
  last_run_at: string | null
  device_uuid: string | null
}

export interface FolderSyncRun {
  uuid: string
  folder_uuid?: string
  status: string
  plan: Record<string, unknown> | null
  uploaded_files: number
  downloaded_files: number
  conflicts_count: number
  error_code: string | null
  started_at: string | null
  completed_at: string | null
  created_at: string
}

export interface SnapshotFile {
  id: number
  path: string
  entry_type: string
  size_bytes: number
  file_sha256: string | null
  chunk_count: number
  chunks: Array<{ sha256: string; size: number }>
}

export interface RestoreDownloadToken {
  provider?: string
  token: string
  url: string
  expires_at: string
}

export interface Device {
  uuid: string
  name: string
  os_version: string | null
  client_version: string | null
  status: string
  last_seen_at: string | null
  created_at: string
}

export interface TallyCompany {
  uuid: string
  name: string
  device_uuid: string | null
  tally_version: string | null
  preferred_capture_method: string
  status: string
}

export interface BackupJob {
  uuid: string
  name: string | null
  status: string
  capture_method: string | null
  tally_closed_attested: boolean
  activity_detected: boolean
  snapshot_uuid: string | null
  created_at: string
}

export interface Snapshot {
  uuid: string
  status: string
  file_count: number
  chunk_count: number
  total_bytes: number
  stored_bytes: number
  legal_hold: boolean
  created_at: string
}

export interface Restore {
  uuid: string
  snapshot_uuid: string | null
  mode: string
  target_path: string
  file_ids: number[] | null
  status: string
  verification_result: string
  original_preserved: boolean
  completed_at: string | null
}

export interface Payment {
  uuid: string
  invoice_number: string
  provider: string
  amount: string
  currency: string
  status: string
  method: string | null
  failure_reason: string | null
  paid_at: string | null
  created_at: string
}

export interface BillingEvent {
  type: string
  payload: Record<string, unknown> | null
  created_at: string
}

export interface Checkout {
  provider: string
  checkout_id: string
  payment_uuid: string
  amount: number
  currency: string
  public_key: string
  checkout_url: string | null
}

export interface RetentionPolicy {
  id: number
  tenant_id: number
  tenant?: { name?: string }
  tally_company_id: number | null
  daily_count: number
  weekly_count: number
  monthly_count: number
  max_age_days: number
}

export interface Paginated<T> {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export interface ApiList<T> {
  data: T[]
}

export interface AdminIdentity {
  name: string
  email: string
  role: string | null
}

export interface AdminCustomer {
  uuid: string
  name: string
  slug: string
  status: string
  timezone: string
  created_at: string
  owner: { name: string; email: string } | null
  subscription: { status: string; plan: string; current_period_end: string | null; grace_until: string | null } | null
  usage: { used_bytes: number; snapshot_count: number; chunk_count: number } | null
  devices: number
  snapshots: number
}

export interface AdminDevice {
  uuid: string
  name: string
  status: string
  last_seen_at: string | null
  tenant: { name: string; uuid: string } | null
}

export interface AdminAuditLog {
  action: string
  tenant_id: number | null
  actor_type: string | null
  actor_id: number | null
  metadata: Record<string, unknown> | null
  created_at: string
}

export interface AdminMetrics {
  used_bytes: number
  snapshot_count: number
  chunk_count: number
  snapshots_active: number
  snapshots_expired: number
  chunks_referenced: number
  chunks_unreferenced: number
}

export interface DiskMetrics {
  available: boolean
  free_bytes: number | null
  total_bytes: number | null
}

export interface ReplicationMetrics {
  objects: Array<{ location: string; state: string; total: number }>
  replicated_chunks: number
  chunks_total: number
}

export interface PaymentStatistics {
  succeeded_count: number
  failed_count: number
  amount_by_currency: Array<{ currency: string; total: string; count: number }>
  by_provider: Array<{ provider: string; total: string; count: number }>
}

export interface ApiItem<T> {
  data: T
}

export interface ApiProblem {
  code?: string
  message?: string
  title?: string
  detail?: string
  errors?: Record<string, string[]>
}
