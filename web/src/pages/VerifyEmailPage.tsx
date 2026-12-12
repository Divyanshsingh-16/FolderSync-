import { useCallback, useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { api } from '../lib/api'
import { Button, Card, PageHeader } from '../components/ui'

export function VerifyEmailPage() {
  const [params] = useSearchParams()
  const [message, setMessage] = useState('Verifying your email…')
  const id = params.get('id') ?? ''
  const hash = params.get('hash') ?? ''

  const verify = useCallback(async () => {
    if (!id || !hash) {
      setMessage('This verification link is invalid.')
      return
    }
    try {
      await api.verifyEmail(id, hash)
      setMessage('Email verified successfully.')
    } catch {
      setMessage('Unable to verify this link. It may have expired.')
    }
  }, [id, hash])

  async function resend() {
    try {
      await api.resendVerification()
      setMessage('A new verification link has been sent.')
    } catch {
      setMessage('Unable to resend the verification link.')
    }
  }

  useEffect(() => { void verify() }, [verify])

  return (
    <Card className="mx-auto max-w-md">
      <PageHeader title="Email verification" />
      <p className="text-sm text-ink">{message}</p>
      <Button variant="secondary" className="mt-4" onClick={() => void resend()}>Resend verification link</Button>
    </Card>
  )
}
