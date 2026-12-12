import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { api, ApiError } from '../lib/api'
import { Button, Card, Field, FormErrors, PageHeader } from '../components/ui'

export function ResetPasswordPage() {
  const [params] = useSearchParams()
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [message, setMessage] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]> | undefined>()
  const [busy, setBusy] = useState(false)

  const token = params.get('token') ?? ''
  const email = params.get('email') ?? ''

  async function submit(event: FormEvent) {
    event.preventDefault()
    setBusy(true)
    setError(null)
    setFields(undefined)
    try {
      await api.resetPassword({ token, email, password, password_confirmation: confirmation })
      setMessage('Password updated. You can sign in now.')
    } catch (reason) {
      if (reason instanceof ApiError) {
        setError(reason.message)
        setFields(reason.fields)
      } else {
        setError('Unable to reset the password.')
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card className="mx-auto max-w-md">
      <PageHeader title="Choose a new password" description="Use at least 12 characters with mixed case and numbers." />
      {message ? <p className="mb-4 text-sm text-success">{message}</p> : null}
      {error ? <p className="mb-4 text-sm text-danger">{error}</p> : null}
      <form onSubmit={submit} className="space-y-4">
        <Field label="New password" type="password" value={password} onChange={(event) => setPassword(event.target.value)} required minLength={12} />
        <Field label="Confirm password" type="password" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} required minLength={12} />
        <FormErrors fields={fields} />
        <Button type="submit" disabled={busy || !token || !email}>{busy ? 'Saving…' : 'Reset password'}</Button>
      </form>
      <Link to="/login" className="mt-4 block text-sm text-brand underline">Back to sign in</Link>
    </Card>
  )
}
