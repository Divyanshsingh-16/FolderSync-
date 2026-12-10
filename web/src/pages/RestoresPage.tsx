import { useState } from 'react'
import type { FormEvent } from 'react'
import { useApi } from '../hooks/useApi'
import { api, ApiError } from '../lib/api'
import { formatDate } from '../lib/format'
import type { Restore, Snapshot } from '../types/api'
import { Badge, Button, Card, ErrorState, Field, LoadingState, PageHeader, Table } from '../components/ui'

export function RestoresPage() {
  const state = useApi<{ restores: Restore[]; snapshots: Snapshot[] }>(async () => {
    const [restores, snapshots] = await Promise.all([api.restores(), api.snapshots()])
    return { restores: restores.data, snapshots: snapshots.data }
  }, [])
  const [snapshotUuid, setSnapshotUuid] = useState('')
  const [targetPath, setTargetPath] = useState('')
  const [mode, setMode] = useState('alternate')
  const [closed, setClosed] = useState(false)
  const [warned, setWarned] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const [fileId, setFileId] = useState('')
  const [downloadUrl, setDownloadUrl] = useState<string | null>(null)

  async function submit(event: FormEvent) {
    event.preventDefault()
    setBusy(true)
    setError(null)
    try {
      await api.createRestore({
        snapshot_uuid: snapshotUuid,
        mode,
        target_path: targetPath,
        tally_closed_attested: closed,
        warn_acknowledged: warned,
      })
      setTargetPath('')
      setWarned(false)
      state.reload()
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to create the restore.')
    } finally {
      setBusy(false)
    }
  }

  async function requestDownload(restoreUuid: string) {
    const id = Number(fileId)
    if (!Number.isInteger(id) || id <= 0) {
      setError('Enter a valid numeric file ID from the snapshot file list.')
      return
    }
    setBusy(true)
    setError(null)
    setDownloadUrl(null)
    try {
      const response = await api.restoreDownloadToken(restoreUuid, id)
      setDownloadUrl(response.data.url)
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to create a download link.')
    } finally {
      setBusy(false)
    }
  }

  if (state.loading) return <LoadingState />
  if (state.error || !state.data) return <ErrorState message={state.error ?? 'No restores.'} onRetry={state.reload} />

  return (
    <>
      <PageHeader title="Restore management" description="Restores are hash-verified and never overwrite the original without your confirmation." />
      {error ? <div className="mb-4"><ErrorState message={error} /></div> : null}
      {downloadUrl ? (
        <Card className="mb-6">
          <h2 className="mb-2 text-base font-semibold">Single-use download link</h2>
          <p className="mb-2 break-all text-xs text-muted">{downloadUrl}</p>
          <a href={downloadUrl} className="text-brand underline">Download verified file</a>
        </Card>
      ) : null}

      <Card className="mb-6">
        <h2 className="mb-4 text-base font-semibold">Start a restore</h2>
        <form onSubmit={submit} className="grid gap-4 md:grid-cols-2">
          <label className="block">
            <span className="mb-1 block text-sm font-medium">Snapshot</span>
            <select
              value={snapshotUuid}
              onChange={(event) => setSnapshotUuid(event.target.value)}
              className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm"
              required
            >
              <option value="">Select a snapshot</option>
              {state.data.snapshots.map((snapshot) => (
                <option key={snapshot.uuid} value={snapshot.uuid}>{snapshot.uuid.slice(0, 8)} · {formatDate(snapshot.created_at)}</option>
              ))}
            </select>
          </label>
          <Field label="Target folder" value={targetPath} onChange={(event) => setTargetPath(event.target.value)} required />
          <Field label="File ID for download (optional)" type="number" value={fileId} onChange={(event) => setFileId(event.target.value)} />
          <label className="block">
            <span className="mb-1 block text-sm font-medium">Mode</span>
            <select value={mode} onChange={(event) => setMode(event.target.value)} className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm">
              <option value="alternate">Alternate location (preserves original)</option>
              <option value="original">Original location (replaces data)</option>
            </select>
          </label>
          <div className="flex flex-col justify-center gap-2">
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={closed} onChange={(event) => setClosed(event.target.checked)} />
              Tally is closed
            </label>
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={warned} onChange={(event) => setWarned(event.target.checked)} />
              I understand existing data at the target may be replaced
            </label>
          </div>
          <div className="md:col-span-2">
            <Button type="submit" disabled={busy || state.data.snapshots.length === 0}>{busy ? 'Creating…' : 'Create restore'}</Button>
          </div>
        </form>
      </Card>

      <Card>
        <h2 className="mb-4 text-base font-semibold">Restore history</h2>
        {state.data.restores.length === 0 ? <p className="text-sm text-muted">No restores have been requested.</p> : (
          <Table headings={['Snapshot', 'Mode', 'Target', 'Status', 'Verification', 'Original preserved', 'Completed', '']}>
            {state.data.restores.map((restore) => (
              <tr key={restore.uuid}>
                <td className="py-2 pr-4 font-mono text-xs">{restore.snapshot_uuid?.slice(0, 8) ?? '—'}</td>
                <td className="py-2 pr-4">{restore.mode}</td>
                <td className="py-2 pr-4">{restore.target_path}</td>
                <td className="py-2 pr-4"><Badge status={restore.status} /></td>
                <td className="py-2 pr-4">{restore.verification_result}</td>
                <td className="py-2 pr-4">{restore.original_preserved ? 'Yes' : 'No'}</td>
                <td className="py-2">{formatDate(restore.completed_at)}</td>
                <td className="py-2">
                  <Button variant="secondary" disabled={busy} onClick={() => void requestDownload(restore.uuid)}>Get download link</Button>
                </td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  )
}
