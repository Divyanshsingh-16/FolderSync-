import { useState } from 'react'
import { useApi } from '../../hooks/useApi'
import { api } from '../../lib/api'
import { formatDate } from '../../lib/format'
import type { Paginated } from '../../types/api'
import { Card, ErrorState, LoadingState, PageHeader, Table } from '../../components/ui'

export function AdminFailedJobsPage() {
  const [type, setType] = useState<'backup' | 'restore'>('backup')
  const state = useApi<Paginated<Record<string, unknown>>>(async () => api.adminFailedJobs(type), [type])

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No failed operations.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader
        title="Failed operations"
        description="Backup and restore failures reported by the server."
        actions={
          <div className="flex gap-2">
            <button className={`rounded-md px-3 py-2 text-sm ${type === 'backup' ? 'bg-brand text-white' : 'border border-line bg-surface'}`} onClick={() => setType('backup')}>Backups</button>
            <button className={`rounded-md px-3 py-2 text-sm ${type === 'restore' ? 'bg-brand text-white' : 'border border-line bg-surface'}`} onClick={() => setType('restore')}>Restores</button>
          </div>
        }
      />
      <Card>
        {state.data.data.length === 0 ? <p className="text-sm text-muted">No failed {type} operations.</p> : (
          <Table headings={['UUID', 'Status', 'Error code', 'Created']}>
            {state.data.data.map((job, index) => (
              <tr key={String(job.uuid ?? index)}>
                <td className="py-2 pr-4 font-mono text-xs">{String(job.uuid ?? '').slice(0, 8)}</td>
                <td className="py-2 pr-4">{String(job.status ?? '')}</td>
                <td className="py-2 pr-4">{String(job.error_code ?? '—')}</td>
                <td className="py-2">{formatDate(String(job.created_at ?? ''))}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  )
}
