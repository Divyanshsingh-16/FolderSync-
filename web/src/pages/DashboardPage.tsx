import { useAuth } from '../context/AuthContext'
import { useApi } from '../hooks/useApi'
import { api } from '../lib/api'
import { formatBytes, formatDate } from '../lib/format'
import type { BackupJob, Payment, Restore, Snapshot, Subscription, TallyCompany, Device } from '../types/api'
import { Badge, Card, ErrorState, LoadingState, PageHeader, StatCard, Table } from '../components/ui'

interface DashboardData {
  subscription: Subscription | null
  devices: Device[]
  companies: TallyCompany[]
  jobs: BackupJob[]
  snapshots: Snapshot[]
  restores: Restore[]
  payments: Payment[]
}

export function DashboardPage() {
  const { user } = useAuth()
  const state = useApi<DashboardData>(async () => {
    const [subscription, devices, companies, snapshots, restores, payments] = await Promise.all([
      api.subscription(),
      api.devices(),
      api.companies(),
      api.snapshots(),
      api.restores(),
      api.payments(),
    ])
    const histories = await Promise.all(companies.data.map((company) => api.backupHistory(company.uuid)))
    return {
      subscription: subscription.data,
      devices: devices.data,
      companies: companies.data,
      jobs: histories.flatMap((history) => history.data),
      snapshots: snapshots.data,
      restores: restores.data,
      payments: payments.data,
    }
  }, [])

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No data available.'} onRetry={state.reload} />

  const { subscription, devices, companies, jobs, snapshots, restores, payments } = state.data
  const lastSuccess = jobs.filter((job) => job.status === 'completed').sort((a, b) => b.created_at.localeCompare(a.created_at))[0]
  const activeJobs = jobs.filter((job) => job.status === 'open' || job.status === 'uploading').length
  const failed = jobs.filter((job) => job.status === 'failed').length + restores.filter((r) => r.status === 'failed').length
  const usage = subscription?.usage

  return (
    <>
      <PageHeader
        title={`Welcome, ${user?.name ?? 'customer'}`}
        description="Live status from your FolderSync workspace."
      />

      <div className="mb-6 flex flex-wrap gap-4">
        <StatCard label="Subscription" value={subscription?.plan.name ?? 'None'} note={subscription?.status.replaceAll('_', ' ') ?? 'Not subscribed'} />
        <StatCard label="Storage used" value={usage ? formatBytes(usage.used_bytes) : '—'} note={subscription ? `of ${formatBytes(subscription.plan.storage_bytes)}` : '—'} />
        <StatCard label="Last successful backup" value={lastSuccess ? formatDate(lastSuccess.created_at) : 'None yet'} />
        <StatCard label="Active backups" value={String(activeJobs)} note={`${companies.length} Tally companies`} />
        <StatCard label="Registered computers" value={String(devices.length)} note={subscription ? `limit ${subscription.plan.max_devices}` : '—'} />
        <StatCard label="Failed operations" value={String(failed)} note={`${payments.length} payments recorded`} />
      </div>

      <Card>
        <h2 className="mb-4 text-base font-semibold">Configured Tally companies</h2>
        {companies.length === 0 ? <p className="text-sm text-muted">No Tally companies are configured.</p> : (
          <Table headings={['Name', 'Version', 'Capture method', 'Status']}>
            {companies.map((company) => (
              <tr key={company.uuid}>
                <td className="py-2 pr-4">{company.name}</td>
                <td className="py-2 pr-4">{company.tally_version ?? '—'}</td>
                <td className="py-2 pr-4">{company.preferred_capture_method}</td>
                <td className="py-2"><Badge status={company.status} /></td>
              </tr>
            ))}
          </Table>
        )}
      </Card>

      <Card className="mt-6">
        <h2 className="mb-4 text-base font-semibold">Recent snapshots</h2>
        {snapshots.length === 0 ? <p className="text-sm text-muted">No snapshots are available yet.</p> : (
          <Table headings={['Snapshot', 'Status', 'Files', 'Size', 'Created']}>
            {snapshots.slice(0, 10).map((snapshot) => (
              <tr key={snapshot.uuid}>
                <td className="py-2 pr-4 font-mono text-xs">{snapshot.uuid.slice(0, 8)}</td>
                <td className="py-2 pr-4"><Badge status={snapshot.status} /></td>
                <td className="py-2 pr-4">{snapshot.file_count}</td>
                <td className="py-2 pr-4">{formatBytes(snapshot.total_bytes)}</td>
                <td className="py-2">{formatDate(snapshot.created_at)}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  )
}
