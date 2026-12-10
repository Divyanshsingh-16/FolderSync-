import { useState } from 'react'
import type { FormEvent } from 'react'
import { useApi } from '../../hooks/useApi'
import { api } from '../../lib/api'
import { formatBytes } from '../../lib/format'
import type { Plan } from '../../types/api'
import { Button, Card, ErrorState, Field, LoadingState, PageHeader, Table } from '../../components/ui'

export function AdminPlansPage() {
  const state = useApi<Plan[]>(async () => (await api.adminPlans()).data, [])
  const [editing, setEditing] = useState<Plan | null>(null)
  const [form, setForm] = useState({ name: '', storage_bytes: 0, max_devices: 0, retention_days: 0, active: true })
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  function startEdit(plan: Plan) {
    setEditing(plan)
    setForm({
      name: plan.name,
      storage_bytes: plan.storage_bytes,
      max_devices: plan.max_devices,
      retention_days: plan.retention_days,
      active: true,
    })
    setError(null)
  }

  async function save(event: FormEvent) {
    event.preventDefault()
    if (!editing) return
    setBusy(true)
    setError(null)
    try {
      await api.updatePlan(editing.id, form)
      setEditing(null)
      state.reload()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Unable to update the plan.')
    } finally {
      setBusy(false)
    }
  }

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No plans.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader title="Plans" description="Plan limits are enforced by the backend on every backup, device and restore." />
      {editing ? (
        <Card className="mb-6">
          <h2 className="mb-4 text-base font-semibold">Edit {editing.name}</h2>
          <form onSubmit={save} className="grid gap-4 md:grid-cols-2">
            <Field label="Name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
            <Field label="Storage bytes" type="number" value={form.storage_bytes} onChange={(e) => setForm({ ...form, storage_bytes: Number(e.target.value) })} />
            <Field label="Max devices" type="number" value={form.max_devices} onChange={(e) => setForm({ ...form, max_devices: Number(e.target.value) })} />
            <Field label="Retention days" type="number" value={form.retention_days} onChange={(e) => setForm({ ...form, retention_days: Number(e.target.value) })} />
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={form.active} onChange={(e) => setForm({ ...form, active: e.target.checked })} />
              Active
            </label>
            {error ? <ErrorState message={error} /> : null}
            <div className="flex gap-2 md:col-span-2">
              <Button type="submit" disabled={busy}>{busy ? 'Saving…' : 'Save'}</Button>
              <Button type="button" variant="secondary" onClick={() => setEditing(null)}>Cancel</Button>
            </div>
          </form>
        </Card>
      ) : null}

      <Card>
        <Table headings={['Plan', 'Interval', 'Price', 'Storage', 'Devices', 'Retention', '']}>
          {state.data.map((plan) => (
            <tr key={`${plan.code}-${plan.interval}`}>
              <td className="py-2 pr-4">{plan.name}</td>
              <td className="py-2 pr-4">{plan.interval}</td>
              <td className="py-2 pr-4">{plan.price} {plan.currency}</td>
              <td className="py-2 pr-4">{formatBytes(plan.storage_bytes)}</td>
              <td className="py-2 pr-4">{plan.max_devices}</td>
              <td className="py-2 pr-4">{plan.retention_days}</td>
              <td className="py-2"><Button variant="secondary" onClick={() => startEdit(plan)}>Edit</Button></td>
            </tr>
          ))}
        </Table>
      </Card>
    </>
  )
}
