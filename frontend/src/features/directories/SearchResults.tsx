import type { DocumentDto } from '../../api/directories'
import { Button, EmptyState, ErrorState, Skeleton } from '../../components/ui'
import { useDocumentSearch } from '../../hooks/useDirectories'
import { fmtDisplayDateTime } from '../../lib/displayTime'
import { fileSize, typeLabel } from './files'

interface Props {
  q: string
  page: number
  onPage: (page: number) => void
  onOpenFolder: (folderId: number) => void
  onOpenDocument: (docs: DocumentDto[], index: number) => void
}

// Requirement 7.4: results with their folder path, opening the folder or the preview.
export function SearchResults({ q, page, onPage, onOpenFolder, onOpenDocument }: Props) {
  const results = useDocumentSearch({ q, page, per_page: 25 })

  if (results.isPending) return <Skeleton className="h-40" />
  if (results.isError) return <ErrorState message="The search failed." onRetry={() => void results.refetch()} />
  const docs = results.data.data
  const meta = results.data.meta
  if (docs.length === 0) return <EmptyState title="No files found" message="Search looks at file names, descriptions and tags." />

  return (
    <>
      <p className="mb-2 text-sm text-mu" aria-live="polite">{meta?.total ?? docs.length} files found</p>
      <ul className="flex flex-col divide-y divide-bd">
        {docs.map((d, i) => (
          <li key={d.id} className="flex flex-wrap items-start justify-between gap-2 py-2.5 text-sm">
            <div className="min-w-0">
              <button type="button" onClick={() => onOpenDocument(docs, i)} className="cursor-pointer text-left font-medium hover:text-ac hover:underline">
                {d.name}
              </button>
              <p className="text-xs text-mu">
                {d.folder_path.join(' / ')} · {typeLabel(d.mime)} · {fileSize(d.size)} · {fmtDisplayDateTime(d.updated_at)}
              </p>
              {d.description && <p className="text-xs">{d.description}</p>}
              {d.tags.length > 0 && <p className="text-xs text-ac">{d.tags.map((t) => `#${t}`).join(' ')}</p>}
            </div>
            <Button variant="ghost" onClick={() => onOpenFolder(d.folder_id)}>Open folder</Button>
          </li>
        ))}
      </ul>
      {meta && meta.last_page > 1 && (
        <div className="mt-3 flex items-center justify-end gap-2 text-sm">
          <Button disabled={page <= 1} onClick={() => onPage(page - 1)}>Previous</Button>
          <span>Page {meta.current_page} of {meta.last_page}</span>
          <Button disabled={page >= meta.last_page} onClick={() => onPage(page + 1)}>Next</Button>
        </div>
      )}
    </>
  )
}
