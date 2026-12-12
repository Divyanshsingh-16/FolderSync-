import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { api, ApiError } from '../lib/api'
import { Button, Card, Field, FormErrors, PageHeader } from '../components/ui'

export function ForgotPasswordPage() {
  const [email, setEmail] = useState('')
  const [message, setMessage] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]> | undefined>()
  const [busy, setBusy] = useState(false)

  async function submit(event: FormEvent) {
    event.preventDefault()
    setBusy(true)
    setError(null)
    setFields(undefined)
    try {
      await api.forgotPassword(email)
      setMessage('If the account exists, a reset link has been sent.')
    } catch (reason) {
      if (reason instanceof ApiError) {
        setError(reason.message)
        setFields(reason.fields)
      } else {
        setError('Unable to request a reset link.')
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card className="mx-auto max-w-md">
      <PageHeader title="Reset password" description="Enter your account email to receive a reset link." />
      {message ? <p className="mb-4 text-sm text-success">{message}</p> : null}
      {error ? <p className="mb-4 text-sm text-danger">{error}</p> : null}
      <form onSubmit={submit} className="space-y-4">
        <Field label="Email" type="email" value={email} onChange={(event) => setEmail(event.target.value)} required />
        <FormErrors fields={fields} />
        <Button type="submit" disabled={busy}>{busy ? 'Sending…' : 'Send reset link'}</Button>
      </form>
      <Link to="/login" className="mt-4 block text-sm text-brand underline">Back to sign in</Link>
    </Card>
  )
}
