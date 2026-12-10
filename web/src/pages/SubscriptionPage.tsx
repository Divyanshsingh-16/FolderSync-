import { useState } from 'react'
import { useApi } from '../hooks/useApi'
import { api, ApiError } from '../lib/api'
import { formatBytes, formatDate } from '../lib/format'
import type { Subscription } from '../types/api'
import { Badge, Button, Card, ErrorState, LoadingState, PageHeader, StatCard } from '../components/ui'

export function SubscriptionPage() {
  const state = useApi<Subscription>(async () => (await api.subscription()).data, [])
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  async function act(action: 'cancel' | 'resume') {
    setBusy(true)
    setError(null)
    try {
      if (action === 'cancel') await api.cancelSubscription(false)
      else await api.resumeSubscription()
      state.reload()
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to update the subscription.')
    } finally {
      setBusy(false)
    }
  }

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No subscription.'} onRetry={state.reload} />

  const subscription = state.data

  return (
    <>
      <PageHeader title="Subscription" description="Plan, billing period and renewal state." />
      {error ? <div className="mb-4"><ErrorState message={error} /></div> : null}

      <div className="mb-6 flex flex-wrap gap-4">
        <StatCard label="Plan" value={subscription.plan.name} />
        <StatCard label="Status" value={subscription.status.replaceAll('_', ' ')} note={subscription.allows_new_backups ? 'Backups allowed' : 'Backups paused'} />
        <StatCard label="Storage quota" value={formatBytes(subscription.plan.storage_bytes)} note={subscription.usage ? `${formatBytes(subscription.usage.used_bytes)} used` : undefined} />
        <StatCard label="Period ends" value={formatDate(subscription.current_period_end)} />
      </div>

      <Card>
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h2 className="text-base font-semibold">{subscription.plan.name}</h2>
            <p className="mt-1 text-sm text-muted">
              Trial ends {formatDate(subscription.trial_ends_at)} · Renewal {formatDate(subscription.current_period_end)}
            </p>
            <div className="mt-2"><Badge status={subscription.status} /></div>
          </div>
          <div className="flex gap-2">
            {subscription.cancel_at_period_end ? (
              <Button disabled={busy} onClick={() => void act('resume')}>Resume subscription</Button>
            ) : (
              <Button variant="secondary" disabled={busy} onClick={() => void act('cancel')}>Cancel at period end</Button>
            )}
          </div>
        </div>
      </Card>
    </>
  )
}
