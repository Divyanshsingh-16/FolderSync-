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
}

export interface ApiList<T> {
  data: T[]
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
