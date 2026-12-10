import { useState } from 'react'
import type { FormEvent } from 'react'
import { useApi } from '../hooks/useApi'
import { api, ApiError } from '../lib/api'
import { formatDate } from '../lib/format'
import type { BackupSchedule, TallyCompany } from '../types/api'
import { Badge, Button, Card, ErrorState, Field, LoadingState, PageHeader, Table } from '../components/ui'

export function BackupSchedulesPage() {
  const companies = useApi<TallyCompany[]>(async () => (await api.companies()).data, [])
  const [companyUuid, setCompanyUuid] = useState('')
  const [cron, setCron] = useState('20 30 * * *')
  const [timezone, setTimezone] = useState('Asia/Kolkata')
  const [captureMethod, setCaptureMethod] = useState('vss')
  const [schedules, setSchedules] = useState<BackupSchedule[] | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  async function loadSchedules(uuid: string) {
    setCompanyUuid(uuid)
    setSchedules(null)
    setError(null)
    if (!uuid) return
    try {
      setSchedules((await api.schedules(uuid)).data)
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to load schedules.')
    }
  }

  async function create(event: FormEvent) {
    event.preventDefault()
    if (!companyUuid) return
    setBusy(true)
    setError(null)
    try {
      await api.createSchedule(companyUuid, { cron_expression: cron, timezone, capture_method: captureMethod })
      setSchedules((await api.schedules(companyUuid)).data)
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to create the schedule.')
    } finally {
      setBusy(false)
    }
  }

  if (companies.loading) return <LoadingState />
  if (companies.error || !companies.data) return <ErrorState message={companies.error ?? 'No companies.'} onRetry={companies.reload} />

  return (
    <>
      <PageHeader title="Backup schedules" description="Cron format HH MM * * * (24-hour). Schedules are executed by the backend scheduler." />
      {error ? <div className="mb-4"><ErrorState message={error} /></div> : null}

      <Card className="mb-6">
        <form onSubmit={create} className="grid gap-4 md:grid-cols-2">
          <label className="block">
            <span className="mb-1 block text-sm font-medium">Tally company</span>
            <select value={companyUuid} onChange={(e) => void loadSchedules(e.target.value)} className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm" required>
              <option value="">Select a company</option>
              {companies.data.map((company) => <option key={company.uuid} value={company.uuid}>{company.name}</option>)}
            </select>
          </label>
          <Field label="Cron expression" value={cron} onChange={(e) => setCron(e.target.value)} />
          <Field label="Timezone" value={timezone} onChange={(e) => setTimezone(e.target.value)} />
          <label className="block">
            <span className="mb-1 block text-sm font-medium">Capture method</span>
            <select value={captureMethod} onChange={(e) => setCaptureMethod(e.target.value)} className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm">
              <option value="vss">vss</option>
              <option value="strict_closed">strict_closed</option>
              <option value="plain_folder">plain_folder</option>
            </select>
          </label>
          <div className="md:col-span-2">
            <Button type="submit" disabled={!companyUuid || busy}>{busy ? 'Creating…' : 'Create schedule'}</Button>
          </div>
        </form>
      </Card>

      <Card>
        <h2 className="mb-4 text-base font-semibold">Scheduled backups</h2>
        {schedules === null ? <p className="text-sm text-muted">Select a company to view its schedules.</p> : schedules.length === 0 ? (
          <p className="text-sm text-muted">This company has no schedules.</p>
        ) : (
          <Table headings={['Cron', 'Timezone', 'Method', 'Next run', 'Last run', 'Status']}>
            {schedules.map((schedule) => (
              <tr key={schedule.uuid}>
                <td className="py-2 pr-4">{schedule.cron_expression}</td>
                <td className="py-2 pr-4">{schedule.timezone}</td>
                <td className="py-2 pr-4">{schedule.capture_method}</td>
                <td className="py-2 pr-4">{formatDate(schedule.next_run_at)}</td>
                <td className="py-2 pr-4">{formatDate(schedule.last_run_at)}</td>
                <td className="py-2"><Badge status={schedule.enabled ? 'active' : 'paused'} /></td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  )
}
