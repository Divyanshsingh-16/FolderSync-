import { useState } from 'react'
import type { FormEvent } from 'react'
import { useApi } from '../../hooks/useApi'
import { api } from '../../lib/api'
import { formatDate } from '../../lib/format'
import type { AdminAuditLog, Paginated } from '../../types/api'
import { Card, ErrorState, Field, LoadingState, PageHeader, Table } from '../../components/ui'

export function AdminAuditPage() {
  const [action, setAction] = useState('')
  const [applied, setApplied] = useState('')
  const state = useApi<Paginated<AdminAuditLog>>(async () => api.adminAuditLogs({ action: applied }), [applied])

  function search(event: FormEvent) {
    event.preventDefault()
    setApplied(action)
  }

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No audit records.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader title="Audit log" description="Administrative and account actions recorded server-side." />
      <Card className="mb-6">
        <form onSubmit={search} className="flex flex-wrap items-end gap-4">
          <Field label="Action contains" value={action} onChange={(event) => setAction(event.target.value)} placeholder="admin.customer_suspended" />
          <button type="submit" className="rounded-md bg-brand px-4 py-2 text-sm text-white">Filter</button>
        </form>
      </Card>
      <Card>
        <p className="mb-4 text-sm text-muted">{state.data.total} event(s)</p>
        <Table headings={['Action', 'Workspace', 'Actor', 'Metadata', 'When']}>
          {state.data.data.map((log, index) => (
            <tr key={index}>
              <td className="py-2 pr-4">{log.action}</td>
              <td className="py-2 pr-4">{log.tenant_id ?? '—'}</td>
              <td className="py-2 pr-4">{log.actor_id ?? '—'}</td>
              <td className="py-2 pr-4 text-xs text-muted">{JSON.stringify(log.metadata ?? {})}</td>
              <td className="py-2">{formatDate(log.created_at)}</td>
            </tr>
          ))}
        </Table>
      </Card>
    </>
  )
}
