import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { LayoutGrid, List, Search, Sparkles, Trash2 } from 'lucide-react'
import { directoriesApi, type DocumentDto, type FolderDto, type SortKey } from '../api/directories'
import { FormDialog, type FieldDef, type FormValues } from '../components/FormDialog'
import { Button, Card, EmptyState, ErrorState, Modal, Skeleton } from '../components/ui'
import { useFeedback } from '../feedback/useFeedback'
import {
  useCreateFolder,
  useDeleteDocument,
  useDeleteFolder,
  useDirectoryTree,
  useFolderDocuments,
  useUpdateFolder,
} from '../hooks/useDirectories'
import { useDebounced } from '../hooks/useDebounced'
import { useAiStatus } from '../hooks/useAi'
import { useMe } from '../store/useMe'
import { AskDocuments } from '../features/directories/AskDocuments'
import { DocumentList, type Layout, type ListActions } from '../features/directories/DocumentList'
import { EditDocumentDialog } from '../features/directories/EditDocumentDialog'
import { FileViewer } from '../features/directories/FileViewer'
import { Breadcrumbs, FolderTree } from '../features/directories/FolderTree'
import { childrenOf, parseFolderParam, roots, subtreeIds } from '../features/directories/path'
import { PermissionsDialog } from '../features/directories/PermissionsDialog'
import { SearchResults } from '../features/directories/SearchResults'
import { TrashView } from '../features/directories/TrashView'
import { filesFromDrop } from '../features/directories/drop'
import { UploadZone } from '../features/directories/UploadZone'
import { VersionsPanel } from '../features/directories/VersionsPanel'

type Dialog =
  | { kind: 'newFolder' }
  | { kind: 'renameFolder'; folder: FolderDto }
  | { kind: 'moveFolder'; folder: FolderDto }
  | { kind: 'access'; folder: FolderDto }
  | { kind: 'upload'; files: File[] }
  | { kind: 'editDocument'; doc: DocumentDto }
  | { kind: 'versions'; doc: DocumentDto }
  | null

const FOLDER_FIELDS: FieldDef[] = [{ key: 'name', label: 'Folder name' }]
const TOP = 'top'

