import { useState } from 'react'
import { Link } from 'react-router-dom'
import { downloadUrl } from '../../../api/directories'
import { Button, EmptyState, ErrorState, Skeleton } from '../../../components/ui'
import { useProjectDocuments } from '../../../hooks/useDirectories'
import { fmtDisplayDateTime } from '../../../lib/displayTime'
import { FileViewer } from '../../directories/FileViewer'
import { fileSize, typeLabel } from '../../directories/files'

// Spec 3.8 and tracker-2-phase4-directories 6.3: Directories files linked to this project, shown only
// when the user may view both the project and the file's folder.
export function FilesTab({ projectId }: { projectId: number }) {
  const [page, setPage] = useState(1)
  const docs = useProjectDocuments(projectId, page)
  const [viewing, setViewing] = useState<number | null>(null)

  if (docs.isPending) return <Skeleton className="h-40" />
  if (docs.isError) return <ErrorState message="The files could not be loaded." onRetry={() => void docs.refetch()} />
  const list = docs.data.data
  const meta = docs.data.meta
  if (list.length === 0) {
    return (
      <EmptyState
        title="No files linked yet"
        message="Link a file to this project from its Edit dialog in Directories."
        action={<Link to="/directories" className="text-sm font-medium text-ac hover:underline">Open Directories</Link>}
      />
    )
  }

  return (
    <>
      <ul className="flex flex-col divide-y divide-bd">
        {list.map((d, i) => (
          <li key={d.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
            <div className="min-w-0">
              <button type="button" onClick={() => setViewing(i)} className="cursor-pointer text-left font-medium hover:text-ac hover:underline">{d.name}</button>
              <p className="text-xs text-mu">
                <Link to={`/directories?folder=${d.folder_id}`} className="hover:underline">{d.folder_path.join(' / ')}</Link>
                {' · '}{typeLabel(d.mime)} · {fileSize(d.size)} · {fmtDisplayDateTime(d.updated_at)}
              </p>
            </div>
            <a href={downloadUrl(d.id)} className="px-1.5 py-0.5 text-ac hover:underline">Download</a>
          </li>
        ))}
      </ul>
      {meta && meta.last_page > 1 && (
        <div className="mt-3 flex items-center justify-end gap-2 text-sm">
          <Button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
          <span>Page {meta.current_page} of {meta.last_page}</span>
          <Button disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
        </div>
      )}
      {viewing !== null && <FileViewer documents={list} index={viewing} onIndexChange={setViewing} onClose={() => setViewing(null)} />}
    </>
  )
}
