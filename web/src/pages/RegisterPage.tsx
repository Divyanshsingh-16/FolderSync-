import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { Button, Card, Field, PageHeader } from '../components/ui'

export function RegisterPage() {
  const { user, register } = useAuth()
  const navigate = useNavigate()
  const [form, setForm] = useState({
    name: '', company_name: '', email: '', password: '', password_confirmation: '', timezone: 'Asia/Kolkata',
  })
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  if (user) return <Navigate to="/dashboard" replace />

  function update(key: keyof typeof form, value: string) {
    setForm((current) => ({ ...current, [key]: value }))
  }

  async function submit(event: FormEvent) {
    event.preventDefault()
    if (form.password !== form.password_confirmation) {
      setError('Passwords do not match.')
      return
    }
    setBusy(true)
    setError(null)
    try {
      await register(form)
      navigate('/dashboard')
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Unable to create the account.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="mx-auto max-w-xl py-12">
      <PageHeader title="Create your account" description="A workspace and trial subscription are created for your business." />
      <Card>
        <form onSubmit={submit} className="space-y-4">
          <Field label="Your name" value={form.name} onChange={(e) => update('name', e.target.value)} required />
          <Field label="Company name" value={form.company_name} onChange={(e) => update('company_name', e.target.value)} required />
          <Field label="Email" type="email" value={form.email} onChange={(e) => update('email', e.target.value)} required autoComplete="email" />
          <Field label="Password" type="password" value={form.password} onChange={(e) => update('password', e.target.value)} required minLength={12} autoComplete="new-password" />
          <Field label="Confirm password" type="password" value={form.password_confirmation} onChange={(e) => update('password_confirmation', e.target.value)} required autoComplete="new-password" />
          <Field label="Timezone" value={form.timezone} onChange={(e) => update('timezone', e.target.value)} required />
          {error ? <p className="text-sm text-danger" role="alert">{error}</p> : null}
          <Button type="submit" disabled={busy} className="w-full">{busy ? 'Creating account…' : 'Create account'}</Button>
        </form>
        <p className="mt-4 text-sm text-muted">
          Already registered? <Link className="text-brand underline" to="/login">Sign in</Link>
        </p>
      </Card>
    </div>
  )
}