// tracker-2-phase4-directories, requirement 12: the nine preserved features, now served by the API, with
// search, versions, access, tags, Trash and drag and drop. The selected folder lives in ?folder=.
export default function DirectoriesPage() {
  const { isManager } = useMe()
  const { confirm } = useFeedback()
  const [params, setParams] = useSearchParams()
  const tree = useDirectoryTree()
  const folders = tree.data?.folders ?? []
  const selected = parseFolderParam(params.get('folder'), folders)
  const current = folders.find((f) => f.id === selected) ?? null
  const inTrash = params.get('view') === 'trash' && isManager

  const ai = useAiStatus()
  const [asking, setAsking] = useState(false)
  const [search, setSearch] = useState(params.get('q') ?? '')
  const q = useDebounced(search.trim(), 300)
  const [searchPage, setSearchPage] = useState(1)
  const [layout, setLayout] = useState<Layout>('list')
  const [sort, setSort] = useState<SortKey>('name')
  const [direction, setDirection] = useState<'asc' | 'desc'>('asc')
  const [dialog, setDialog] = useState<Dialog>(null)
  const [viewer, setViewer] = useState<{ docs: DocumentDto[]; index: number } | null>(null)
  const [dragOver, setDragOver] = useState(false)

  const documents = useFolderDocuments(selected, { sort, direction })
  const createFolder = useCreateFolder()
  const updateFolder = useUpdateFolder()
  const deleteFolder = useDeleteFolder()
  const deleteDocument = useDeleteDocument()

  function go(next: { folder?: number | null; view?: 'trash' | null }) {
    const p = new URLSearchParams()
    if (next.folder) p.set('folder', String(next.folder))
    if (next.view) p.set('view', next.view)
    setParams(p)
    setSearch('')
  }

  function onSort(key: SortKey) {
    if (key === sort) setDirection(direction === 'asc' ? 'desc' : 'asc')
    else {
      setSort(key)
      setDirection(key === 'updated_at' || key === 'size' ? 'desc' : 'asc')
    }
  }

  const docs = selected === null ? [] : documents.data?.data ?? []
  const childFolders = selected === null ? roots(folders) : childrenOf(folders, selected)
  const canCreateHere = selected === null ? Boolean(tree.data?.canCreateRoot) : Boolean(current?.can.create)
  const canUpload = current?.can.create ?? false

  async function saveFolder(values: FormValues, existing?: FolderDto) {
    const name = String(values.name).trim()
    if (!name) return 'Enter a folder name.'
    // Unique among siblings ignoring case (preserved feature). The server enforces the same rule.
    const siblings = childrenOf(folders, existing ? existing.parent_id : selected)
    if (siblings.some((f) => f.id !== existing?.id && f.name.toLowerCase() === name.toLowerCase())) {
      return 'A folder with this name already exists here.'
    }
    if (existing) await updateFolder.mutateAsync({ id: existing.id, name })
    else await createFolder.mutateAsync({ name, parent_id: selected })
    setDialog(null)
  }

  const actions: ListActions = {
    openFolder: (f) => go({ folder: f.id }),
    renameFolder: (folder) => setDialog({ kind: 'renameFolder', folder }),
    moveFolder: (folder) => setDialog({ kind: 'moveFolder', folder }),
    folderAccess: (folder) => setDialog({ kind: 'access', folder }),
    deleteFolder: async (f) => {
      // Requirement 2.5: name what goes with it when the folder is not empty.
      const sub = subtreeIds(folders, f.id).size - 1
      const files = f.total_document_count
      const message = sub > 0 || files > 0
        ? `Delete "${f.name}" with ${sub} ${sub === 1 ? 'folder' : 'folders'} and ${files} ${files === 1 ? 'file' : 'files'} inside it? It goes to the Trash for 30 days.`
        : `Delete the empty folder "${f.name}"?`
      if (await confirm(message)) deleteFolder.mutate(f.id)
    },
    openDocument: (index) => setViewer({ docs, index }),
    editDocument: (doc) => setDialog({ kind: 'editDocument', doc }),
    versions: (doc) => setDialog({ kind: 'versions', doc }),
    deleteDocument: async (d) => {
      if (await confirm(`Delete the file "${d.name}"? It goes to the Trash for 30 days.`)) deleteDocument.mutate(d.id)
    },
  }

  if (tree.isPending) return <Skeleton className="h-96" />
  if (tree.isError) return <ErrorState message="Directories could not be loaded." onRetry={() => void tree.refetch()} />

  // Destinations for a move: folders the user manages, outside the folder itself.
  const moveTargets = (f: FolderDto) => {
    const blocked = subtreeIds(folders, f.id)
    return folders.filter((t) => t.can.manage && !blocked.has(t.id) && t.id !== f.parent_id)
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
        {inTrash ? <h2 className="text-lg font-semibold">Trash</h2> : <Breadcrumbs folders={folders} selected={selected} onSelect={(id) => go({ folder: id })} />}
        <div className="flex flex-wrap gap-2">
          {isManager && (
            <Button onClick={() => go(inTrash ? { folder: null } : { view: 'trash' })}>
              <Trash2 className="mr-1 inline size-4" aria-hidden="true" />
              {inTrash ? 'Back to folders' : 'Trash'}
            </Button>
          )}
          {!inTrash && canCreateHere && <Button onClick={() => setDialog({ kind: 'newFolder' })}>+ New folder</Button>}
          {!inTrash && canUpload && <Button variant="primary" onClick={() => setDialog({ kind: 'upload', files: [] })}>Upload files</Button>}
        </div>
      </div>

      <div className="grid gap-4 lg:grid-cols-[15rem_1fr]">
        <Card className="!mb-0 hidden self-start lg:block">
          <FolderTree folders={folders} selected={selected} onSelect={(id) => go({ folder: id })} />
        </Card>

        <Card className="!mb-0 min-w-0">
          {inTrash ? (
            <TrashView />
          ) : (
            <>
              {ai.enabled && (
                <div className="mb-3 flex gap-1" role="group" aria-label="Search mode">
                  <Button variant={asking ? 'default' : 'primary'} aria-pressed={!asking} onClick={() => setAsking(false)}>Files</Button>
                  <Button variant={asking ? 'primary' : 'default'} aria-pressed={asking} onClick={() => setAsking(true)}>
                    <Sparkles className="mr-1 inline size-4" aria-hidden="true" />Ask documents
                  </Button>
                </div>
              )}
              {asking && ai.enabled ? (
                <AskDocuments
                  mode={ai.mode}
                  folderId={selected}
                  onOpenFolder={(id) => {
                    setAsking(false)
                    go({ folder: id })
                  }}
                  onOpenDocument={(list, index) => setViewer({ docs: list, index })}
                />
              ) : (
              <>
              <div className="mb-3 flex flex-wrap items-center gap-2">
                <label className="flex min-w-56 flex-1 items-center gap-2 rounded-lg border border-bd px-2.5 py-1.5">
                  <Search className="size-4 text-mu" aria-hidden="true" />
                  <input
                    type="search"
                    aria-label="Search files"
                    placeholder="Search all folders by name, description or tag"
                    value={search}
                    maxLength={100}
                    onChange={(e) => {
                      setSearch(e.target.value)
                      setSearchPage(1)
                    }}
                    className="w-full bg-transparent text-sm outline-none"
                  />
                </label>
                {!q && (
                  <div className="flex gap-1" role="group" aria-label="Layout">
                    <Button variant={layout === 'list' ? 'primary' : 'default'} aria-label="List layout" aria-pressed={layout === 'list'} onClick={() => setLayout('list')}>
                      <List className="size-4" />
                    </Button>
                    <Button variant={layout === 'grid' ? 'primary' : 'default'} aria-label="Grid layout" aria-pressed={layout === 'grid'} onClick={() => setLayout('grid')}>
                      <LayoutGrid className="size-4" />
                    </Button>
                  </div>
                )}
              </div>

              {q ? (
                <SearchResults
                  q={q}
                  page={searchPage}
                  onPage={setSearchPage}
                  onOpenFolder={(id) => go({ folder: id })}
                  onOpenDocument={(list, index) => setViewer({ docs: list, index })}
                />
              ) : (
                <div
                  data-testid="folder-drop"
                  onDragOver={(e) => {
                    if (!canUpload) return
                    e.preventDefault()
                    setDragOver(true)
                  }}
                  onDragLeave={() => setDragOver(false)}
                  onDrop={(e) => {
                    if (!canUpload) return
                    e.preventDefault()
                    setDragOver(false)
                    void filesFromDrop(e).then((files) => files.length && setDialog({ kind: 'upload', files }))
                  }}
                  className={`rounded-xl transition ${dragOver ? 'outline-2 outline-dashed outline-ac' : ''}`}
                >
                  {selected !== null && documents.isPending && <Skeleton className="h-40" />}
                  {selected !== null && documents.isError && (
                    <ErrorState message="The files could not be loaded." onRetry={() => void documents.refetch()} />
                  )}
                  {(selected === null || documents.data) && (
                    childFolders.length === 0 && docs.length === 0 ? (
                      <EmptyState
                        title="This folder is empty"
                        message={canUpload ? 'Create a folder, or drop files here to upload them.' : canCreateHere ? 'Create a folder to get started.' : 'Nothing has been shared with you here yet.'}
                      />
                    ) : (
                      <DocumentList folders={childFolders} documents={docs} layout={layout} sort={sort} direction={direction} onSort={onSort} actions={actions} />
                    )
                  )}
                </div>
              )}
              </>
              )}
            </>
          )}
        </Card>
      </div>

      {dialog?.kind === 'newFolder' && (
        <FormDialog title="New folder" fields={FOLDER_FIELDS} onSubmit={(v) => saveFolder(v)} onClose={() => setDialog(null)} />
      )}
      {dialog?.kind === 'renameFolder' && (
        <FormDialog
          title="Rename folder"
          fields={FOLDER_FIELDS}
          initial={{ name: dialog.folder.name }}
          onSubmit={(v) => saveFolder(v, dialog.folder)}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog?.kind === 'moveFolder' && (
        <FormDialog
          title={`Move ${dialog.folder.name}`}
          submitLabel="Move"
          fields={[{
            key: 'target',
            label: 'Move into',
            type: 'select',
            choices: [
              ...(tree.data?.canCreateRoot && dialog.folder.parent_id !== null ? [{ value: TOP, label: 'Top level' }] : []),
              ...moveTargets(dialog.folder).map((t) => ({ value: String(t.id), label: t.name })),
            ],
          }]}
          onSubmit={async (v) => {
            if (!v.target) return 'There is no folder you can move this into.'
            await updateFolder.mutateAsync({ id: dialog.folder.id, parent_id: v.target === TOP ? null : Number(v.target) })
            setDialog(null)
          }}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog?.kind === 'access' && <PermissionsDialog folder={dialog.folder} onClose={() => setDialog(null)} />}
      {dialog?.kind === 'upload' && current && (
        <Modal title={`Upload to ${current.name}`} onClose={() => setDialog(null)}>
          <UploadZone
            initial={dialog.files}
            onClose={() => setDialog(null)}
            upload={async (file, { description, replace, onProgress }) =>
              (await directoriesApi.upload(current.id, [file], { descriptions: [description], replace, onProgress }))[0]}
          />
        </Modal>
      )}
      {dialog?.kind === 'editDocument' && <EditDocumentDialog doc={dialog.doc} onClose={() => setDialog(null)} />}
      {dialog?.kind === 'versions' && <VersionsPanel doc={dialog.doc} onClose={() => setDialog(null)} />}
      {viewer && (
        <FileViewer
          documents={viewer.docs}
          index={viewer.index}
          onIndexChange={(index) => setViewer({ ...viewer, index })}
          onClose={() => setViewer(null)}
        />
      )}
    </>
  )
}
