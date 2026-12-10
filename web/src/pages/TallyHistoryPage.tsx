import { useState } from 'react'
import { useApi } from '../hooks/useApi'
import { api, ApiError } from '../lib/api'
import { formatDate } from '../lib/format'
import type { BackupJob, TallyCompany } from '../types/api'
import { Badge, Button, Card, ErrorState, LoadingState, PageHeader, Table } from '../components/ui'

export function TallyHistoryPage() {
  const [companyUuid, setCompanyUuid] = useState('')
  const [captureMethod, setCaptureMethod] = useState('vss')
  const [closed, setClosed] = useState(false)
  const [activity, setActivity] = useState(false)
  const [message, setMessage] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const state = useApi<{ companies: TallyCompany[]; jobs: (BackupJob & { company: string })[] }>(async () => {
    const companies = (await api.companies()).data
    const histories = await Promise.all(companies.map(async (company) => {
      const jobs = (await api.backupHistory(company.uuid)).data
      return jobs.map((job) => ({ ...job, company: company.name }))
    }))
    return { companies, jobs: histories.flat().sort((a, b) => b.created_at.localeCompare(a.created_at)) }
  }, [])

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No history.'} onRetry={state.reload} />

  async function startBackup() {
    if (!companyUuid) return
    setBusy(true)
    setError(null)
    setMessage(null)
    try {
      const response = await api.startTallyBackup(companyUuid, {
        capture_method: captureMethod,
        tally_closed_attested: closed,
        activity_detected: activity,
      })
      setMessage(`Backup job ${response.data.uuid.slice(0, 8)} created.`)
      state.reload()
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to start the backup.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <PageHeader title="Tally backup history" description="Backup jobs recorded for every configured Tally company." />
      {error ? <div className="mb-4"><ErrorState message={error} /></div> : null}
      {message ? <div className="mb-4 text-sm text-success">{message}</div> : null}

      <Card className="mb-6">
        <h2 className="mb-4 text-base font-semibold">Start a manual backup</h2>
        <div className="grid gap-4 md:grid-cols-2">
          <label className="block">
            <span className="mb-1 block text-sm font-medium">Tally company</span>
            <select value={companyUuid} onChange={(e) => setCompanyUuid(e.target.value)} className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm">
              <option value="">Select a company</option>
              {state.data.companies.map((company) => (
                <option key={company.uuid} value={company.uuid}>{company.name}</option>
              ))}
            </select>
          </label>
          <label className="block">
            <span className="mb-1 block text-sm font-medium">Capture method</span>
            <select value={captureMethod} onChange={(e) => setCaptureMethod(e.target.value)} className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm">
              <option value="vss">vss</option>
              <option value="strict_closed">strict_closed</option>
              <option value="verified_native_export">verified_native_export</option>
              <option value="plain_folder">plain_folder</option>
            </select>
          </label>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={closed} onChange={(e) => setClosed(e.target.checked)} />
            Tally is closed
          </label>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={activity} onChange={(e) => setActivity(e.target.checked)} />
            Activity detected during capture
          </label>
          <div className="md:col-span-2">
            <Button disabled={!companyUuid || busy} onClick={() => void startBackup()}>
              {busy ? 'Starting…' : 'Start backup'}
            </Button>
          </div>
        </div>
      </Card>

      <Card>
        {state.data.jobs.length === 0 ? <p className="text-sm text-muted">No Tally backups have been started.</p> : (
          <Table headings={['Company', 'Job', 'Status', 'Method', 'Tally closed', 'Activity', 'Created']}>
            {state.data.jobs.map((job) => (
              <tr key={job.uuid}>
                <td className="py-2 pr-4">{job.company}</td>
                <td className="py-2 pr-4 font-mono text-xs">{job.uuid.slice(0, 8)}</td>
                <td className="py-2 pr-4"><Badge status={job.status} /></td>
                <td className="py-2 pr-4">{job.capture_method ?? '—'}</td>
                <td className="py-2 pr-4">{job.tally_closed_attested ? 'Yes' : 'No'}</td>
                <td className="py-2 pr-4">{job.activity_detected ? 'Yes' : 'No'}</td>
                <td className="py-2">{formatDate(job.created_at)}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  )
}
