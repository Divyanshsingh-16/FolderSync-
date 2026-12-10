import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { useApi } from '../hooks/useApi'
import { api } from '../lib/api'
import type { AdminIdentity } from '../types/api'
const links = [
  { to: '/admin', label: 'Overview', end: true },
  { to: '/admin/customers', label: 'Customers' },
  { to: '/admin/subscriptions', label: 'Subscriptions' },
  { to: '/admin/plans', label: 'Plans' },
  { to: '/admin/devices', label: 'Devices' },
  { to: '/admin/failed-jobs', label: 'Failed operations' },
  { to: '/admin/audit', label: 'Audit log' },
  { to: '/admin/retention', label: 'Retention policies' },
]

export function AdminLayout({ children }: { children: ReactNode }) {
  const identity = useApi<AdminIdentity>(async () => (await api.adminMe()).data, [])

  return (
    <div className="flex min-h-screen">
      <aside className="w-64 shrink-0 border-r border-line bg-surface p-5">
        <div className="mb-8">
          <p className="text-lg font-semibold text-ink">FolderSync Admin</p>
          <p className="text-xs text-muted">Operations console</p>
        </div>
        <nav className="flex flex-col gap-1" aria-label="Admin navigation">
          {links.map((link) => (
            <Link key={link.to} to={link.to} className="rounded-md px-3 py-2 text-sm text-ink hover:bg-canvas">
              {link.label}
            </Link>
          ))}
          <Link to="/dashboard" className="mt-6 rounded-md px-3 py-2 text-sm text-brand hover:bg-blue-50">
            Back to customer portal
          </Link>
        </nav>
      </aside>
      <div className="min-w-0 flex-1">
        <header className="flex items-center justify-between border-b border-line bg-surface px-8 py-4">
          <p className="text-sm text-muted">
            {identity.loading ? 'Loading staff identity…' : `${identity.data?.name ?? ''} · ${identity.data?.role ?? ''}`}
          </p>
        </header>
        <main className="p-8">{children}</main>
      </div>
    </div>
  )
}
