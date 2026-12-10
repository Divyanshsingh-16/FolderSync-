import { useState } from 'react'
import type { FormEvent } from 'react'
import { useApi } from '../hooks/useApi'
import { api, ApiError } from '../lib/api'
import { formatDate } from '../lib/format'
import type { FolderConfig, Snapshot } from '../types/api'
import { Badge, Button, Card, ErrorState, Field, LoadingState, PageHeader, Table } from '../components/ui'

function split(value: string): string[] {
  return value.split(',').map((item) => item.trim()).filter(Boolean)
}

export function FolderConfigsPage() {
  const state = useApi<FolderConfig[]>(async () => (await api.folders()).data, [])
  const [name, setName] = useState('')
  const [path, setPath] = useState('')
  const [mode, setMode] = useState<'backup' | 'sync'>('backup')
  const [include, setInclude] = useState('')
  const [exclude, setExclude] = useState('')
  const [extensions, setExtensions] = useState('')
  const [cron, setCron] = useState('')
  const [timezone, setTimezone] = useState('Asia/Kolkata')
  const [error, setError] = useState<string | null>(null)
  const [message, setMessage] = useState<string | null>(null)
  const [busy, setBusy] = useState<string | null>(null)
  const [versions, setVersions] = useState<{ uuid: string; items: Snapshot[] } | null>(null)

  async function create(event: FormEvent) {
    event.preventDefault()
    setBusy('create')
    setError(null)
    setMessage(null)
    try {
      await api.createFolder({
        name,
        path,
        mode,
        include_rules: split(include),
        exclude_rules: split(exclude),
        extension_filters: split(extensions),
        cron_expression: cron || undefined,
        timezone,
      })
      setName('')
      setPath('')
      setInclude('')
      setExclude('')
      setExtensions('')
      setCron('')
      setMessage('Folder configuration created.')
      state.reload()
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to create the folder configuration.')
    } finally {
      setBusy(null)
    }
  }

  async function action(folder: FolderConfig, type: 'backup' | 'toggle' | 'delete' | 'versions') {
    setBusy(folder.uuid)
    setError(null)
    setMessage(null)
    try {
      if (type === 'backup') {
        const job = await api.startFolderBackup(folder.uuid)
        setMessage(`Backup job ${job.data.uuid.slice(0, 8)} created.`)
      } else if (type === 'toggle') {
        await api.updateFolder(folder.uuid, { enabled: !folder.enabled })
        state.reload()
      } else if (type === 'delete') {
        await api.deleteFolder(folder.uuid)
        state.reload()
      } else {
        const result = await api.folderVersions(folder.uuid)
        setVersions({ uuid: folder.uuid, items: result.data })
      }
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Operation failed.')
    } finally {
      setBusy(null)
    }
  }

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No folders.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader
        title="General folder backups"
        description="Backup-only configurations preserve immutable recovery points. Sync configurations detect conflicts before transferring anything."
      />
      {error ? <div className="mb-4"><ErrorState message={error} /></div> : null}
      {message ? <div className="mb-4 text-sm text-success">{message}</div> : null}

      <Card className="mb-6">
        <h2 className="mb-4 text-base font-semibold">Add a folder</h2>
        <form onSubmit={create} className="grid gap-4 md:grid-cols-2">
          <Field label="Name" value={name} onChange={(e) => setName(e.target.value)} required />
          <Field label="Absolute folder path" value={path} onChange={(e) => setPath(e.target.value)} required />
          <label className="block">
            <span className="mb-1 block text-sm font-medium">Mode</span>
            <select value={mode} onChange={(e) => setMode(e.target.value as 'backup' | 'sync')} className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm">
              <option value="backup">Backup only</option>
              <option value="sync">Two-way sync</option>
            </select>
          </label>
          <Field label="Cron (HH MM * * *, optional)" value={cron} onChange={(e) => setCron(e.target.value)} />
          <Field label="Timezone" value={timezone} onChange={(e) => setTimezone(e.target.value)} />
          <Field label="Include globs (comma separated)" value={include} onChange={(e) => setInclude(e.target.value)} />
          <Field label="Exclude globs" value={exclude} onChange={(e) => setExclude(e.target.value)} />
          <Field label="Extension filters" value={extensions} onChange={(e) => setExtensions(e.target.value)} />
          <div className="md:col-span-2">
            <Button type="submit" disabled={busy === 'create'}>{busy === 'create' ? 'Creating…' : 'Add folder'}</Button>
          </div>
        </form>
      </Card>

      <Card>
        <Table headings={['Name', 'Mode', 'Path', 'Schedule', 'Status', 'Actions']}>
          {state.data.map((folder) => (
            <tr key={folder.uuid}>
              <td className="py-2 pr-4">{folder.name}</td>
              <td className="py-2 pr-4">{folder.mode}</td>
              <td className="py-2 pr-4 text-xs text-muted">{folder.uuid.slice(0, 8)}</td>
              <td className="py-2 pr-4">{folder.cron_expression ?? 'Manual'}</td>
              <td className="py-2 pr-4"><Badge status={folder.enabled ? 'active' : 'paused'} /></td>
              <td className="py-2">
                <div className="flex flex-wrap gap-2">
                  <Button variant="secondary" disabled={busy === folder.uuid} onClick={() => void action(folder, 'backup')}>Back up</Button>
                  <Button variant="secondary" disabled={busy === folder.uuid} onClick={() => void action(folder, 'versions')}>Versions</Button>
                  <Button variant="secondary" disabled={busy === folder.uuid} onClick={() => void action(folder, 'toggle')}>
                    {folder.enabled ? 'Disable' : 'Enable'}
                  </Button>
                  <Button variant="danger" disabled={busy === folder.uuid} onClick={() => void action(folder, 'delete')}>Delete</Button>
                </div>
              </td>
            </tr>
          ))}
        </Table>
        {state.data.length === 0 ? <p className="mt-4 text-sm text-muted">No folder configurations yet.</p> : null}
      </Card>

      {versions ? (
        <Card className="mt-6">
          <h2 className="mb-4 text-base font-semibold">Recovery points</h2>
          {versions.items.length === 0 ? <p className="text-sm text-muted">No snapshots for this folder yet.</p> : (
            <Table headings={['Snapshot', 'Status', 'Files', 'Size', 'Created']}>
              {versions.items.map((snapshot) => (
                <tr key={snapshot.uuid}>
                  <td className="py-2 pr-4 font-mono text-xs">{snapshot.uuid.slice(0, 8)}</td>
                  <td className="py-2 pr-4"><Badge status={snapshot.status} /></td>
                  <td className="py-2 pr-4">{snapshot.file_count}</td>
                  <td className="py-2 pr-4">{snapshot.total_bytes}</td>
                  <td className="py-2">{formatDate(snapshot.created_at)}</td>
                </tr>
              ))}
            </Table>
          )}
        </Card>
      ) : null}
    </>
  )
}
