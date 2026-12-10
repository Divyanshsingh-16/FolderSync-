export function formatBytes(bytes: number): string {
  if (!bytes || bytes <= 0) return '0 B'
  const units = ['B', 'KB', 'MB', 'GB', 'TB']
  let value = bytes
  let index = 0
  while (value >= 1024 && index < units.length - 1) {
    value /= 1024
    index += 1
  }
  return `${value.toFixed(value >= 10 ? 0 : 1)} ${units[index]}`
}

export function formatDate(value: string | null | undefined): string {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  return date.toLocaleString()
}

export function statusTone(status: string): 'success' | 'warning' | 'danger' | 'neutral' {
  const value = status.toLowerCase()
  if (['active', 'completed', 'succeeded', 'trialing', 'available', 'replicated'].includes(value)) return 'success'
  if (['open', 'uploading', 'pending', 'past_due', 'preparing'].includes(value)) return 'warning'
  if (['failed', 'expired', 'canceled', 'revoked', 'corrupt'].includes(value)) return 'danger'
  return 'neutral'
}
