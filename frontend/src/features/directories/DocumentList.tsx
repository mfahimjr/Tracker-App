import { ArrowDown, ArrowUp, FileText, Folder as FolderIcon } from 'lucide-react'
import type { DocumentDto, FolderDto, SortKey } from '../../api/directories'
import { Button, TableScroll, td, th } from '../../components/ui'
import { fmtDisplayDateTime } from '../../lib/displayTime'
import { fileSize, typeLabel } from './files'

export type Layout = 'list' | 'grid'

export interface ListActions {
  openFolder: (f: FolderDto) => void
  renameFolder: (f: FolderDto) => void
  moveFolder: (f: FolderDto) => void
  folderAccess: (f: FolderDto) => void
  deleteFolder: (f: FolderDto) => void
  openDocument: (index: number) => void
  editDocument: (d: DocumentDto) => void
  versions: (d: DocumentDto) => void
  deleteDocument: (d: DocumentDto) => void
}

interface Props {
  folders: FolderDto[]
  documents: DocumentDto[]
  layout: Layout
  sort: SortKey
  direction: 'asc' | 'desc'
  onSort: (key: SortKey) => void
  actions: ListActions
}

const COLUMNS: { key: SortKey | null; label: string }[] = [
  { key: 'name', label: 'Name' },
  { key: 'type', label: 'Type' },
  { key: 'size', label: 'Size' },
  { key: 'updated_at', label: 'Last modified' },
  { key: null, label: 'Uploaded by' },
  { key: null, label: '' },
]

const folderCounts = (f: FolderDto) => `${f.folder_count} folders · ${f.total_document_count} files`

// Actions the user lacks rights for are hidden (requirement 12.3). The server still checks each one.
function FolderActions({ f, actions }: { f: FolderDto; actions: ListActions }) {
  if (!f.can.manage) return null
  return (
    <>
      <Button variant="ghost" onClick={() => actions.renameFolder(f)}>Rename</Button>
      <Button variant="ghost" onClick={() => actions.moveFolder(f)}>Move</Button>
      <Button variant="ghost" onClick={() => actions.folderAccess(f)}>Access</Button>
      <Button variant="danger" onClick={() => actions.deleteFolder(f)}>Delete</Button>
    </>
  )
}

function DocumentActions({ d, index, actions }: { d: DocumentDto; index: number; actions: ListActions }) {
  return (
    <>
      <Button variant="ghost" onClick={() => actions.openDocument(index)}>View</Button>
      <Button variant="ghost" onClick={() => actions.versions(d)}>Versions</Button>
      {d.can.edit && <Button variant="ghost" onClick={() => actions.editDocument(d)}>Edit</Button>}
      {d.can.delete && <Button variant="danger" onClick={() => actions.deleteDocument(d)}>Delete</Button>}
    </>
  )
}

export function DocumentList({ folders, documents, layout, sort, direction, onSort, actions }: Props) {
  if (layout === 'grid') {
    return (
      <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {folders.map((f) => (
          <li key={`f${f.id}`} className="rounded-xl border border-bd p-3">
            <button type="button" onClick={() => actions.openFolder(f)} className="flex w-full cursor-pointer items-center gap-2 text-left font-semibold text-ac hover:underline">
              <FolderIcon className="size-5 shrink-0" aria-hidden="true" />
              <span className="truncate">{f.name}</span>
            </button>
            <p className="mt-1 text-xs text-mu">{folderCounts(f)}</p>
            <div className="mt-2 flex flex-wrap"><FolderActions f={f} actions={actions} /></div>
          </li>
        ))}
        {documents.map((d, i) => (
          <li key={d.id} className="rounded-xl border border-bd p-3">
            <button type="button" onClick={() => actions.openDocument(i)} className="flex w-full cursor-pointer items-center gap-2 text-left font-medium hover:text-ac hover:underline">
              <FileText className="size-5 shrink-0 text-mu" aria-hidden="true" />
              <span className="truncate">{d.name}</span>
            </button>
            <p className="mt-1 truncate text-xs text-mu">{typeLabel(d.mime)} · {fileSize(d.size)} · {fmtDisplayDateTime(d.updated_at)}</p>
            {d.description && <p className="mt-1 line-clamp-2 text-sm">{d.description}</p>}
            {d.tags.length > 0 && <p className="mt-1 text-xs text-ac">{d.tags.map((t) => `#${t}`).join(' ')}</p>}
            <div className="mt-2 flex flex-wrap"><DocumentActions d={d} index={i} actions={actions} /></div>
          </li>
        ))}
      </ul>
    )
  }

  return (
    <TableScroll>
      <table className="w-full min-w-200 border-collapse text-sm">
        <thead>
          <tr>
            {COLUMNS.map((c) => (
              <th key={c.label} className={th} aria-sort={c.key === sort ? (direction === 'asc' ? 'ascending' : 'descending') : undefined}>
                {c.key ? (
                  <button type="button" onClick={() => onSort(c.key!)} className="inline-flex cursor-pointer items-center gap-1 uppercase hover:text-tx">
                    {c.label}
                    {c.key === sort && (direction === 'asc' ? <ArrowUp className="size-3" aria-hidden="true" /> : <ArrowDown className="size-3" aria-hidden="true" />)}
                  </button>
                ) : c.label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {folders.map((f) => (
            <tr key={`f${f.id}`}>
              <td className={td}>
                <button type="button" onClick={() => actions.openFolder(f)} className="inline-flex cursor-pointer items-center gap-2 font-semibold text-ac hover:underline">
                  <FolderIcon className="size-4" aria-hidden="true" />
                  {f.name}
                </button>
              </td>
              <td className={td + ' text-mu'} colSpan={4}>{folderCounts(f)}</td>
              <td className={td + ' text-right whitespace-nowrap'}><FolderActions f={f} actions={actions} /></td>
            </tr>
          ))}
          {documents.map((d, i) => (
            <tr key={d.id}>
              <td className={td}>
                <button type="button" onClick={() => actions.openDocument(i)} className="cursor-pointer text-left hover:text-ac hover:underline">
                  {d.name}
                </button>
                {d.description && <p className="text-xs text-mu">{d.description}</p>}
                {d.tags.length > 0 && <p className="text-xs text-ac">{d.tags.map((t) => `#${t}`).join(' ')}</p>}
              </td>
              <td className={td}>{typeLabel(d.mime)}</td>
              <td className={td + ' whitespace-nowrap'}>{fileSize(d.size)}</td>
              <td className={td + ' whitespace-nowrap'}>{fmtDisplayDateTime(d.updated_at)}</td>
              <td className={td}>{d.uploaded_by?.name ?? '-'}</td>
              <td className={td + ' text-right whitespace-nowrap'}><DocumentActions d={d} index={i} actions={actions} /></td>
            </tr>
          ))}
        </tbody>
      </table>
    </TableScroll>
  )
}
