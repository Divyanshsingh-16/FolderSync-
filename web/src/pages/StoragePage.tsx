import { useApi } from '../hooks/useApi'
import { api } from '../lib/api'
import { formatBytes } from '../lib/format'
import type { Snapshot, Subscription } from '../types/api'
import { Card, ErrorState, LoadingState, PageHeader, StatCard, Table } from '../components/ui'

export function StoragePage() {
  const state = useApi<{ subscription: Subscription; snapshots: Snapshot[] }>(async () => {
    const [subscription, snapshots] = await Promise.all([api.subscription(), api.snapshots()])
    return { subscription: subscription.data, snapshots: snapshots.data }
  }, [])

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No usage data.'} onRetry={state.reload} />

  const usage = state.data.subscription.usage
  const used = state.data.snapshots.reduce((total, snapshot) => total + snapshot.total_bytes, 0)
  const stored = state.data.snapshots.reduce((total, snapshot) => total + snapshot.stored_bytes, 0)
  const quota = state.data.subscription.plan.storage_bytes
  const percent = quota > 0 ? Math.min(100, Math.round((usage?.used_bytes ?? used) / quota * 100)) : 0

  return (
    <>
      <PageHeader title="Storage usage" description="Logical data size and physically stored, deduplicated bytes." />
      <div className="mb-6 flex flex-wrap gap-4">
        <StatCard label="Quota" value={formatBytes(quota)} note={state.data.subscription.plan.name} />
        <StatCard label="Used" value={formatBytes(usage?.used_bytes ?? used)} note={`${percent}% of quota`} />
        <StatCard label="Logical snapshot bytes" value={formatBytes(used)} note={`${state.data.snapshots.length} snapshots`} />
        <StatCard label="Physical stored bytes" value={formatBytes(stored)} note="After deduplication" />
      </div>

      <Card>
        <div className="mb-2 flex justify-between text-sm">
          <span className="text-muted">Quota usage</span>
          <span>{percent}%</span>
        </div>
        <div className="h-2 w-full rounded-full bg-slate-100">
          <div className="h-2 rounded-full bg-brand" style={{ width: `${percent}%` }} />
        </div>
      </Card>

      <Card className="mt-6">
        <h2 className="mb-4 text-base font-semibold">Snapshots</h2>
        <Table headings={['Snapshot', 'Files', 'Logical', 'Stored', 'Legal hold']}>
          {state.data.snapshots.map((snapshot) => (
            <tr key={snapshot.uuid}>
              <td className="py-2 pr-4 font-mono text-xs">{snapshot.uuid.slice(0, 8)}</td>
              <td className="py-2 pr-4">{snapshot.file_count}</td>
              <td className="py-2 pr-4">{formatBytes(snapshot.total_bytes)}</td>
              <td className="py-2 pr-4">{formatBytes(snapshot.stored_bytes)}</td>
              <td className="py-2">{snapshot.legal_hold ? 'Yes' : 'No'}</td>
            </tr>
          ))}
        </Table>
      </Card>
    </>
  )
}
