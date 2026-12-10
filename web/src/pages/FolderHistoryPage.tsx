import { useApi } from '../hooks/useApi'
import { api } from '../lib/api'
import { formatBytes, formatDate } from '../lib/format'
import type { Snapshot } from '../types/api'
import { Badge, Card, ErrorState, LoadingState, PageHeader, Table } from '../components/ui'

export function FolderHistoryPage() {
  const state = useApi<Snapshot[]>(async () => (await api.snapshots()).data, [])

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No snapshots.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader
        title="General folder backup history"
        description="Immutable snapshots from the storage engine. Historical recovery points are never overwritten by a later backup."
      />
      <Card>
        {state.data.length === 0 ? <p className="text-sm text-muted">No folder snapshots are available yet.</p> : (
          <Table headings={['Snapshot', 'Status', 'Files', 'Chunks', 'Logical size', 'Stored', 'Created']}>
            {state.data.map((snapshot) => (
              <tr key={snapshot.uuid}>
                <td className="py-2 pr-4 font-mono text-xs">{snapshot.uuid.slice(0, 8)}</td>
                <td className="py-2 pr-4"><Badge status={snapshot.status} /></td>
                <td className="py-2 pr-4">{snapshot.file_count}</td>
                <td className="py-2 pr-4">{snapshot.chunk_count}</td>
                <td className="py-2 pr-4">{formatBytes(snapshot.total_bytes)}</td>
                <td className="py-2 pr-4">{formatBytes(snapshot.stored_bytes)}</td>
                <td className="py-2">{formatDate(snapshot.created_at)}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  )
}
