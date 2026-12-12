import { useCallback, useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { api } from '../lib/api'
import { Button, Card, PageHeader } from '../components/ui'

export function AcceptInvitationPage() {
  const { token = '' } = useParams()
  const navigate = useNavigate()
  const [message, setMessage] = useState('Accepting invitation…')

  const accept = useCallback(async () => {
    try {
      await api.acceptInvitation(token)
      setMessage('Invitation accepted.')
      navigate('/dashboard')
    } catch {
      setMessage('Unable to accept this invitation. It may be invalid or expired.')
    }
  }, [navigate, token])

  useEffect(() => { void accept() }, [accept])

  return (
    <Card className="mx-auto max-w-md">
      <PageHeader title="Workspace invitation" />
      <p className="text-sm text-ink">{message}</p>
      <Button className="mt-4" onClick={() => void accept()}>Try again</Button>
    </Card>
  )
}
