import { useState } from 'react'
import { useApi } from '../hooks/useApi'
import { api, ApiError } from '../lib/api'
import { formatDate } from '../lib/format'
import type { Device } from '../types/api'
import { Badge, Button, Card, ErrorState, LoadingState, PageHeader, Table } from '../components/ui'

export function DevicesPage() {
  const state = useApi<Device[]>(async () => (await api.devices()).data, [])
  const [busy, setBusy] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)

  async function revoke(device: Device) {
    if (!window.confirm(`Revoke ${device.name}? Its access token will stop working.`)) return
    setBusy(device.uuid)
    setError(null)
    try {
      await api.revokeDevice(device.uuid)
      state.reload()
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to revoke the computer.')
    } finally {
      setBusy(null)
    }
  }

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No computers.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader title="Registered computers" description="Windows devices registered to this workspace." />
      {error ? <div className="mb-4"><ErrorState message={error} /></div> : null}
      <Card>
        {state.data.length === 0 ? <p className="text-sm text-muted">No computers are registered yet.</p> : (
          <Table headings={['Name', 'OS', 'Agent', 'Status', 'Last seen', '']}>
            {state.data.map((device) => (
              <tr key={device.uuid}>
                <td className="py-2 pr-4">{device.name}</td>
                <td className="py-2 pr-4">{device.os_version ?? '—'}</td>
                <td className="py-2 pr-4">{device.client_version ?? '—'}</td>
                <td className="py-2 pr-4"><Badge status={device.status} /></td>
                <td className="py-2 pr-4">{formatDate(device.last_seen_at)}</td>
                <td className="py-2">
                  <Button variant="danger" disabled={busy === device.uuid || device.status === 'revoked'} onClick={() => void revoke(device)}>
                    Revoke
                  </Button>
                </td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  )
}
