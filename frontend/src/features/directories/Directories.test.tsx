// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Route, Routes } from 'react-router-dom'
import { renderWithProviders } from '../../test/renderWithProviders'
import type { DocumentDto, FolderDto } from '../../api/directories'
import DirectoriesPage from '../../pages/DirectoriesPage'
import { FileViewer } from './FileViewer'
import { UploadZone, type UploadOne } from './UploadZone'

const folder = (over: Partial<FolderDto> = {}): FolderDto => ({
  id: 1, parent_id: null, name: 'Operations', managers_only: false, folder_count: 0, document_count: 1, total_document_count: 1,
  can: { create: true, manage: true }, ...over,
})
const doc = (over: Partial<DocumentDto> = {}): DocumentDto => ({
  id: 10, name: 'SOP-v1.pdf', description: 'Onboarding steps', tags: ['sop'], folder_id: 1, folder_path: ['Operations'],
  project_id: null, invoice_id: null, size: 2048, mime: 'application/pdf', version: 1,
  updated_at: '2026-12-10T03:00:00Z', created_at: '2026-12-10T03:00:00Z', uploaded_by: { id: 2, name: 'Wei' },
  can: { edit: true, delete: true, manage: true }, ...over,
})

const state = vi.hoisted(() => ({ folders: [] as FolderDto[], docs: [] as DocumentDto[], canCreateRoot: true }))
const idle = { mutate: vi.fn(), mutateAsync: vi.fn(), isPending: false }
const ok = (data: unknown) => ({ data, isPending: false, isError: false, refetch: vi.fn() })

vi.mock('../../hooks/useDirectories', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../../hooks/useDirectories')>()),
  useDirectoryTree: () => ok({ folders: state.folders, canCreateRoot: state.canCreateRoot }),
  useFolderDocuments: () => ok({ data: state.docs }),
  useDocumentSearch: () => ok({ data: [] }),
  useCreateFolder: () => idle,
  useUpdateFolder: () => idle,
  useDeleteFolder: () => idle,
  useDeleteDocument: () => idle,
}))

