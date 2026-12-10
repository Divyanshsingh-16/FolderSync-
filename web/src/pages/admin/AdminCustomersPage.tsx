import { useState } from 'react'
import type { FormEvent } from 'react'
import { useApi } from '../../hooks/useApi'
import { api } from '../../lib/api'
import { formatBytes } from '../../lib/format'
import type { AdminCustomer, Paginated } from '../../types/api'
import { Badge, Button, Card, ErrorState, Field, LoadingState, PageHeader, Table } from '../../components/ui'

export function AdminCustomersPage() {
  const [query, setQuery] = useState('')
  const [status, setStatus] = useState('')
  const [applied, setApplied] = useState({ q: '', status: '' })
  const [busy, setBusy] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [detail, setDetail] = useState<AdminCustomer | null>(null)

  const state = useApi<Paginated<AdminCustomer>>(
    async () => api.adminCustomers({ q: applied.q, status: applied.status, per_page: 25 }),
    [applied.q, applied.status],
  )

  async function showDetails(customer: AdminCustomer) {
    setBusy(customer.uuid)
    setError(null)
    try {
      setDetail((await api.adminCustomer(customer.uuid)).data)
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Unable to load customer details.')
    } finally {
      setBusy(null)
    }
  }

  async function action(customer: AdminCustomer, type: 'suspend' | 'reactivate') {
    if (type === 'suspend' && !window.confirm(`Suspend ${customer.name}? New backups will stop.`)) return
    setBusy(customer.uuid)
    setError(null)
    try {
      if (type === 'suspend') await api.suspendCustomer(customer.uuid)
      else await api.reactivateCustomer(customer.uuid)
      state.reload()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Unable to update the customer.')
    } finally {
      setBusy(null)
    }
  }

  function search(event: FormEvent) {
    event.preventDefault()
    setApplied({ q: query, status })
  }

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No customers.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader title="Customers" description="Workspace status, subscription and storage. No customer file contents are available here." />
      {error ? <div className="mb-4"><ErrorState message={error} /></div> : null}

      {detail ? (
        <Card className="mb-6">
          <div className="flex items-start justify-between">
            <div>
              <h2 className="text-base font-semibold">{detail.name}</h2>
              <p className="mt-1 text-sm text-muted">{detail.slug} · {detail.timezone}</p>
              <p className="mt-1 text-sm">Owner: {detail.owner?.email ?? '—'} · Status: {detail.status}</p>
              <p className="mt-1 text-sm">Subscription: {detail.subscription?.plan ?? '—'} ({detail.subscription?.status ?? '—'})</p>
              <p className="mt-1 text-sm">Storage: {formatBytes(detail.usage?.used_bytes ?? 0)} · Devices: {detail.devices} · Snapshots: {detail.snapshots}</p>
            </div>
            <Button variant="secondary" onClick={() => setDetail(null)}>Close</Button>
          </div>
        </Card>
      ) : null}

      <Card className="mb-6">
        <form onSubmit={search} className="flex flex-wrap items-end gap-4">
          <Field label="Search name, slug or email" value={query} onChange={(e) => setQuery(e.target.value)} />
          <label className="block">
            <span className="mb-1 block text-sm font-medium">Status</span>
            <select value={status} onChange={(e) => setStatus(e.target.value)} className="rounded-md border border-line bg-surface px-3 py-2 text-sm">
              <option value="">All</option>
              <option value="active">Active</option>
              <option value="suspended">Suspended</option>
              <option value="closed">Closed</option>
            </select>
          </label>
          <Button type="submit">Apply filters</Button>
        </form>
      </Card>

      <Card>
        <p className="mb-4 text-sm text-muted">{state.data.total} workspace(s) · page {state.data.current_page} of {state.data.last_page}</p>
        <Table headings={['Customer', 'Owner', 'Subscription', 'Storage', 'Computers', 'Status', '']}>
          {state.data.data.map((customer) => (
            <tr key={customer.uuid}>
              <td className="py-2 pr-4">{customer.name}</td>
              <td className="py-2 pr-4">{customer.owner?.email ?? '—'}</td>
              <td className="py-2 pr-4">{customer.subscription?.plan ?? '—'} · {customer.subscription?.status ?? '—'}</td>
              <td className="py-2 pr-4">{formatBytes(customer.usage?.used_bytes ?? 0)}</td>
              <td className="py-2 pr-4">{customer.devices}</td>
              <td className="py-2 pr-4"><Badge status={customer.status} /></td>
              <td className="py-2">
                <Button variant="secondary" disabled={busy === customer.uuid} onClick={() => void showDetails(customer)}>Details</Button>
                {customer.status === 'suspended' ? (
                  <Button variant="secondary" disabled={busy === customer.uuid} onClick={() => void action(customer, 'reactivate')}>Reactivate</Button>
                ) : (
                  <Button variant="danger" disabled={busy === customer.uuid} onClick={() => void action(customer, 'suspend')}>Suspend</Button>
                )}
              </td>
            </tr>
          ))}
        </Table>
      </Card>
    </>
  )
}
