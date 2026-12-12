import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { useApi } from '../hooks/useApi'
import { api, ApiError } from '../lib/api'
import { formatDate } from '../lib/format'
import type { SnapshotFile } from '../types/api'
import { Badge, Button, Card, ErrorState, Field, FormErrors, LoadingState, PageHeader, Table } from '../components/ui'

export function RestoresPage() {
  const state = useApi(async () => {
    const [restores, snapshots] = await Promise.all([api.restores(), api.snapshots()])
    return { restores: restores.data, snapshots: snapshots.data }
  }, [])
  const [snapshotUuid, setSnapshotUuid] = useState('')
  const [files, setFiles] = useState<SnapshotFile[]>([])
  const [selected, setSelected] = useState<number[]>([])
  const [targetPath, setTargetPath] = useState('')
  const [mode, setMode] = useState('alternate')
  const [closed, setClosed] = useState(false)
  const [warned, setWarned] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]> | undefined>()
  const [busy, setBusy] = useState(false)
  const [downloadUrl, setDownloadUrl] = useState<string | null>(null)
  const [downloadRestore, setDownloadRestore] = useState('')
  const [downloadFiles, setDownloadFiles] = useState<SnapshotFile[]>([])

  const pending = state.data?.restores.some((restore) => ['pending', 'preparing'].includes(restore.status)) ?? false
  const reload = state.reload

  useEffect(() => {
    if (!pending) return
    const timer = window.setInterval(() => reload(), 8000)
    return () => window.clearInterval(timer)
  }, [pending, reload])

  async function loadFiles(uuid: string) {
    setSnapshotUuid(uuid)
    setSelected([])
    setFiles([])
    if (!uuid) return
    try {
      setFiles((await api.snapshotFiles(uuid)).data)
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to load snapshot files.')
    }
  }

  async function submit(event: FormEvent) {
    event.preventDefault()
    setError(null)
    setFields(undefined)
    if (!snapshotUuid || !targetPath) return
    if (mode === 'original' && !window.confirm('This replaces files in the original location. Continue?')) return

    setBusy(true)
    try {
      await api.createRestore({
        snapshot_uuid: snapshotUuid,
        mode,
        target_path: targetPath,
        file_ids: selected.length > 0 ? selected : undefined,
        tally_closed_attested: closed,
        warn_acknowledged: warned,
      })
      setTargetPath('')
      setWarned(false)
      state.reload()
    } catch (reason) {
      if (reason instanceof ApiError) {
        setError(reason.message)
        setFields(reason.fields)
      } else {
        setError('Unable to create the restore.')
      }
    } finally {
      setBusy(false)
    }
  }

  async function openDownload(restoreUuid: string, snapshot: string | null) {
    setDownloadRestore(restoreUuid)
    setDownloadFiles([])
    setDownloadUrl(null)
    if (!snapshot) return
    try {
      setDownloadFiles((await api.snapshotFiles(snapshot)).data)
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'Unable to load snapshot files.')
    }
  }

  async function requestDownload(fileId: number) {
    setBusy(true)
    setError(null)
    try {
      const response = await api.restoreDownloadToken(downloadRestore, fileId)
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
      <PageHeader title="Restore management" description="Browse snapshots, select files and restore with hash verification." />
      {error ? <div className="mb-4"><ErrorState message={error} /></div> : null}

      <Card className="mb-6">
        <h2 className="mb-4 text-base font-semibold">Start a restore</h2>
        <form onSubmit={submit} className="grid gap-4 md:grid-cols-2">
          <label className="block">
            <span className="mb-1 block text-sm font-medium">Snapshot</span>
            <select
              value={snapshotUuid}
              onChange={(event) => void loadFiles(event.target.value)}
              className="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm"
              required
            >
              <option value="">Select a snapshot</option>
              {state.data.snapshots.map((snapshot) => (
                <option key={snapshot.uuid} value={snapshot.uuid}>
                  {snapshot.uuid.slice(0, 8)} · {formatDate(snapshot.created_at)}
                </option>
              ))}
            </select>
          </label>
          <Field label="Target folder" value={targetPath} onChange={(event) => setTargetPath(event.target.value)} required />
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
            <h3 className="mb-2 text-sm font-medium">Files to restore</h3>
            {files.length === 0 ? (
              <p className="text-sm text-muted">{snapshotUuid ? 'Select files, or restore the entire snapshot.' : 'Select a snapshot first.'}</p>
            ) : (
              <div className="max-h-56 overflow-y-auto rounded-md border border-line p-2">
                {files.map((file) => (
                  <label key={file.id} className="flex items-center gap-2 py-1 text-sm">
                    <input
                      type="checkbox"
                      checked={selected.includes(file.id)}
                      onChange={(event) => setSelected(event.target.checked
                        ? [...selected, file.id]
                        : selected.filter((id) => id !== file.id))}
                    />
                    <span className="truncate">{file.path}</span>
                  </label>
                ))}
              </div>
            )}
            <p className="mt-1 text-xs text-muted">No selection restores the complete snapshot.</p>
          </div>
          <div className="md:col-span-2 space-y-2">
            <FormErrors fields={fields} />
            <Button type="submit" disabled={busy || state.data.snapshots.length === 0}>
              {busy ? 'Creating…' : selected.length > 0 ? `Restore ${selected.length} file(s)` : 'Restore complete snapshot'}
            </Button>
          </div>
        </form>
      </Card>

      <Card className="mb-6">
        <h2 className="mb-4 text-base font-semibold">Download a verified file</h2>
        {downloadFiles.length === 0 ? (
          <p className="text-sm text-muted">Choose a restore below, then select a file to download.</p>
        ) : (
          <div className="flex flex-wrap gap-2">
            {downloadFiles.map((file) => (
              <Button key={file.id} variant="secondary" disabled={busy} onClick={() => void requestDownload(file.id)}>
                {file.path}
              </Button>
            ))}
          </div>
        )}
        {downloadUrl ? <a href={downloadUrl} className="mt-3 block break-all text-sm text-brand underline">Single-use download link</a> : null}
      </Card>

      <Card>
        <h2 className="mb-4 text-base font-semibold">Restore history</h2>
        {state.data.restores.length === 0 ? <p className="text-sm text-muted">No restores have been requested.</p> : (
          <div className="overflow-x-auto">
            <Table headings={['Snapshot', 'Mode', 'Files', 'Target', 'Status', 'Verification', 'Completed', '']}>
              {state.data.restores.map((restore) => (
                <tr key={restore.uuid}>
                  <td className="py-2 pr-4 font-mono text-xs">{restore.snapshot_uuid?.slice(0, 8) ?? '—'}</td>
                  <td className="py-2 pr-4">{restore.mode}</td>
                  <td className="py-2 pr-4">{restore.file_ids?.length ?? 'All'}</td>
                  <td className="py-2 pr-4">{restore.target_path}</td>
                  <td className="py-2 pr-4"><Badge status={restore.status} /></td>
                  <td className="py-2 pr-4">{restore.verification_result}</td>
                  <td className="py-2">{formatDate(restore.completed_at)}</td>
                  <td className="py-2">
                    <Button variant="secondary" disabled={busy} onClick={() => void openDownload(restore.uuid, restore.snapshot_uuid)}>Files</Button>
                  </td>
                </tr>
              ))}
            </Table>
          </div>
        )}
      </Card>
    </>
  )
}
