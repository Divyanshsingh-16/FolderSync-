import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { api } from '../lib/api'
import { Button, Card, PageHeader } from '../components/ui'

export function VerifyEmailPage() {
  const [params] = useSearchParams()
  const [message, setMessage] = useState('Use the button below to verify your email address.')
  const [busy, setBusy] = useState(false)
  const id = params.get('id') ?? ''
  const hash = params.get('hash') ?? ''

  async function verify() {
    if (!id || !hash) {
      setMessage('This verification link is invalid.')
      return
    }
    setBusy(true)
    try {
      await api.verifyEmail(id, hash)
      setMessage('Email verified successfully.')
    } catch {
      setMessage('Unable to verify this link. It may have expired.')
    } finally {
      setBusy(false)
    }
  }

  async function resend() {
    setBusy(true)
    try {
      await api.resendVerification()
      setMessage('A new verification link has been sent.')
    } catch {
      setMessage('Unable to resend the verification link.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card className="mx-auto max-w-md">
      <PageHeader title="Email verification" />
      <p className="text-sm text-ink">{message}</p>
      <div className="mt-4 flex flex-wrap gap-2">
        <Button disabled={busy || !id || !hash} onClick={() => void verify()}>{busy ? 'Verifying…' : 'Verify email'}</Button>
        <Button variant="secondary" disabled={busy} onClick={() => void resend()}>Resend verification link</Button>
      </div>
    </Card>
  )
}
