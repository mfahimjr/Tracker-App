import { useState } from 'react'
import { directoriesApi, downloadUrl, type DocumentDto } from '../../api/directories'
import { Button, Card, ErrorState, Modal, Skeleton } from '../../components/ui'
import { useFeedback } from '../../feedback/useFeedback'
import { useDetachInvoiceDocument, useInvoiceDocuments } from '../../hooks/useDirectories'
import { fmtDisplayDateTime } from '../../lib/displayTime'
import { FileViewer } from './FileViewer'
import { fileSize } from './files'
import { UploadZone } from './UploadZone'

// Requirement 11.4: files such as a signed invoice, kept in Finance/Invoices/{number}. Managers only.
// Detaching moves the file to the Trash. Cancelled invoices keep their files.
export function InvoiceAttachments({ invoiceId, number }: { invoiceId: number; number: string }) {
  const docs = useInvoiceDocuments(invoiceId)
  const detach = useDetachInvoiceDocument()
  const { confirm } = useFeedback()
  const [uploading, setUploading] = useState(false)
  const [viewing, setViewing] = useState<number | null>(null)
  const list: DocumentDto[] = docs.data ?? []

  return (
    <Card className="print:hidden">
      <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-sm font-semibold">Attachments</h3>
        <Button onClick={() => setUploading(true)}>Attach files</Button>
      </div>
      {docs.isPending && <Skeleton className="h-16" />}
      {docs.isError && <ErrorState message="The attachments could not be loaded." onRetry={() => void docs.refetch()} />}
      {docs.data && list.length === 0 && <p className="text-sm text-mu">No files attached. Attach a signed copy or supporting documents.</p>}
      {list.length > 0 && (
        <ul className="flex flex-col gap-2">
          {list.map((d, i) => (
            <li key={d.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-bd px-3 py-2 text-sm">
              <span className="min-w-0">
                <button type="button" onClick={() => setViewing(i)} className="cursor-pointer text-left font-medium hover:text-ac hover:underline">{d.name}</button>
                <span className="ml-2 text-xs text-mu">{fileSize(d.size)} · {fmtDisplayDateTime(d.updated_at)}{d.uploaded_by ? ` · ${d.uploaded_by.name}` : ''}</span>
              </span>
              <span className="flex gap-1">
                <a href={downloadUrl(d.id)} className="px-1.5 py-0.5 text-ac hover:underline">Download</a>
                <Button
                  variant="danger"
                  onClick={async () => {
                    if (await confirm(`Detach "${d.name}"? It goes to the Trash for 30 days.`)) detach.mutate({ invoiceId, documentId: d.id })
                  }}
                >
                  Detach
                </Button>
              </span>
            </li>
          ))}
        </ul>
      )}

      {uploading && (
        <Modal title={`Attach files to ${number}`} onClose={() => setUploading(false)}>
          <UploadZone
            onClose={() => setUploading(false)}
            upload={async (file, { description, replace, onProgress }) =>
              (await directoriesApi.uploadInvoiceDocuments(invoiceId, [file], { descriptions: [description], replace, onProgress }))[0]}
          />
        </Modal>
      )}
      {viewing !== null && <FileViewer documents={list} index={viewing} onIndexChange={setViewing} onClose={() => setViewing(null)} />}
    </Card>
  )
}
