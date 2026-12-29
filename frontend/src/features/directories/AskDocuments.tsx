import { useState, type FormEvent } from 'react'
import { Sparkles } from 'lucide-react'
import { ApiError } from '../../api/client'
import { aiApi, type AiSearchResult } from '../../api/ai'
import type { DocumentDto } from '../../api/directories'
import { Button, EmptyState } from '../../components/ui'
import { AiNoticeDialog } from '../assistant/AiNoticeDialog'
import { SafeText } from '../assistant/SafeText'
import { useAiNotice } from '../../hooks/useAi'
import { fileSize, typeLabel } from './files'

interface Props {
  mode: 'demo' | 'live'
  folderId: number | null
  onOpenFolder: (folderId: number) => void
  onOpenDocument: (docs: DocumentDto[], index: number) => void
}

// tracker-2-phase4-ai, requirements 4.4 and 4.5: describe a document or ask a question, and get the files
// with the passages that matched, plus a short answer citing them. Only files the user may open come back.
export function AskDocuments({ mode, folderId, onOpenFolder, onOpenDocument }: Props) {
  const notice = useAiNotice(true)
  const [query, setQuery] = useState('')
  const [inFolder, setInFolder] = useState(false)
  const [result, setResult] = useState<AiSearchResult | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [noticeOpen, setNoticeOpen] = useState(false)

  async function ask(e?: FormEvent, justAccepted = false) {
    e?.preventDefault()
    const q = query.trim()
    if (q.length < 3) return setError('Type at least 3 characters.')
    if (!justAccepted && !notice.data?.accepted_at) return setNoticeOpen(true)
    setBusy(true)
    setError(null)
    try {
      setResult(await aiApi.search({ query: q, answer: true, folder_id: inFolder && folderId ? folderId : undefined }))
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'The search failed. Try again.')
    } finally {
      setBusy(false)
    }
  }

  const docs = result?.results.map((r) => r.document) ?? []

  return (
    <div>
      <form onSubmit={ask} className="mb-3 flex flex-wrap items-center gap-2">
        <label className="flex min-w-56 flex-1 items-center gap-2 rounded-lg border border-bd px-2.5 py-1.5">
          <Sparkles className="size-4 text-ac" aria-hidden="true" />
          <input
            aria-label="Ask about your documents"
            placeholder="Ask a question or describe a document"
            value={query}
            maxLength={500}
            onChange={(e) => setQuery(e.target.value)}
            className="w-full bg-transparent text-sm outline-none"
          />
        </label>
        {folderId !== null && (
          <label className="flex items-center gap-1.5 text-sm">
            <input type="checkbox" checked={inFolder} onChange={(e) => setInFolder(e.target.checked)} />
            This folder only
          </label>
        )}
        <Button type="submit" variant="primary" disabled={busy}>{busy ? 'Searching…' : 'Ask'}</Button>
      </form>

      {error && <p role="alert" className="mb-2 rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">{error}</p>}

      {result && result.results.length === 0 && <EmptyState title="Nothing relevant found" message={result.message ?? undefined} />}

      {result && result.results.length > 0 && (
        <div className="grid gap-4 lg:grid-cols-[1fr_16rem]">
          <div>
            {result.answer && (
              <div className="mb-3 rounded-xl border border-bd bg-bg p-3 text-sm" aria-live="polite">
                <SafeText text={result.answer} />
                <p className="mt-2 text-[10px] tracking-wide text-mu uppercase">{result.demo || mode === 'demo' ? 'Demo output' : 'AI generated · check the sources'}</p>
              </div>
            )}
            <ul className="flex flex-col divide-y divide-bd">
              {result.results.map((r, i) => (
                <li key={r.document.id} className="py-2.5 text-sm">
                  <button type="button" onClick={() => onOpenDocument(docs, i)} className="cursor-pointer text-left font-medium hover:text-ac hover:underline">
                    [{r.citation}] {r.document.name}
                  </button>
                  <p className="text-xs text-mu">{r.document.folder_path.join(' / ')} · {typeLabel(r.document.mime)} · {fileSize(r.document.size)}</p>
                  <p className="mt-0.5 text-xs">{r.snippet}</p>
                  <Button variant="ghost" onClick={() => onOpenFolder(r.document.folder_id)}>Open folder</Button>
                </li>
              ))}
            </ul>
          </div>
          <aside aria-label="Sources" className="text-xs">
            <h3 className="mb-1 font-semibold text-mu uppercase">Sources</h3>
            <ol className="flex flex-col gap-1.5">
              {result.citations.map((c) => (
                <li key={c.chunk_id}>
                  <span className="font-medium">[{c.n}] {c.name}</span> <span className="text-mu">v{c.version} · {c.folder_path.join(' / ')}</span>
                </li>
              ))}
            </ol>
          </aside>
        </div>
      )}

      {noticeOpen && (
        <AiNoticeDialog
          mode={mode}
          onClose={() => setNoticeOpen(false)}
          onAccepted={() => {
            setNoticeOpen(false)
            void notice.refetch()
            void ask(undefined, true)
          }}
        />
      )}
    </div>
  )
}
