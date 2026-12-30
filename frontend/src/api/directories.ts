import { api, ApiError, csrfToken, queryString } from './client'

// tracker-2-phase4-directories. Folders, documents, versions, grants and trash. `can` only shapes the UI:
// the server checks every request and answers 404 for anything the user may not see.

export type AccessLevel = 'view' | 'edit' | 'manage'

export interface FolderDto {
  id: number
  parent_id: number | null
  name: string
  managers_only: boolean
  folder_count: number
  document_count: number
  total_document_count: number
  can: { create: boolean; manage: boolean }
}

export interface DirectoryTree {
  folders: FolderDto[]
  canCreateRoot: boolean
}

export interface DocumentDto {
  id: number
  name: string
  description: string | null
  tags: string[]
  folder_id: number
  // Folder names from the root down.
  folder_path: string[]
  project_id: number | null
  invoice_id: number | null
  size: number | null
  mime: string | null
  version: number | null
  updated_at: string
  created_at: string
  uploaded_by: { id: number; name: string } | null
  can: { edit: boolean; delete: boolean; manage: boolean }
}

export interface DocumentPage {
  data: DocumentDto[]
  meta?: { current_page: number; last_page: number; per_page: number; total: number }
}

export interface VersionDto {
  id: number
  number: number
  size: number
  mime: string
  sha256: string
  is_current: boolean
  uploaded_by: { id: number; name: string } | null
  created_at: string
}

export interface GrantDto {
  id: number
  role: 'Admin' | 'Staff' | null
  user: { id: number; name: string } | null
  level: AccessLevel
  inherited: boolean
  source_folder: { id: number; name: string } | null
}

export interface FolderGrants {
  direct: GrantDto[]
  inherited: GrantDto[]
  managers_only: boolean
}

export type GrantSubject = { role: 'Admin' | 'Staff' } | { user_id: number }

export interface TrashItem {
  type: 'folder' | 'document'
  id: number
  name: string
  location: string[]
  deleted_by: { id: number; name: string } | null
  deleted_at: string
  days_left: number
}

export type SortKey = 'name' | 'type' | 'size' | 'updated_at'

export interface DocumentFilters {
  q?: string
  folder_id?: number
  recursive?: boolean
  tag?: string
  type?: 'image' | 'pdf' | 'text' | 'office' | 'archive'
  sort?: SortKey
  direction?: 'asc' | 'desc'
  page?: number
  per_page?: number
}

// One entry per file of an upload request. A failed file never stops the others (requirement 3.2).
export interface UploadResult {
  name: string
  ok: boolean
  status: number
  error?: string
  document?: DocumentDto
}

export interface UploadOptions {
  descriptions?: string[]
  replace?: boolean
  projectId?: number
  onProgress?: (fraction: number) => void
  signal?: AbortSignal
}

// fetch cannot report upload progress, so uploads use XMLHttpRequest with the same cookie and XSRF
// handling as client.ts. Resolves with the parsed JSON body, rejects with ApiError like the client does.
export async function upload<T>(path: string, form: FormData, { onProgress, signal }: Pick<UploadOptions, 'onProgress' | 'signal'> = {}): Promise<T> {
  const token = await csrfToken()
  return new Promise<T>((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open('POST', `/api${path}`)
    xhr.withCredentials = true
    xhr.setRequestHeader('Accept', 'application/json')
    xhr.setRequestHeader('X-XSRF-TOKEN', token)
    xhr.upload.onprogress = (e) => {
      if (e.lengthComputable) onProgress?.(e.loaded / e.total)
    }
    xhr.onload = () => {
      let body: { message?: string; errors?: Record<string, string[]> } & Record<string, unknown> = {}
      try {
        body = JSON.parse(xhr.responseText)
      } catch {
        // Non-JSON bodies, such as a web server's 413 page.
      }
      if (xhr.status >= 200 && xhr.status < 300) resolve(body as T)
      else if (xhr.status === 413) reject(new ApiError(413, 'The file is larger than the server allows.'))
      else reject(new ApiError(xhr.status, body.message ?? xhr.statusText, body.errors ?? {}))
    }
    xhr.onerror = () => reject(new ApiError(0, 'The upload failed. Check your connection and try again.'))
    xhr.onabort = () => reject(new ApiError(0, 'Upload cancelled.'))
    signal?.addEventListener('abort', () => xhr.abort())
    xhr.send(form)
  })
}

