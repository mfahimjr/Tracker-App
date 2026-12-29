import { useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ApiError } from '../../api/client'
import { directoriesApi, versionDownloadUrl, type DocumentDto } from '../../api/directories'
import { Button, ErrorState, Modal, Skeleton, TableScroll, td, th } from '../../components/ui'
import { useFeedback } from '../../feedback/useFeedback'
import { DIRECTORY_KEYS, useRestoreVersion, useVersions } from '../../hooks/useDirectories'
import { fmtDisplayDateTime } from '../../lib/displayTime'
import { ACCEPT, fileSize } from './files'

// Requirement 4.4: number, uploader, time in Malaysia, size, Download and Restore. Restore copies the old
// version into a new one, so history is never lost.
export function VersionsPanel({ doc, onClose }: { doc: DocumentDto; onClose: () => void }) {
  const versions = useVersions(doc.id)
  const restore = useRestoreVersion()
  const qc = useQueryClient()
  const { toast, confirm } = useFeedback()
  const input = useRef<HTMLInputElement>(null)
  const [progress, setProgress] = useState<number | null>(null)
  const [error, setError] = useState<string | null>(null)

  async function uploadVersion(file: File) {
    setError(null)
    setProgress(0)
    try {
      await directoriesApi.uploadVersion(doc.id, file, { onProgress: setProgress })
      toast('New version uploaded')
      await Promise.all(DIRECTORY_KEYS.map((k) => qc.invalidateQueries({ queryKey: [k] })))
    } catch (e) {
      setError(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'The upload failed.')
    } finally {
      setProgress(null)
    }
  }

  return (
    <Modal title={`Versions of ${doc.name}`} onClose={onClose} wide>
      {doc.can.edit && (
        <div className="mb-3 flex flex-wrap items-center gap-2">
          <Button disabled={progress !== null} onClick={() => input.current?.click()}>Upload a new version</Button>
          <input
            ref={input}
            type="file"
            accept={ACCEPT}
            aria-label="Choose a new version"
            className="hidden"
            onChange={(e) => {
              const file = e.target.files?.[0]
              e.target.value = ''
              if (file) void uploadVersion(file)
            }}
          />
          {progress !== null && <span className="text-sm text-mu">Uploading… {Math.round(progress * 100)}%</span>}
          {error && <p role="alert" className="w-full text-sm text-danger">{error}</p>}
        </div>
      )}

      {versions.isPending && <Skeleton className="h-32" />}
      {versions.isError && <ErrorState message="The versions could not be loaded." onRetry={() => void versions.refetch()} />}
      {versions.data && (
        <TableScroll>
          <table className="w-full min-w-130 border-collapse text-sm">
            <thead>
              <tr>{['Version', 'Uploaded by', 'Uploaded', 'Size', ''].map((h) => <th key={h} className={th}>{h}</th>)}</tr>
            </thead>
            <tbody>
              {versions.data.map((v) => (
                <tr key={v.id}>
                  <td className={td}>
                    {v.number}
                    {v.is_current && <span className="ml-1 text-xs text-mu">(current)</span>}
                  </td>
                  <td className={td}>{v.uploaded_by?.name ?? '-'}</td>
                  <td className={td}>{fmtDisplayDateTime(v.created_at)}</td>
                  <td className={td}>{fileSize(v.size)}</td>
                  <td className={td + ' text-right whitespace-nowrap'}>
                    <a href={versionDownloadUrl(doc.id, v.id)} className="px-1.5 py-0.5 text-ac hover:underline">Download</a>
                    {doc.can.manage && !v.is_current && (
                      <Button
                        variant="ghost"
                        disabled={restore.isPending}
                        onClick={async () => {
                          if (await confirm(`Restore version ${v.number}? It becomes a new, current version.`)) {
                            restore.mutate({ id: doc.id, versionId: v.id })
                          }
                        }}
                      >
                        Restore
                      </Button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
      <p className="mt-2 text-xs text-mu">The latest 20 versions are kept.</p>
      <div className="mt-3 flex justify-end">
        <Button onClick={onClose}>Close</Button>
      </div>
    </Modal>
  )
}