describe('UploadZone', () => {
  it('uploads each file with its own status and keeps going after a failure', async () => {
    const upload = vi.fn<UploadOne>(async (file, { onProgress }) => {
      onProgress(0.5)
      return file.name === 'bad.pdf'
        ? { name: file.name, ok: false, status: 422, error: 'This file type is not allowed.' }
        : { name: file.name, ok: true, status: 201 }
    })
    renderWithProviders(<UploadZone upload={upload} />)

    await userEvent.upload(screen.getByLabelText('Choose files to upload'), [
      new File(['a'], 'bad.pdf', { type: 'application/pdf' }),
      new File(['b'], 'good.pdf', { type: 'application/pdf' }),
    ])
    await userEvent.type(screen.getByLabelText('Description for good.pdf'), 'Signed copy')
    await userEvent.click(screen.getByRole('button', { name: 'Upload 2 files' }))

    expect(await screen.findByText('This file type is not allowed.')).toBeTruthy()
    expect(await screen.findByLabelText('Uploaded')).toBeTruthy()
    expect(upload).toHaveBeenCalledTimes(2)
    expect(upload.mock.calls[1][1].description).toBe('Signed copy')

    // Retry sends only the failed file again.
    upload.mockResolvedValueOnce({ name: 'bad.pdf', ok: true, status: 201 })
    await userEvent.click(screen.getByRole('button', { name: 'Retry' }))
    await waitFor(() => expect(screen.getAllByLabelText('Uploaded')).toHaveLength(2))
    expect(upload).toHaveBeenCalledTimes(3)
  })

  it('offers a new version when the name already exists', async () => {
    const upload = vi.fn<UploadOne>(async (file, { replace }) =>
      replace ? { name: file.name, ok: true, status: 201 } : { name: file.name, ok: false, status: 409, error: 'A file with this name already exists.' })
    renderWithProviders(<UploadZone upload={upload} />)
    await userEvent.upload(screen.getByLabelText('Choose files to upload'), new File(['a'], 'SOP-v1.pdf'))
    await userEvent.click(screen.getByRole('button', { name: 'Upload' }))
    await userEvent.click(await screen.findByRole('button', { name: 'Upload as a new version' }))
    expect(await screen.findByLabelText('Uploaded')).toBeTruthy()
    expect(upload.mock.calls[1][1].replace).toBe(true)
  })

  it('stages dropped files', async () => {
    renderWithProviders(<UploadZone upload={vi.fn<UploadOne>()} />)
    const file = new File(['x'], 'dropped.png', { type: 'image/png' })
    fireEvent.drop(screen.getByTestId('upload-drop'), { dataTransfer: { files: [file], items: [] } })
    expect(await screen.findByText('dropped.png')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Upload' })).toBeTruthy()
  })
})

describe('FileViewer', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('moves through the folder listing with the arrow keys and closes on Escape', () => {
    const onIndexChange = vi.fn()
    const onClose = vi.fn()
    const docs = [doc({ id: 1, name: 'a.png', mime: 'image/png' }), doc({ id: 2, name: 'b.png', mime: 'image/png' })]
    renderWithProviders(<FileViewer documents={docs} index={0} onIndexChange={onIndexChange} onClose={onClose} />)

    expect(screen.getByRole('img', { name: 'a.png' }).getAttribute('src')).toBe('/api/v1/documents/1/preview')
    fireEvent.keyDown(window, { key: 'ArrowLeft' })
    expect(onIndexChange).not.toHaveBeenCalled()
    fireEvent.keyDown(window, { key: 'ArrowRight' })
    expect(onIndexChange).toHaveBeenCalledWith(1)
    fireEvent.keyDown(window, { key: 'Escape' })
    expect(onClose).toHaveBeenCalled()
  })

  it('shows text files as text, never as HTML', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response('<img src=x onerror=alert(1)> hello')))
    renderWithProviders(<FileViewer documents={[doc({ name: 'notes.txt', mime: 'text/plain' })]} index={0} onIndexChange={vi.fn()} onClose={vi.fn()} />)
    expect(await screen.findByText('<img src=x onerror=alert(1)> hello')).toBeTruthy()
    expect(document.querySelector('img')).toBeNull()
  })

  it('offers only a download for types it cannot preview', () => {
    renderWithProviders(<FileViewer documents={[doc({ name: 'plan.docx', mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' })]} index={0} onIndexChange={vi.fn()} onClose={vi.fn()} />)
    expect(screen.getByText("This file type can't be previewed here.")).toBeTruthy()
    expect(screen.getByRole('link', { name: 'Download plan.docx' }).getAttribute('href')).toBe('/api/v1/documents/10/download')
  })
})

describe('DirectoriesPage', () => {
  beforeEach(() => {
    state.folders = [folder()]
    state.docs = [doc()]
    state.canCreateRoot = true
  })

  const renderPage = (role: 'Admin' | 'Staff', url = '/directories?folder=1') =>
    renderWithProviders(
      <Routes><Route path="/directories" element={<DirectoriesPage />} /></Routes>,
      { initialEntries: [url], role },
    )

  it('shows every action to a Manager', () => {
    renderPage('Admin')
    expect(screen.getByRole('button', { name: 'Trash' })).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Upload files' })).toBeTruthy()
    const row = screen.getByText('SOP-v1.pdf').closest('tr')!
    expect(within(row).getByRole('button', { name: 'Edit' })).toBeTruthy()
    expect(within(row).getByRole('button', { name: 'Delete' })).toBeTruthy()
    expect(screen.getByText('Wei')).toBeTruthy()
  })

  it('hides actions the user has no rights for', () => {
    state.folders = [folder({ can: { create: false, manage: false } }), folder({ id: 2, parent_id: 1, name: 'Templates', can: { create: false, manage: false } })]
    state.docs = [doc({ can: { edit: false, delete: false, manage: false } })]
    state.canCreateRoot = false
    renderPage('Staff')

    expect(screen.queryByRole('button', { name: 'Trash' })).toBeNull()
    expect(screen.queryByRole('button', { name: 'Upload files' })).toBeNull()
    expect(screen.queryByRole('button', { name: '+ New folder' })).toBeNull()
    const fileRow = screen.getByText('SOP-v1.pdf').closest('tr')!
    expect(within(fileRow).getByRole('button', { name: 'View' })).toBeTruthy()
    expect(within(fileRow).queryByRole('button', { name: 'Edit' })).toBeNull()
    expect(within(fileRow).queryByRole('button', { name: 'Delete' })).toBeNull()
    const folderRow = screen.getAllByText('Templates').find((el) => el.closest('tr'))!.closest('tr')!
    expect(within(folderRow).queryByRole('button', { name: 'Rename' })).toBeNull()
  })

  it('keeps the folder in the URL and shows the breadcrumb with Up', async () => {
    state.folders = [folder(), folder({ id: 2, parent_id: 1, name: 'Templates' })]
    state.docs = []
    renderPage('Admin', '/directories?folder=2')
    const crumbs = screen.getByRole('navigation', { name: 'Breadcrumb' })
    expect(within(crumbs).getByRole('button', { name: 'Templates' }).getAttribute('aria-current')).toBe('page')
    await userEvent.click(within(crumbs).getByRole('button', { name: '← Up' }))
    expect(within(screen.getByRole('navigation', { name: 'Breadcrumb' })).queryByRole('button', { name: 'Templates' })).toBeNull()
  })
})
