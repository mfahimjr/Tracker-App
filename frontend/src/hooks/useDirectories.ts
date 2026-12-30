import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { directoriesApi, type AccessLevel, type DocumentFilters, type GrantSubject, type TrashItem } from '../api/directories'
import { useApiMutation } from './useApiMutation'

export const useDirectoryTree = () => useQuery({ queryKey: ['directory-tree'], queryFn: directoriesApi.tree })

export const useFolderDocuments = (folderId: number | null, filters: DocumentFilters) =>
  useQuery({
    queryKey: ['folder-documents', folderId, filters],
    queryFn: () => directoriesApi.folderDocuments(folderId!, { per_page: 100, ...filters }),
    enabled: folderId !== null,
    placeholderData: keepPreviousData,
  })

export const useDocumentSearch = (filters: DocumentFilters) =>
  useQuery({
    queryKey: ['document-search', filters],
    queryFn: () => directoriesApi.search(filters),
    enabled: Boolean(filters.q || filters.tag || filters.type),
    placeholderData: keepPreviousData,
  })

export const useProjectDocuments = (projectId: number, page: number) =>
  useQuery({ queryKey: ['project-documents', projectId, page], queryFn: () => directoriesApi.projectDocuments(projectId, page) })

export const useInvoiceDocuments = (invoiceId: number) =>
  useQuery({ queryKey: ['invoice-documents', invoiceId], queryFn: () => directoriesApi.invoiceDocuments(invoiceId) })

export const useDocumentTags = (q: string) =>
  useQuery({ queryKey: ['document-tags', q], queryFn: () => directoriesApi.tags(q), staleTime: 60_000 })

export const useVersions = (documentId: number) =>
  useQuery({ queryKey: ['document-versions', documentId], queryFn: () => directoriesApi.versions(documentId) })

export const useFolderGrants = (folderId: number) =>
  useQuery({ queryKey: ['folder-grants', folderId], queryFn: () => directoriesApi.grants(folderId) })

export const useTrash = (enabled: boolean) => useQuery({ queryKey: ['directory-trash'], queryFn: directoriesApi.trash, enabled })

// Any change to a folder or file can move counts in the tree and rows in lists and search.
export const DIRECTORY_KEYS = [
  'directory-tree', 'folder-documents', 'document-search', 'project-documents', 'invoice-documents',
  'document-tags', 'document-versions', 'directory-trash', 'invoices',
]

export const useCreateFolder = () =>
  useApiMutation((input: { name: string; parent_id: number | null }) => directoriesApi.createFolder(input), {
    invalidate: DIRECTORY_KEYS,
    success: 'Folder created',
    form: true,
  })

export const useUpdateFolder = () =>
  useApiMutation(({ id, ...input }: { id: number; name?: string; parent_id?: number | null }) => directoriesApi.updateFolder(id, input), {
    invalidate: DIRECTORY_KEYS,
    success: 'Folder saved',
    form: true,
  })

export const useDeleteFolder = () =>
  useApiMutation((id: number) => directoriesApi.deleteFolder(id), {
    invalidate: DIRECTORY_KEYS,
    success: 'Folder moved to the Trash',
  })

export const useUpdateDocument = () =>
  useApiMutation(
    ({ id, ...input }: { id: number; name?: string; description?: string | null; tags?: string[]; project_id?: number | null }) => directoriesApi.updateDocument(id, input),
    { invalidate: DIRECTORY_KEYS, success: 'File details saved', form: true },
  )

export const useDeleteDocument = () =>
  useApiMutation((id: number) => directoriesApi.deleteDocument(id), {
    invalidate: DIRECTORY_KEYS,
    success: 'File moved to the Trash',
  })

export const useRestoreVersion = () =>
  useApiMutation(({ id, versionId }: { id: number; versionId: number }) => directoriesApi.restoreVersion(id, versionId), {
    invalidate: DIRECTORY_KEYS,
    success: 'Version restored as the newest version',
  })

export const useSetGrant = () =>
  useApiMutation(
    ({ folderId, subject, level }: { folderId: number; subject: GrantSubject; level: AccessLevel }) => directoriesApi.setGrant(folderId, subject, level),
    { invalidate: ['folder-grants', ...DIRECTORY_KEYS], success: 'Access saved' },
  )

export const useRemoveGrant = () =>
  useApiMutation(({ folderId, subject }: { folderId: number; subject: GrantSubject }) => directoriesApi.removeGrant(folderId, subject), {
    invalidate: ['folder-grants', ...DIRECTORY_KEYS],
    success: 'Access removed',
  })

export const useRestoreTrash = () =>
  useApiMutation(({ type, id }: Pick<TrashItem, 'type' | 'id'>) => directoriesApi.restore(type, id), {
    invalidate: DIRECTORY_KEYS,
    success: (res) => res.message,
  })

export const usePurgeTrash = () =>
  useApiMutation(({ type, id }: Pick<TrashItem, 'type' | 'id'>) => directoriesApi.purge(type, id), {
    invalidate: DIRECTORY_KEYS,
    success: 'Deleted permanently',
  })

export const useDetachInvoiceDocument = () =>
  useApiMutation(({ invoiceId, documentId }: { invoiceId: number; documentId: number }) => directoriesApi.detachInvoiceDocument(invoiceId, documentId), {
    invalidate: DIRECTORY_KEYS,
    success: 'Attachment moved to the Trash',
  })
