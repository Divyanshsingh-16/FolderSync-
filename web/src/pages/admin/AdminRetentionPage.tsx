import { useApi } from '../../hooks/useApi'
import { api } from '../../lib/api'
import type { ApiList } from '../../types/api'
import { Card, ErrorState, LoadingState, PageHeader, Table } from '../../components/ui'

export function AdminRetentionPage() {
  const state = useApi<ApiList<Record<string, unknown>>>(async () => api.adminRetention(), [])

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No policies.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader title="Retention policies" description="Configured daily/weekly/monthly counts and maximum age per workspace. Legal holds always win." />
      <Card>
        {state.data.data.length === 0 ? <p className="text-sm text-muted">No retention policies are configured.</p> : (
          <Table headings={['Workspace', 'Company ID', 'Daily', 'Weekly', 'Monthly', 'Max age']}>
            {state.data.data.map((policy, index) => (
              <tr key={index}>
                <td className="py-2 pr-4">{String((policy.tenant as { name?: string } | undefined)?.name ?? policy.tenant_id ?? '—')}</td>
                <td className="py-2 pr-4">{String(policy.tally_company_id ?? 'Global')}</td>
                <td className="py-2 pr-4">{String(policy.daily_count ?? '')}</td>
                <td className="py-2 pr-4">{String(policy.weekly_count ?? '')}</td>
                <td className="py-2 pr-4">{String(policy.monthly_count ?? '')}</td>
                <td className="py-2">{String(policy.max_age_days ?? '')}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  )
}
