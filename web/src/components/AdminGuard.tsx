import { Link, Outlet } from 'react-router-dom'
import { useApi } from '../hooks/useApi'
import { api } from '../lib/api'
import type { AdminIdentity } from '../types/api'
import { AdminLayout } from './AdminLayout'
import { LoadingState } from './ui'

export function AdminGuard() {
  const identity = useApi<AdminIdentity>(async () => (await api.adminMe()).data, [])

  if (identity.loading) return <LoadingState />

  if (identity.error || !identity.data?.role) {
    return (
      <div className="mx-auto max-w-lg py-20 text-center">
        <h1 className="text-xl font-semibold">Staff access required</h1>
        <p className="mt-2 text-sm text-muted">{identity.error ?? 'This account is not a staff member.'}</p>
        <Link className="mt-4 inline-block text-brand underline" to="/dashboard">Return to the customer portal</Link>
      </div>
    )
  }

  return (
    <AdminLayout>
      <Outlet />
    </AdminLayout>
  )
}
