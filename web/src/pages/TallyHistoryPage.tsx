import { useApi } from '../hooks/useApi'
import { api } from '../lib/api'
import { formatDate } from '../lib/format'
import type { BackupJob, TallyCompany } from '../types/api'
import { Badge, Card, ErrorState, LoadingState, PageHeader, Table } from '../components/ui'

export function TallyHistoryPage() {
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

  return (
    <>
      <PageHeader title="Tally backup history" description="Backup jobs recorded for every configured Tally company." />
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
