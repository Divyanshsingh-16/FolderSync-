import { useState } from 'react'
import { useApi } from '../hooks/useApi'
import { api, ApiError } from '../lib/api'
import { formatDate } from '../lib/format'
import type { FolderSyncConflict, FolderSyncRun } from '../types/api'
import { Badge, Button, Card, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, Table } from '../components/ui'

export function SyncConflictsPage() {
  const state = useApi(async () => ({ folders: (await api.folders()).data }), [])
  const [folderUuid, setFolderUuid] = useState('')
  const [conflicts, setConflicts] = useState<FolderSyncConflict[]>([])
  const [runs, setRuns] = useState<FolderSyncRun[]>([])
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]> | undefined>()
  const [busy, setBusy] = useState(false)

  async function load(uuid: string) {
    setFolderUuid(uuid)
    setConflicts([])
    setRuns([])
    if (!uuid) return
    setBusy(true)
    setError(null)
    try {
      const [conflictResult, runResult] = await Promise.all([
        api.folderConflicts(uuid),
        api.folderSyncRuns(uuid),
      ])
      setConflicts(conflictResult.data)
      setRuns(runResult.data)
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to load sync state.')
    } finally {
      setBusy(false)
    }
  }

  async function resolve(conflict: FolderSyncConflict, resolution: 'keep_local' | 'keep_remote' | 'later_version') {
    setBusy(true)
    setError(null)
    setFields(undefined)
    try {
      await api.resolveConflict(folderUuid, conflict.uuid, resolution)
      await load(folderUuid)
    } catch (reason) {
      if (reason instanceof ApiError) {
        setError(reason.message)
        setFields(reason.fields)
      } else {
        setError('Unable to resolve the conflict.')
      }
    } finally {
      setBusy(false)
    }
  }

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'Unable to load folders.'} onRetry={state.reload} />

  const folder = state.data.folders.find((item) => item.uuid === folderUuid)
  const pending = conflicts.filter((conflict) => conflict.resolution === null)

  return (
    <>
      <PageHeader title="Sync conflicts" description="Review two-way sync conflicts and choose which version to keep." />
      {error ? <div className="mb-4"><ErrorState message={error} /></div> : null}

      <Card className="mb-6">
        <label className="block">
          <span className="mb-1 block text-sm font-medium">Sync folder</span>
          <select
            value={folderUuid}
            onChange={(event) => void load(event.target.value)}
            className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm"
          >
            <option value="">Select a folder</option>
            {state.data.folders.filter((item) => item.mode === 'sync').map((item) => (
              <option key={item.uuid} value={item.uuid}>{item.name} — {item.path}</option>
            ))}
          </select>
        </label>
        {folder ? <p className="mt-2 text-xs text-muted">{folder.path}</p> : null}
        {state.data.folders.length === 0 ? <EmptyState message="No sync folders are configured." /> : null}
      </Card>

      <Card className="mb-6">
        <h2 className="mb-4 text-base font-semibold">Pending conflicts</h2>
        <FormErrors fields={fields} />
        {busy ? <LoadingState /> : pending.length === 0 ? (
          <EmptyState message={folderUuid ? 'No pending conflicts for this folder.' : 'Select a sync folder.'} />
        ) : (
          <div className="overflow-x-auto">
            <Table headings={['File', 'Local modified', 'Remote modified', 'Status', 'Actions']}>
              {pending.map((conflict) => (
                <tr key={conflict.uuid}>
                  <td className="py-2 pr-4">{conflict.relative_path}</td>
                  <td className="py-2 pr-4 text-xs">{formatDate(conflict.local_modified_at)}</td>
                  <td className="py-2 pr-4 text-xs">{formatDate(conflict.remote_modified_at)}</td>
                  <td className="py-2 pr-4"><Badge status={conflict.resolution ?? 'unresolved'} /></td>
                  <td className="py-2">
                    <div className="flex flex-wrap gap-2">
                      <Button variant="secondary" disabled={busy} onClick={() => void resolve(conflict, 'keep_local')}>Keep local</Button>
                      <Button variant="secondary" disabled={busy} onClick={() => void resolve(conflict, 'keep_remote')}>Keep remote</Button>
                      <Button variant="secondary" disabled={busy} onClick={() => void resolve(conflict, 'later_version')}>Later version</Button>
                    </div>
                  </td>
                </tr>
              ))}
            </Table>
          </div>
        )}
      </Card>

      <Card>
        <h2 className="mb-4 text-base font-semibold">Sync run history</h2>
        {runs.length === 0 ? <EmptyState message="No sync runs recorded for this folder." /> : (
          <div className="overflow-x-auto">
            <Table headings={['Run', 'Status', 'Conflicts', 'Uploaded', 'Downloaded', 'Started', 'Completed']}>
              {runs.map((run) => (
                <tr key={run.uuid}>
                  <td className="py-2 pr-4 font-mono text-xs">{run.uuid.slice(0, 8)}</td>
                  <td className="py-2 pr-4"><Badge status={run.status} /></td>
                  <td className="py-2 pr-4">{run.conflicts_count}</td>
                  <td className="py-2 pr-4">{run.uploaded_files}</td>
                  <td className="py-2 pr-4">{run.downloaded_files}</td>
                  <td className="py-2 pr-4 text-xs">{formatDate(run.started_at)}</td>
                  <td className="py-2 text-xs">{formatDate(run.completed_at)}</td>
                </tr>
              ))}
            </Table>
          </div>
        )}
      </Card>
    </>
  )
}
