import { useApi } from '../../hooks/useApi'
import { api } from '../../lib/api'
import { formatBytes } from '../../lib/format'
import type { AdminMetrics, DiskMetrics, PaymentStatistics, ReplicationMetrics } from '../../types/api'
import { Card, ErrorState, LoadingState, PageHeader, StatCard, Table } from '../../components/ui'

interface Overview {
  storage: AdminMetrics
  disk: DiskMetrics
  replication: ReplicationMetrics
  payments: PaymentStatistics
}

export function AdminOverviewPage() {
  const state = useApi<Overview>(async () => {
    const [storage, disk, replication, payments] = await Promise.all([
      api.adminStorage(), api.adminDisk(), api.adminReplication(), api.adminPaymentStatistics(),
    ])
    return { storage: storage.data, disk: disk.data, replication: replication.data, payments: payments.data }
  }, [])

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No metrics.'} onRetry={state.reload} />

  const { storage, disk, replication, payments } = state.data
  const diskUsed = disk.total_bytes && disk.free_bytes !== null ? disk.total_bytes - disk.free_bytes : 0
  const diskPercent = disk.total_bytes && disk.free_bytes !== null ? Math.round(diskUsed / disk.total_bytes * 100) : 0

  return (
    <>
      <PageHeader title="Operations overview" description="Live metrics from the backend database and private storage path." />
      <div className="mb-6 flex flex-wrap gap-4">
        <StatCard label="Stored bytes (logical)" value={formatBytes(storage.used_bytes)} note={`${storage.snapshot_count} snapshots`} />
        <StatCard label="Active snapshots" value={String(storage.snapshots_active)} note={`${storage.snapshots_expired} expired`} />
        <StatCard label="Chunks referenced" value={String(storage.chunks_referenced)} note={`${storage.chunks_unreferenced} unreferenced`} />
        <StatCard label="VPS disk used" value={disk.available ? `${diskPercent}%` : 'Unavailable'} note={disk.available ? `${formatBytes(diskUsed)} of ${formatBytes(disk.total_bytes ?? 0)}` : undefined} />
        <StatCard label="Replicated chunks" value={String(replication.replicated_chunks)} note={`of ${replication.chunks_total}`} />
        <StatCard label="Successful payments" value={String(payments.succeeded_count)} note={`${payments.failed_count} failed`} />
      </div>

      <Card>
        <h2 className="mb-4 text-base font-semibold">S3 replication objects</h2>
        <Table headings={['Location', 'State', 'Objects']}>
          {replication.objects.map((row) => (
            <tr key={`${row.location}-${row.state}`}>
              <td className="py-2 pr-4">{row.location}</td>
              <td className="py-2 pr-4">{row.state}</td>
              <td className="py-2">{row.total}</td>
            </tr>
          ))}
        </Table>
      </Card>

      <Card className="mt-6">
        <h2 className="mb-4 text-base font-semibold">Payments by provider</h2>
        <Table headings={['Provider', 'Count', 'Total']}>
          {payments.by_provider.map((row) => (
            <tr key={row.provider}>
              <td className="py-2 pr-4">{row.provider}</td>
              <td className="py-2 pr-4">{row.count}</td>
              <td className="py-2">{row.total}</td>
            </tr>
          ))}
        </Table>
      </Card>
    </>
  )
}
