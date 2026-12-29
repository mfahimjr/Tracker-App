import { useEffect, useState } from 'react'
import { ChevronLeft, ChevronRight } from 'lucide-react'
import { downloadUrl, previewUrl, type DocumentDto } from '../../api/directories'
import { Button } from '../../components/ui'
import { fileSize, previewKind, TEXT_PREVIEW_LIMIT } from './files'

interface Props {
  // The current folder listing, so Next and Previous stay inside it (requirement 8.5).
  documents: DocumentDto[]
  index: number
  onIndexChange: (index: number) => void
  onClose: () => void
}

// Reads at most the preview limit, so a large text file is not downloaded whole.
async function readText(id: number, signal: AbortSignal): Promise<{ text: string; truncated: boolean }> {
  const res = await fetch(previewUrl(id), { credentials: 'include', signal })
  if (!res.ok || !res.body) throw new Error(String(res.status))
  const reader = res.body.getReader()
  const chunks: Uint8Array[] = []
  let length = 0
  let truncated = false
  for (;;) {
    const { done, value } = await reader.read()
    if (done) break
    chunks.push(value)
    length += value.length
    if (length >= TEXT_PREVIEW_LIMIT) {
      truncated = true
      await reader.cancel()
      break
    }
  }
  const all = new Uint8Array(Math.min(length, TEXT_PREVIEW_LIMIT))
  let offset = 0
  for (const c of chunks) {
    const part = c.subarray(0, all.length - offset)
    all.set(part, offset)
    offset += part.length
    if (offset >= all.length) break
  }
  return { text: new TextDecoder('utf-8').decode(all), truncated }
}

function TextPreview({ doc }: { doc: DocumentDto }) {
  const [state, setState] = useState<{ id: number; text?: string; truncated?: boolean; failed?: boolean } | null>(null)

  useEffect(() => {
    const ctrl = new AbortController()
    readText(doc.id, ctrl.signal)
      .then((r) => setState({ id: doc.id, ...r }))
      .catch(() => {
        if (!ctrl.signal.aborted) setState({ id: doc.id, failed: true })
      })
    return () => ctrl.abort()
  }, [doc.id])

  if (state?.id !== doc.id) return <p className="text-mu">Loading…</p>
  if (state.failed) return <p className="text-mu">The preview could not be loaded. Download the file instead.</p>
  // Rendered as a text node, never as HTML (requirement 8.3).
  return (
    <div className="size-full overflow-auto rounded-lg bg-card p-4">
      {state.truncated && <p className="mb-2 text-xs text-mu">Showing the first 1 MB. Download the file to see all of it.</p>}
      <pre className="font-mono text-xs whitespace-pre-wrap">{state.text}</pre>
    </div>
  )
}

export function FileViewer({ documents, index, onIndexChange, onClose }: Props) {
  const doc = documents[index]
  const hasPrev = index > 0
  const hasNext = index < documents.length - 1

  useEffect(() => {
    function onKey(e: KeyboardEvent) {
      if (e.key === 'Escape') onClose()
      else if (e.key === 'ArrowLeft' && hasPrev) onIndexChange(index - 1)
      else if (e.key === 'ArrowRight' && hasNext) onIndexChange(index + 1)
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [onClose, onIndexChange, index, hasPrev, hasNext])

  if (!doc) return null
  const kind = previewKind(doc.mime)

  return (
    <div className="fixed inset-0 z-40 flex items-center justify-center bg-nav/70 p-3 backdrop-blur-sm" onClick={onClose}>
      <div
        role="dialog"
        aria-modal="true"
        aria-label={doc.name}
        className="flex h-[88vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-bd bg-card shadow-pop"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between gap-3 border-b border-bd px-5 py-3">
          <div className="min-w-0">
            <h2 className="truncate text-base font-semibold">{doc.name}</h2>
            <p className="truncate text-xs text-mu">
              {fileSize(doc.size)}
              {doc.version && doc.version > 1 ? ` · version ${doc.version}` : ''}
              {doc.description ? ` · ${doc.description}` : ''}
            </p>
          </div>
          <div className="flex shrink-0 items-center gap-1">
            <Button variant="ghost" aria-label="Previous file" disabled={!hasPrev} onClick={() => onIndexChange(index - 1)}>
              <ChevronLeft className="size-5" />
            </Button>
            <Button variant="ghost" aria-label="Next file" disabled={!hasNext} onClick={() => onIndexChange(index + 1)}>
              <ChevronRight className="size-5" />
            </Button>
            <a
              href={downloadUrl(doc.id)}
              className="rounded-lg border border-bd bg-card px-3.5 py-2 text-sm font-medium text-tx shadow-card hover:bg-acs"
            >
              Download
            </a>
            <Button onClick={onClose}>Close</Button>
          </div>
        </div>

        <div className="flex min-h-0 flex-1 items-center justify-center bg-bg p-4">
          {kind === 'image' && <img src={previewUrl(doc.id)} alt={doc.name} className="max-h-full max-w-full object-contain" />}
          {/* The response carries Content-Security-Policy: sandbox (requirement 8.4). */}
          {kind === 'pdf' && <iframe src={previewUrl(doc.id)} title={doc.name} className="size-full rounded-lg bg-card" />}
          {kind === 'text' && <TextPreview doc={doc} />}
          {kind === 'none' && (
            <div className="text-center">
              <p className="mb-3 text-mu">This file type can't be previewed here.</p>
              <a href={downloadUrl(doc.id)} className="font-medium text-ac hover:underline">
                Download {doc.name}
              </a>
            </div>
          )}
        </div>
      </div>
    </div>
  )
}