function uploadForm(files: File[], { descriptions = [], replace, projectId }: UploadOptions): FormData {
  const form = new FormData()
  files.forEach((f, i) => {
    form.append('files[]', f)
    form.append(`descriptions[${i}]`, descriptions[i] ?? '')
  })
  if (replace) form.append('replace', '1')
  if (projectId) form.append('project_id', String(projectId))
  return form
}

// Same-origin URLs, authorised by the session cookie. Never a storage path (requirement 9.2).
export const previewUrl = (id: number) => `/api/v1/documents/${id}/preview`
export const downloadUrl = (id: number) => `/api/v1/documents/${id}/download`
export const versionDownloadUrl = (id: number, versionId: number) => `/api/v1/documents/${id}/versions/${versionId}/download`

export const directoriesApi = {
  tree: async (): Promise<DirectoryTree> => {
    const res = await api.get<{ data: FolderDto[]; meta: { can_create_root: boolean } }>('/v1/directories/tree')
    return { folders: res.data, canCreateRoot: res.meta.can_create_root }
  },
  createFolder: (input: { name: string; parent_id: number | null }) => api.post<{ data: FolderDto }>('/v1/folders', input),
  updateFolder: (id: number, input: { name?: string; parent_id?: number | null }) => api.patch<{ data: FolderDto }>(`/v1/folders/${id}`, input),
  deleteFolder: async (id: number) => (await api.delete<{ data: { folders: number; documents: number } }>(`/v1/folders/${id}`)).data,

  folderDocuments: (folderId: number, filters: DocumentFilters = {}) =>
    api.get<DocumentPage>(`/v1/folders/${folderId}/documents${queryString(filters)}`),
  search: (filters: DocumentFilters) => api.get<DocumentPage>(`/v1/documents${queryString(filters)}`),
  projectDocuments: (projectId: number, page = 1) => api.get<DocumentPage>(`/v1/projects/${projectId}/documents${queryString({ page })}`),
  tags: async (q = '') => (await api.get<{ data: { tag: string; count: number }[] }>(`/v1/documents/tags${queryString({ q })}`)).data,

  upload: async (folderId: number, files: File[], options: UploadOptions = {}) =>
    (await upload<{ results: UploadResult[] }>(`/v1/folders/${folderId}/documents`, uploadForm(files, options), options)).results,
  updateDocument: (id: number, input: { name?: string; description?: string | null; tags?: string[]; project_id?: number | null }) =>
    api.patch<{ data: DocumentDto }>(`/v1/documents/${id}`, input),
  deleteDocument: (id: number) => api.delete<{ data: { documents: number } }>(`/v1/documents/${id}`),

  versions: async (id: number) => (await api.get<{ data: VersionDto[] }>(`/v1/documents/${id}/versions`)).data,
  uploadVersion: (id: number, file: File, options: Pick<UploadOptions, 'onProgress' | 'signal'> = {}) => {
    const form = new FormData()
    form.append('file', file)
    return upload<{ data: DocumentDto }>(`/v1/documents/${id}/versions`, form, options)
  },
  restoreVersion: (id: number, versionId: number) => api.post<{ data: DocumentDto }>(`/v1/documents/${id}/versions/${versionId}/restore`),

  grants: async (folderId: number) => (await api.get<{ data: FolderGrants }>(`/v1/folders/${folderId}/grants`)).data,
  setGrant: (folderId: number, subject: GrantSubject, level: AccessLevel) =>
    api.put<{ data: GrantDto }>(`/v1/folders/${folderId}/grants`, { ...subject, level }),
  removeGrant: (folderId: number, subject: GrantSubject) => api.delete(`/v1/folders/${folderId}/grants${queryString(subject)}`),

  trash: async () => (await api.get<{ data: TrashItem[]; meta: { retention_days: number } }>('/v1/trash')),
  restore: (type: TrashItem['type'], id: number) =>
    api.post<{ data: { moved_to_root: boolean }; message: string }>(`/v1/trash/${type}/${id}/restore`),
  purge: (type: TrashItem['type'], id: number) => api.delete(`/v1/trash/${type}/${id}`),

  invoiceDocuments: async (invoiceId: number) => (await api.get<{ data: DocumentDto[] }>(`/v1/invoices/${invoiceId}/documents`)).data,
  uploadInvoiceDocuments: async (invoiceId: number, files: File[], options: UploadOptions = {}) =>
    (await upload<{ results: UploadResult[] }>(`/v1/invoices/${invoiceId}/documents`, uploadForm(files, options), options)).results,
  detachInvoiceDocument: (invoiceId: number, documentId: number) => api.delete(`/v1/invoices/${invoiceId}/documents/${documentId}`),
}
