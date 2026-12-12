import type { ButtonHTMLAttributes, InputHTMLAttributes, ReactNode } from 'react'
import { statusTone } from '../lib/format'

export function PageHeader({ title, description, actions }: { title: string; description?: string; actions?: ReactNode }) {
  return (
    <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 className="text-2xl font-semibold text-ink">{title}</h1>
        {description ? <p className="mt-1 max-w-2xl text-sm text-muted">{description}</p> : null}
      </div>
      {actions}
    </header>
  )
}

export function Card({ children, className = '' }: { children: ReactNode; className?: string }) {
  return <section className={`rounded-lg border border-line bg-surface p-6 ${className}`}>{children}</section>
}

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & { variant?: 'primary' | 'secondary' | 'danger' }

export function Button({ variant = 'primary', className = '', ...props }: ButtonProps) {
  const tones = {
    primary: 'bg-brand text-white hover:bg-blue-700',
    secondary: 'border border-line bg-surface text-ink hover:bg-canvas',
    danger: 'bg-danger text-white hover:bg-red-800',
  }
  return (
    <button
      {...props}
      className={`rounded-md px-4 py-2 text-sm font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-50 ${tones[variant]} ${className}`}
    />
  )
}

type FieldProps = InputHTMLAttributes<HTMLInputElement> & { label: string }

export function Field({ label, ...props }: FieldProps) {
  return (
    <label className="block">
      <span className="mb-1 block text-sm font-medium text-ink">{label}</span>
      <input
        {...props}
        className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink outline-none focus:border-brand"
      />
    </label>
  )
}

export function FormErrors({ fields }: { fields?: Record<string, string[]> }) {
  if (!fields || Object.keys(fields).length === 0) return null
  return (
    <div className="rounded-md bg-red-50 p-3 text-xs text-danger" role="alert">
      {Object.entries(fields).map(([field, messages]) => (
        <p key={field}><span className="font-medium">{field}:</span> {messages.join(' ')}</p>
      ))}
    </div>
  )
}

export function Badge({ status }: { status: string }) {
  const tone = statusTone(status)
  const tones = {
    success: 'bg-green-50 text-success ring-green-200',
    warning: 'bg-amber-50 text-amber-800 ring-amber-200',
    danger: 'bg-red-50 text-danger ring-red-200',
    neutral: 'bg-slate-50 text-muted ring-slate-200',
  }
  return (
    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ${tones[tone]}`}>
      {status.replaceAll('_', ' ')}
    </span>
  )
}

export function StatCard({ label, value, note }: { label: string; value: string; note?: string }) {
  return (
    <Card className="min-w-48">
      <p className="text-xs font-medium uppercase tracking-wide text-muted">{label}</p>
      <p className="mt-2 text-xl font-semibold text-ink">{value}</p>
      {note ? <p className="mt-1 text-xs text-muted">{note}</p> : null}
    </Card>
  )
}

export function LoadingState() {
  return <p className="py-8 text-center text-sm text-muted" role="status">Loading…</p>
}

export function EmptyState({ message }: { message: string }) {
  return <p className="py-8 text-center text-sm text-muted">{message}</p>
}

export function ErrorState({ message, onRetry }: { message: string; onRetry?: () => void }) {
  return (
    <div className="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-danger" role="alert">
      <p>{message}</p>
      {onRetry ? (
        <Button variant="secondary" className="mt-3" onClick={onRetry}>Try again</Button>
      ) : null}
    </div>
  )
}

export function QueryState({
  loading,
  error,
  onRetry,
  empty,
  children,
}: {
  loading: boolean
  error: string | null
  onRetry: () => void
  empty?: boolean
  children: ReactNode
}) {
  if (loading) return <LoadingState />
  if (error) return <ErrorState message={error} onRetry={onRetry} />
  if (empty) return <EmptyState message="No records to display yet." />
  return <>{children}</>
}

export function Table({ headings, children }: { headings: string[]; children: ReactNode }) {
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-left text-sm">
        <thead>
          <tr className="border-b border-line text-xs uppercase tracking-wide text-muted">
            {headings.map((heading) => <th key={heading} className="py-2 pr-4 font-medium">{heading}</th>)}
          </tr>
        </thead>
        <tbody className="divide-y divide-line">{children}</tbody>
      </table>
    </div>
  )
}
