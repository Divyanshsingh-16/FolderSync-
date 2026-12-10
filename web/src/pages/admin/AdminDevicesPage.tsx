import { useApi } from '../../hooks/useApi'
import { api } from '../../lib/api'
import { formatDate } from '../../lib/format'
import type { AdminDevice, Paginated } from '../../types/api'
import { Badge, Card, ErrorState, LoadingState, PageHeader, Table } from '../../components/ui'

export function AdminDevicesPage() {
  const state = useApi<Paginated<AdminDevice>>(async () => api.adminDevices(), [])

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No devices.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader title="Registered devices" description="Computers registered across all workspaces." />
      <Card>
        <p className="mb-4 text-sm text-muted">{state.data.total} device(s)</p>
        <Table headings={['Device', 'Workspace', 'Status', 'Last seen']}>
          {state.data.data.map((device) => (
            <tr key={device.uuid}>
              <td className="py-2 pr-4">{device.name}</td>
              <td className="py-2 pr-4">{device.tenant?.name ?? '—'}</td>
              <td className="py-2 pr-4"><Badge status={device.status} /></td>
              <td className="py-2">{formatDate(device.last_seen_at)}</td>
            </tr>
          ))}
        </Table>
      </Card>
    </>
  )
}
