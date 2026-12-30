// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../../test/renderWithProviders'
import type { AiSearchResult } from '../../api/ai'
import type { DocumentDto } from '../../api/directories'
import { AskDocuments } from './AskDocuments'

const search = vi.hoisted(() => vi.fn())
vi.mock('../../api/ai', async (orig) => ({ ...(await orig<typeof import('../../api/ai')>()), aiApi: { search } }))
vi.mock('../../hooks/useAi', () => ({
  useAiNotice: () => ({ data: { accepted_at: '2026-12-29T00:00:00Z' }, refetch: vi.fn() }),
  useAcceptAiNotice: () => ({ mutate: vi.fn(), isPending: false }),
}))

const doc = (over: Partial<DocumentDto> = {}): DocumentDto => ({
  id: 3, name: 'leave-policy.txt', description: null, tags: [], folder_id: 4, folder_path: ['Operations'], project_id: null, invoice_id: null,
  size: 120, mime: 'text/plain', version: 2, updated_at: '2026-12-10T03:00:00Z', created_at: '2026-12-10T03:00:00Z', uploaded_by: null,
  can: { edit: false, delete: false, manage: false }, ...over,
})
const result = (over: Partial<AiSearchResult> = {}): AiSearchResult => ({
  results: [{ document: doc(), snippet: 'Staff get 14 days of annual leave.', score: 0.9, citation: 1 }],
  answer: 'Staff get 14 days of annual leave a year. [1]',
  citations: [{ n: 1, document_id: 3, name: 'leave-policy.txt', folder_id: 4, folder_path: ['Operations'], version: 2, chunk_id: 8 }],
  demo: true,
  message: null,
  ...over,
})

beforeEach(() => vi.clearAllMocks())

describe('AskDocuments', () => {
  it('shows the answer with its sources and the demo label, and opens the folder', async () => {
    search.mockResolvedValue(result())
    const onOpenFolder = vi.fn()
    renderWithProviders(<AskDocuments mode="demo" folderId={null} onOpenFolder={onOpenFolder} onOpenDocument={vi.fn()} />)

    await userEvent.type(screen.getByLabelText('Ask about your documents'), 'how much annual leave')
    await userEvent.click(screen.getByRole('button', { name: 'Ask' }))

    expect(search).toHaveBeenCalledWith({ query: 'how much annual leave', answer: true, folder_id: undefined })
    expect(await screen.findByText('Staff get 14 days of annual leave a year. [1]')).toBeTruthy()
    expect(screen.getByText('Demo output')).toBeTruthy()
    expect(screen.getByRole('complementary', { name: 'Sources' }).textContent).toContain('[1] leave-policy.txt')
    await userEvent.click(screen.getByRole('button', { name: 'Open folder' }))
    expect(onOpenFolder).toHaveBeenCalledWith(4)
  })

  it('says when nothing relevant was found and shows no answer', async () => {
    search.mockResolvedValue(result({ results: [], answer: null, citations: [], message: 'Nothing relevant was found in the documents you can open.' }))
    renderWithProviders(<AskDocuments mode="live" folderId={2} onOpenFolder={vi.fn()} onOpenDocument={vi.fn()} />)

    await userEvent.click(screen.getByLabelText('This folder only'))
    await userEvent.type(screen.getByLabelText('Ask about your documents'), 'tax filing')
    await userEvent.click(screen.getByRole('button', { name: 'Ask' }))

    expect(search).toHaveBeenCalledWith({ query: 'tax filing', answer: true, folder_id: 2 })
    expect(await screen.findByText('Nothing relevant found')).toBeTruthy()
    expect(screen.queryByText(/AI generated/)).toBeNull()
  })
})
