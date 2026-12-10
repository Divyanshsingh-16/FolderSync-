import { useState } from 'react'
import type { FormEvent } from 'react'
import { useAuth } from '../context/AuthContext'
import { useApi } from '../hooks/useApi'
import { api, ApiError } from '../lib/api'
import { formatDate } from '../lib/format'
import type { BillingEvent, User } from '../types/api'
import { Button, Card, ErrorState, Field, LoadingState, PageHeader, Table } from '../components/ui'

export function SettingsPage() {
  const { user, refresh } = useAuth()
  const profile = useApi<User>(async () => (await api.me()).data, [])
  const events = useApi<BillingEvent[]>(async () => (await api.billingEvents()).data, [])
  const [name, setName] = useState(user?.name ?? '')
  const [email, setEmail] = useState(user?.email ?? '')
  const [message, setMessage] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  async function save(event: FormEvent) {
    event.preventDefault()
    setBusy(true)
    setError(null)
    setMessage(null)
    try {
      await api.updateProfile({ name, email })
      await refresh()
      profile.reload()
      setMessage('Profile updated.')
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to update the profile.')
    } finally {
      setBusy(false)
    }
  }

  if (profile.loading) return <LoadingState />

  return (
    <>
      <PageHeader title="Account settings" description="Profile details and the auditable billing history for this workspace." />
      <Card>
        <h2 className="mb-4 text-base font-semibold">Profile</h2>
        <form onSubmit={save} className="grid max-w-xl gap-4">
          <Field label="Name" value={name} onChange={(event) => setName(event.target.value)} required />
          <Field label="Email" type="email" value={email} onChange={(event) => setEmail(event.target.value)} required />
          {error ? <ErrorState message={error} /> : null}
          {message ? <p className="text-sm text-success">{message}</p> : null}
          <Button type="submit" disabled={busy} className="justify-self-start">{busy ? 'Saving…' : 'Save changes'}</Button>
        </form>
      </Card>

      <Card className="mt-6">
        <h2 className="mb-4 text-base font-semibold">Billing history</h2>
        {events.loading ? <LoadingState /> : events.error ? <ErrorState message={events.error} onRetry={events.reload} /> : (
          events.data && events.data.length > 0 ? (
            <Table headings={['Event', 'Details', 'Date']}>
              {events.data.map((event, index) => (
                <tr key={`${event.type}-${index}`}>
                  <td className="py-2 pr-4">{event.type.replaceAll('_', ' ')}</td>
                  <td className="py-2 pr-4 text-xs text-muted">{JSON.stringify(event.payload ?? {})}</td>
                  <td className="py-2">{formatDate(event.created_at)}</td>
                </tr>
              ))}
            </Table>
          ) : <p className="text-sm text-muted">No billing events yet.</p>
        )}
      </Card>
    </>
  )
}
