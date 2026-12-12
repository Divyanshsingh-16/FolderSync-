import { useState } from 'react'
import { useApi } from '../hooks/useApi'
import { api, ApiError } from '../lib/api'
import { formatBytes } from '../lib/format'
import type { Checkout, Plan, Subscription } from '../types/api'
import { Badge, Button, Card, ErrorState, LoadingState, PageHeader } from '../components/ui'

export function PlansPage() {
  const [interval, setInterval] = useState<'monthly' | 'yearly'>('monthly')
  const [provider, setProvider] = useState('razorpay')
  const [checkout, setCheckout] = useState<Checkout | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState<string | null>(null)

  const plans = useApi<Plan[]>(async () => (await api.plans()).data, [])
  const subscription = useApi<Subscription>(async () => (await api.subscription()).data, [])

  async function startCheckout(plan: Plan) {
    setBusy(plan.code)
    setError(null)
    setCheckout(null)
    const current = subscription.data?.plan.code
    const intent = !current ? 'new' : current === plan.code ? 'renew' : 'upgrade'
    try {
      const response = await api.checkout({ plan_code: plan.code, provider, intent })
      setCheckout(response.data)
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to start checkout.')
    } finally {
      setBusy(null)
    }
  }

  if (plans.loading || subscription.loading) return <LoadingState />
  if (plans.error || subscription.error) return <ErrorState message={plans.error ?? subscription.error ?? 'Error'} onRetry={() => { plans.reload(); subscription.reload() }} />

  const visible = (plans.data ?? []).filter((plan) => plan.interval === interval)

  return (
    <>
      <PageHeader
        title="Subscription plans"
        description="Plans define storage, devices, retention and features. Limits are enforced on the server."
        actions={
          <div className="flex gap-2">
            <Button variant={interval === 'monthly' ? 'primary' : 'secondary'} onClick={() => setInterval('monthly')}>Monthly</Button>
            <Button variant={interval === 'yearly' ? 'primary' : 'secondary'} onClick={() => setInterval('yearly')}>Annual</Button>
          </div>
        }
      />

      {checkout ? (
        <Card className="mb-6">
          <h2 className="font-semibold">Checkout created</h2>
          <p className="mt-2 break-all text-sm text-muted">
            Provider: {checkout.provider} · Reference: {checkout.checkout_id} · Key: {checkout.public_key || 'not configured'}
          </p>
          <p className="mt-2 text-sm">Amount: {(checkout.amount / 100).toFixed(2)} {checkout.currency}</p>
          {checkout.checkout_url ? (
            <a href={checkout.checkout_url} className="mt-3 inline-block text-sm text-brand underline">
              Continue to secure payment
            </a>
          ) : (
            <p className="mt-3 text-sm text-amber-700">Payment provider is not configured; no checkout URL is available.</p>
          )}
        </Card>
      ) : null}
      {error ? <div className="mb-6"><ErrorState message={error} /></div> : null}

      <div className="mb-6 flex items-center gap-3">
        <label className="text-sm font-medium" htmlFor="provider">Payment provider</label>
        <select
          id="provider"
          value={provider}
          onChange={(event) => setProvider(event.target.value)}
          className="rounded-md border border-line bg-surface px-3 py-2 text-sm"
        >
          <option value="razorpay">Razorpay (India)</option>
          <option value="stripe">Stripe (international)</option>
        </select>
      </div>

      <div className="grid gap-4 md:grid-cols-3">
        {visible.map((plan) => (
          <Card key={plan.code} className="flex flex-col">
            <div className="flex items-center justify-between">
              <h2 className="text-lg font-semibold">{plan.name}</h2>
              {subscription.data?.plan.code === plan.code ? <Badge status="current" /> : null}
            </div>
            <p className="mt-3 text-2xl font-semibold">{plan.price} {plan.currency}</p>
            <p className="text-sm text-muted">/{plan.interval === 'yearly' ? 'year' : 'month'}</p>
            <ul className="mt-4 flex-1 space-y-1 text-sm text-ink">
              <li>{formatBytes(plan.storage_bytes)} storage</li>
              <li>{plan.max_devices} computers</li>
              <li>{plan.max_backup_sets} backup sets</li>
              <li>{plan.retention_days}-day retention</li>
              <li>{Object.entries(plan.features).filter(([, enabled]) => enabled).map(([name]) => name).join(', ')}</li>
            </ul>
            <Button className="mt-6" disabled={busy === plan.code} onClick={() => void startCheckout(plan)}>
              {busy === plan.code ? 'Preparing…' : 'Choose plan'}
            </Button>
          </Card>
        ))}
      </div>
    </>
  )
}
