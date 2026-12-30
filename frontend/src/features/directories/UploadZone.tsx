import { useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, CircleAlert, Upload, X } from 'lucide-react'
import { ApiError } from '../../api/client'
import type { UploadResult } from '../../api/directories'
import { Button } from '../../components/ui'
import { DIRECTORY_KEYS } from '../../hooks/useDirectories'
import { filesFromDrop } from './drop'
import { ACCEPT, fileSize } from './files'

export type UploadOne = (file: File, options: { description: string; replace: boolean; onProgress: (f: number) => void }) => Promise<UploadResult>

type Status = 'staged' | 'queued' | 'uploading' | 'done' | 'error' | 'conflict'

export interface QueueItem {
  key: number
  file: File
  description: string
  status: Status
  progress: number
  error?: string
}

let nextKey = 1

function messageFor(e: unknown): string {
  return e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'The upload failed.'
}

// Picker, drop target and an upload queue with per-file progress. Files are sent one per request, so each
// has its own progress and one failure leaves the rest of the batch going (requirement 3.2).
export function UploadZone({ upload, onClose, initial = [] }: { upload: UploadOne; onClose?: () => void; initial?: File[] }) {
  const qc = useQueryClient()
  const input = useRef<HTMLInputElement>(null)
  const [items, setItems] = useState<QueueItem[]>(() =>
    initial.map((file) => ({ key: nextKey++, file, description: '', status: 'staged' as const, progress: 0 })),
  )
  const [over, setOver] = useState(false)
  const running = useRef(false)

  const patch = (key: number, change: Partial<QueueItem>) =>
    setItems((list) => list.map((i) => (i.key === key ? { ...i, ...change } : i)))

  function add(files: File[]) {
    if (files.length === 0) return
    setItems((list) => [...list, ...files.map((file) => ({ key: nextKey++, file, description: '', status: 'staged' as const, progress: 0 }))])
  }

  async function send(item: QueueItem, replace = false) {
    patch(item.key, { status: 'uploading', progress: 0, error: undefined })
    try {
      const result = await upload(item.file, { description: item.description, replace, onProgress: (progress) => patch(item.key, { progress }) })
      if (result.ok) patch(item.key, { status: 'done', progress: 1 })
      else patch(item.key, { status: result.status === 409 ? 'conflict' : 'error', error: result.error })
    } catch (e) {
      patch(item.key, { status: e instanceof ApiError && e.status === 409 ? 'conflict' : 'error', error: messageFor(e) })
    }
  }

  async function run(batch: QueueItem[], replace = false) {
    if (running.current) return
    running.current = true
    setItems((list) => list.map((i) => (batch.some((b) => b.key === i.key) ? { ...i, status: 'queued', error: undefined } : i)))
    for (const item of batch) await send(item, replace)
    running.current = false
    await Promise.all(DIRECTORY_KEYS.map((k) => qc.invalidateQueries({ queryKey: [k] })))
  }

  const staged = items.filter((i) => i.status === 'staged')
  const busy = items.some((i) => i.status === 'queued' || i.status === 'uploading')

  return (
    <div>
      <div
        data-testid="upload-drop"
        onDragOver={(e) => {
          e.preventDefault()
          setOver(true)
        }}
        onDragLeave={() => setOver(false)}
        onDrop={(e) => {
          e.preventDefault()
          setOver(false)
          void filesFromDrop(e).then(add)
        }}
        className={`flex flex-col items-center gap-2 rounded-xl border-2 border-dashed px-4 py-6 text-center text-sm transition ${over ? 'border-ac bg-acs' : 'border-bd'}`}
      >
        <Upload className="size-6 text-mu" aria-hidden="true" />
        <p>Drop files or folders here, or</p>
        <Button onClick={() => input.current?.click()}>Choose files</Button>
        <input
          ref={input}
          type="file"
          multiple
          accept={ACCEPT}
          aria-label="Choose files to upload"
          className="hidden"
          onChange={(e) => {
            add(Array.from(e.target.files ?? []))
            e.target.value = ''
          }}
        />
        <p className="text-xs text-mu">PDF, images, text, CSV, Word, Excel, PowerPoint and ZIP. Up to 25 MB each.</p>
      </div>

      {items.length > 0 && (
        <ul className="mt-3 flex max-h-80 flex-col gap-2 overflow-auto" aria-label="Upload queue">
          {items.map((item) => (
            <li key={item.key} className="rounded-lg border border-bd px-3 py-2 text-sm">
              <div className="flex items-center justify-between gap-2">
                <span className="min-w-0 truncate font-medium">{item.file.name}</span>
                <span className="flex shrink-0 items-center gap-1 text-xs text-mu">
                  {fileSize(item.file.size)}
                  {item.status === 'done' && <CheckCircle2 className="size-4 text-success" aria-label="Uploaded" />}
                  {(item.status === 'error' || item.status === 'conflict') && <CircleAlert className="size-4 text-danger" aria-hidden="true" />}
                  {item.status === 'staged' && (
                    <button
                      type="button"
                      aria-label={`Remove ${item.file.name}`}
                      onClick={() => setItems((l) => l.filter((i) => i.key !== item.key))}
                      className="cursor-pointer rounded p-0.5 hover:bg-acs"
                    >
                      <X className="size-4" />
                    </button>
                  )}
                </span>
              </div>
              {item.status === 'staged' && (
                <input
                  aria-label={`Description for ${item.file.name}`}
                  placeholder="Description (optional)"
                  maxLength={500}
                  value={item.description}
                  onChange={(e) => patch(item.key, { description: e.target.value })}
                  className="mt-1.5 w-full rounded-md border border-bd bg-card px-2 py-1 text-sm"
                />
              )}
              {(item.status === 'uploading' || item.status === 'queued') && (
                <div
                  role="progressbar"
                  aria-label={`Uploading ${item.file.name}`}
                  aria-valuemin={0}
                  aria-valuemax={100}
                  aria-valuenow={Math.round(item.progress * 100)}
                  className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-s4"
                >
                  <div className="h-full bg-ac transition-[width]" style={{ width: `${Math.round(item.progress * 100)}%` }} />
                </div>
              )}
              {item.error && <p role="alert" className="mt-1 text-xs text-danger">{item.error}</p>}
              {item.status === 'error' && (
                <Button variant="ghost" disabled={busy} onClick={() => void run([item])}>Retry</Button>
              )}
              {item.status === 'conflict' && (
                <Button variant="ghost" disabled={busy} onClick={() => void run([item], true)}>Upload as a new version</Button>
              )}
            </li>
          ))}
        </ul>
      )}

      <div className="mt-3 flex justify-end gap-2">
        {onClose && <Button onClick={onClose}>{items.some((i) => i.status === 'done') && !busy && staged.length === 0 ? 'Done' : 'Close'}</Button>}
        <Button variant="primary" disabled={staged.length === 0 || busy} onClick={() => void run(staged)}>
          {staged.length > 1 ? `Upload ${staged.length} files` : 'Upload'}
        </Button>
      </div>
    </div>
  )
}
