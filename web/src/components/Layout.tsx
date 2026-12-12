import { NavLink, useNavigate } from 'react-router-dom'
import { useState } from 'react'
import type { ReactNode } from 'react'
import { useAuth } from '../context/AuthContext'
import { Button } from './ui'

const links = [
  { to: '/dashboard', label: 'Dashboard' },
  { to: '/plans', label: 'Subscription plans' },
  { to: '/subscription', label: 'Subscription' },
  { to: '/payments', label: 'Payment history' },
  { to: '/devices', label: 'Computers' },
  { to: '/tally-history', label: 'Tally backups' },
  { to: '/schedules', label: 'Backup schedules' },
  { to: '/folders', label: 'Folder configuration' },
  { to: '/folder-history', label: 'Folder backups' },
  { to: '/sync-conflicts', label: 'Sync conflicts' },
  { to: '/restores', label: 'Restores' },
  { to: '/storage', label: 'Storage usage' },
  { to: '/settings', label: 'Account settings' },
]

export function Layout({ children }: { children: ReactNode }) {
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const [menuOpen, setMenuOpen] = useState(false)

  return (
    <div className="flex min-h-screen">
      <aside className={`${menuOpen ? 'translate-x-0' : '-translate-x-full'} fixed inset-y-0 left-0 z-40 w-64 shrink-0 border-r border-line bg-surface p-5 transition-transform md:static md:translate-x-0`}>
        <button type="button" className="mb-4 text-sm text-muted md:hidden" onClick={() => setMenuOpen(false)}>Close menu</button>
        <div className="mb-8">
          <p className="text-lg font-semibold text-ink">FolderSync</p>
          <p className="text-xs text-muted">Backup and recovery</p>
        </div>
        <nav className="flex flex-col gap-1" aria-label="Main navigation">
          {links.map((link) => (
            <NavLink
              key={link.to}
              to={link.to}
              onClick={() => setMenuOpen(false)}
              className={({ isActive }) =>
                `block rounded-md px-3 py-2 text-sm ${isActive ? 'bg-blue-50 font-medium text-brand' : 'text-ink hover:bg-canvas'}`
              }
            >
              {link.label}
            </NavLink>
          ))}
        </nav>
      </aside>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex items-center justify-between border-b border-line bg-surface px-4 py-4 md:px-8">
          <button type="button" className="rounded-md border border-line px-3 py-2 text-sm md:hidden" onClick={() => setMenuOpen(true)}>Menu</button>
          <div>
            <p className="text-sm font-medium text-ink">{user?.name ?? 'Account'}</p>
            <p className="text-xs text-muted">{user?.email ?? ''}</p>
          </div>
          <Button
            variant="secondary"
            onClick={async () => {
              await logout()
              navigate('/login')
            }}
          >
            Sign out
          </Button>
        </header>
        <main className="flex-1 p-4 md:p-8">{children}</main>
      </div>
    </div>
  )
}
