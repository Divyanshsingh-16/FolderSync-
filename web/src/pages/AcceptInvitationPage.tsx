import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { api } from '../lib/api'
import { Button, Card, PageHeader } from '../components/ui'

export function AcceptInvitationPage() {
  const { token = '' } = useParams()
  const navigate = useNavigate()
  const [message, setMessage] = useState('Review the invitation below to join this workspace.')
  const [busy, setBusy] = useState(false)

  async function accept() {
    setBusy(true)
    try {
      await api.acceptInvitation(token)
      setMessage('Invitation accepted.')
      navigate('/dashboard')
    } catch {
      setMessage('Unable to accept this invitation. It may be invalid or expired.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card className="mx-auto max-w-md">
      <PageHeader title="Workspace invitation" />
      <p className="text-sm text-ink">{message}</p>
      <Button className="mt-4" disabled={busy || !token} onClick={() => void accept()}>
        {busy ? 'Accepting…' : 'Accept invitation'}
      </Button>
    </Card>
  )
}
