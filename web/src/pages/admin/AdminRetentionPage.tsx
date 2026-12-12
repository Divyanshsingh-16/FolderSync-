import { useState } from 'react'
import { useApi } from '../../hooks/useApi'
import { api, ApiError } from '../../lib/api'
import { Button, Card, ErrorState, FormErrors, LoadingState, PageHeader, Table } from '../../components/ui'

interface RetentionPolicy {
  id: number
  tenant_id: number
  tenant?: { name?: string }
  tally_company_id: number | null
  daily_count: number
  weekly_count: number
  monthly_count: number
  max_age_days: number
}

export function AdminRetentionPage() {
  const state = useApi<{ data: RetentionPolicy[] }>(async () => api.adminRetention(), [])
  const [editing, setEditing] = useState<RetentionPolicy | null>(null)
  const [form, setForm] = useState({ daily_count: 0, weekly_count: 0, monthly_count: 0, max_age_days: 30 })
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]> | undefined>()
  const [success, setSuccess] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  function startEdit(policy: RetentionPolicy) {
    setEditing(policy)
    setForm({
      daily_count: policy.daily_count,
      weekly_count: policy.weekly_count,
      monthly_count: policy.monthly_count,
      max_age_days: policy.max_age_days,
    })
    setError(null)
    setSuccess(null)
  }

  async function save() {
    if (!editing) return
    setBusy(true)
    setError(null)
    setFields(undefined)
    setSuccess(null)
    try {
      await api.adminUpdateRetention(editing.id, form)
      setSuccess('Retention policy updated.')
      setEditing(null)
      state.reload()
    } catch (reason) {
      if (reason instanceof ApiError) {
        setError(reason.message)
        setFields(reason.fields)
      } else {
        setError('Unable to update retention policy.')
      }
    } finally {
      setBusy(false)
    }
  }

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No policies.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader title="Retention policies" description="Configure daily/weekly/monthly counts and maximum age. Legal holds and active restores always win." />
      {error ? <div className="mb-4"><ErrorState message={error} /></div> : null}
      {success ? <div className="mb-4 text-sm text-success">{success}</div> : null}

      {editing ? (
        <Card className="mb-6">
          <h2 className="mb-4 text-base font-semibold">Edit policy for {editing.tenant?.name ?? `workspace ${editing.tenant_id}`}</h2>
          <div className="grid gap-4 md:grid-cols-4">
            <label className="block"><span className="mb-1 block text-sm font-medium">Daily</span>
              <input type="number" className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm"
                value={form.daily_count} onChange={(event) => setForm({ ...form, daily_count: Number(event.target.value) })} />
            </label>
            <label className="block"><span className="mb-1 block text-sm font-medium">Weekly</span>
              <input type="number" className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm"
                value={form.weekly_count} onChange={(event) => setForm({ ...form, weekly_count: Number(event.target.value) })} />
            </label>
            <label className="block"><span className="mb-1 block text-sm font-medium">Monthly</span>
              <input type="number" className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm"
                value={form.monthly_count} onChange={(event) => setForm({ ...form, monthly_count: Number(event.target.value) })} />
            </label>
            <label className="block"><span className="mb-1 block text-sm font-medium">Max age (days)</span>
              <input type="number" className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm"
                value={form.max_age_days} onChange={(event) => setForm({ ...form, max_age_days: Number(event.target.value) })} />
            </label>
          </div>
          <div className="mt-4 space-y-2">
            <FormErrors fields={fields} />
            <div className="flex gap-2">
              <Button disabled={busy} onClick={() => void save()}>{busy ? 'Saving…' : 'Save policy'}</Button>
              <Button variant="secondary" onClick={() => setEditing(null)}>Cancel</Button>
            </div>
          </div>
        </Card>
      ) : null}

      <Card>
        {state.data.data.length === 0 ? <p className="text-sm text-muted">No retention policies are configured.</p> : (
          <div className="overflow-x-auto">
            <Table headings={['Workspace', 'Company', 'Daily', 'Weekly', 'Monthly', 'Max age', '']}>
              {state.data.data.map((policy) => (
                <tr key={policy.id}>
                  <td className="py-2 pr-4">{policy.tenant?.name ?? String(policy.tenant_id)}</td>
                  <td className="py-2 pr-4">{policy.tally_company_id ?? 'Global'}</td>
                  <td className="py-2 pr-4">{policy.daily_count}</td>
                  <td className="py-2 pr-4">{policy.weekly_count}</td>
                  <td className="py-2 pr-4">{policy.monthly_count}</td>
                  <td className="py-2 pr-4">{policy.max_age_days}</td>
                  <td className="py-2"><Button variant="secondary" onClick={() => startEdit(policy)}>Edit</Button></td>
                </tr>
              ))}
            </Table>
          </div>
        )}
      </Card>
    </>
  )
}
