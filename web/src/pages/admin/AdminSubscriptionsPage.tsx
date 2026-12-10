import { useApi } from '../../hooks/useApi'
import { api } from '../../lib/api'
import { formatDate } from '../../lib/format'
import type { Paginated, Subscription } from '../../types/api'
import { Badge, Card, ErrorState, LoadingState, PageHeader, Table } from '../../components/ui'

export function AdminSubscriptionsPage() {
  const state = useApi<Paginated<Subscription>>(async () => api.adminSubscriptions(), [])

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No subscriptions.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader title="Subscriptions" description="Billing state across all workspaces." />
      <Card>
        <Table headings={['Workspace', 'Plan', 'Status', 'Period ends', 'Trial ends', 'Cancel at period end']}>
          {state.data.data.map((subscription) => (
            <tr key={subscription.uuid}>
              <td className="py-2 pr-4">{subscription.uuid.slice(0, 8)}</td>
              <td className="py-2 pr-4">{subscription.plan?.name ?? '—'}</td>
              <td className="py-2 pr-4"><Badge status={subscription.status} /></td>
              <td className="py-2 pr-4">{formatDate(subscription.current_period_end)}</td>
              <td className="py-2 pr-4">{formatDate(subscription.trial_ends_at)}</td>
              <td className="py-2">{subscription.cancel_at_period_end ? 'Yes' : 'No'}</td>
            </tr>
          ))}
        </Table>
      </Card>
    </>
  )
}
