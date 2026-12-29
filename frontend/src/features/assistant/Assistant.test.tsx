// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../../test/renderWithProviders'
import type { ChatMessage, Proposal } from '../../api/ai'
import { Assistant } from '../../components/Assistant'
import { SafeText } from './SafeText'
import { ProposalCard } from './ProposalCard'
import { SummaryEditor } from '../meetings/SummaryEditor'
import type { MeetingDto } from '../../api/meetings'

const state = vi.hoisted(() => ({
  ai: { enabled: true, mode: 'demo' as 'demo' | 'live', loaded: true },
  accepted: true as boolean,
  messages: [] as ChatMessage[],
}))
const api = vi.hoisted(() => ({
  create: vi.fn(async () => ({ id: 5, title: 'New chat', messages: [] })),
  send: vi.fn(),
  confirm: vi.fn(),
  dismiss: vi.fn(),
}))

vi.mock('../../hooks/useAi', () => ({
  useAiStatus: () => state.ai,
  useAiNotice: () => ({ data: { accepted_at: state.accepted ? '2026-12-29T00:00:00Z' : null }, refetch: vi.fn() }),
  useAcceptAiNotice: () => ({ mutate: vi.fn(), isPending: false }),
  useConversation: (id: number | null) => ({ data: id ? { id, title: 'Chat', messages: state.messages } : undefined, isPending: false }),
  useConversations: () => ({ data: [], isPending: false }),
  useDeleteConversation: () => ({ mutate: vi.fn() }),
}))
vi.mock('../../api/ai', async (orig) => ({ ...(await orig<typeof import('../../api/ai')>()), assistantApi: api }))
vi.mock('../../hooks/useUserOptions', () => ({ useUserOptions: () => ({ data: [{ id: 2, name: 'Aina' }] }) }))
vi.mock('../../hooks/useProjects', () => ({ useProjects: () => ({ data: { projects: [{ id: '7', name: 'Alpha portal' }] } }) }))

const reply = (over: Partial<ChatMessage> = {}): ChatMessage => ({
  id: 2, role: 'assistant', content: 'You have one action item:\n- Send the brochure', citations: [], demo: true, created_at: '2026-12-29T01:00:00Z', ...over,
})
const proposal = (over: Partial<Proposal> = {}): Proposal => ({
  id: 9, type: 'create_reminder', label: 'Create a reminder', params: { text: 'Send the report', remind_at: '2026-12-30T09:00' },
  status: 'open', expires_at: null, result: null, conversation_id: 5, meeting_id: null, ...over,
})

beforeEach(() => {
  state.ai = { enabled: true, mode: 'demo', loaded: true }
  state.accepted = true
  state.messages = []
  vi.clearAllMocks()
})

describe('SafeText', () => {
  it('never renders HTML and links only https URLs', () => {
    const { container } = renderWithProviders(
      <SafeText text={'<img src=x onerror=alert(1)> <b>bold</b>\n\n- see https://example.com/a\n- not javascript:alert(1) or http://plain.example'} />,
    )
    expect(container.querySelector('img')).toBeNull()
    expect(container.querySelector('b')).toBeNull()
    expect(screen.getByText(/<img src=x onerror=alert\(1\)>/)).toBeTruthy()
    const links = Array.from(container.querySelectorAll('a'))
    expect(links.map((a) => a.getAttribute('href'))).toEqual(['https://example.com/a'])
    expect(links[0].getAttribute('rel')).toContain('noopener')
    expect(container.querySelectorAll('li')).toHaveLength(2)
  })
})

describe('Assistant panel', () => {
  it('is hidden when AI is off', () => {
    state.ai = { enabled: false, mode: 'demo', loaded: true }
    renderWithProviders(<Assistant />)
    expect(screen.queryByRole('button', { name: 'Assistant' })).toBeNull()
  })

  it('keeps the welcome message, sends a question and shows the demo label', async () => {
    api.send.mockImplementation(async () => {
      state.messages = [{ id: 1, role: 'user', content: 'What are my action items?', citations: [], demo: false, created_at: '' }, reply()]
      return { message: reply(), proposals: [], title: 'What are my action items?' }
    })
    renderWithProviders(<Assistant />)
    await userEvent.click(screen.getByRole('button', { name: 'Assistant' }))
    expect(screen.getByText(/Ask me about your projects/)).toBeTruthy()

    await userEvent.type(screen.getByLabelText('Your question'), 'What are my action items?')
    await userEvent.click(screen.getByRole('button', { name: 'Send' }))

    await waitFor(() => expect(api.send).toHaveBeenCalledWith(5, 'What are my action items?'))
    expect(await screen.findByText('Send the brochure')).toBeTruthy()
    expect(screen.getByText('Demo output')).toBeTruthy()
  })

  it('asks for the privacy notice before the first question', async () => {
    state.accepted = false
    renderWithProviders(<Assistant />)
    await userEvent.click(screen.getByRole('button', { name: 'Assistant' }))
    await userEvent.type(screen.getByLabelText('Your question'), 'hello')
    await userEvent.click(screen.getByRole('button', { name: 'Send' }))

    expect(screen.getByRole('dialog', { name: 'Before you use AI features' })).toBeTruthy()
    expect(api.send).not.toHaveBeenCalled()
  })

  it('shows the error and keeps the question in the input when the AI fails', async () => {
    const { ApiError } = await import('../../api/client')
    api.send.mockRejectedValue(new ApiError(503, 'The AI service did not answer in time. Try again.'))
    renderWithProviders(<Assistant />)
    await userEvent.click(screen.getByRole('button', { name: 'Assistant' }))
    await userEvent.type(screen.getByLabelText('Your question'), 'hello there')
    await userEvent.click(screen.getByRole('button', { name: 'Send' }))

    expect(await screen.findByRole('alert')).toHaveProperty('textContent', 'The AI service did not answer in time. Try again.')
    expect((screen.getByLabelText('Your question') as HTMLInputElement).value).toBe('hello there')
  })

  it('labels live replies as AI generated and lists their sources', async () => {
    state.ai = { enabled: true, mode: 'live', loaded: true }
    state.messages = [reply({ demo: false, content: 'Fridays are remote [1].', citations: [{ n: 1, document_id: 3, name: 'policy.txt', folder_id: 4, folder_path: ['Operations'], version: 1, chunk_id: 8 }] })]
    api.send.mockResolvedValue({ message: state.messages[0], proposals: [], title: 't' })
    renderWithProviders(<Assistant />)
    await userEvent.click(screen.getByRole('button', { name: 'Assistant' }))
    await userEvent.type(screen.getByLabelText('Your question'), 'remote days?')
    await userEvent.click(screen.getByRole('button', { name: 'Send' }))

    expect(await screen.findByRole('link', { name: 'policy.txt' })).toHaveProperty('href', expect.stringContaining('/directories?folder=4'))
    expect(screen.getByText(/AI generated/)).toBeTruthy()
  })
})

describe('ProposalCard', () => {
  it('confirms only when asked and shows the outcome', async () => {
    api.confirm.mockResolvedValue({ data: proposal({ status: 'confirmed' }), result: { kind: 'reminder', id: 1 } })
    renderWithProviders(<ProposalCard proposal={proposal()} />)

    expect(screen.getByText('Needs your OK')).toBeTruthy()
    expect(screen.getByText('2026-12-30 09:00')).toBeTruthy()
    expect(api.confirm).not.toHaveBeenCalled()
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }))

    expect(api.confirm).toHaveBeenCalledWith(9, undefined)
    expect(await screen.findByText('Done')).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Confirm' })).toBeNull()
  })

  it('needs a project for an action item and sends the chosen one', async () => {
    api.confirm.mockResolvedValue({ data: proposal({ type: 'create_action_item', status: 'confirmed' }), result: { kind: 'task' } })
    renderWithProviders(<ProposalCard proposal={proposal({ type: 'create_action_item', label: 'Create an action item', params: { text: 'Book venue' } })} />)

    expect(screen.getByRole('button', { name: 'Confirm' })).toHaveProperty('disabled', true)
    fireEvent.change(screen.getByLabelText('Project'), { target: { value: '7' } })
    fireEvent.change(screen.getByLabelText('Owner'), { target: { value: '2' } })
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }))

    expect(api.confirm).toHaveBeenCalledWith(9, { project_id: 7, owner_id: 2 })
  })

  it('dismisses without doing anything', async () => {
    api.dismiss.mockResolvedValue(proposal({ status: 'dismissed' }))
    renderWithProviders(<ProposalCard proposal={proposal()} />)
    await userEvent.click(screen.getByRole('button', { name: 'Dismiss' }))

    expect(await screen.findByText('Dismissed')).toBeTruthy()
    expect(api.confirm).not.toHaveBeenCalled()
  })
})

describe('SummaryEditor', () => {
  const meeting = (over: Partial<MeetingDto> = {}): MeetingDto => ({
    id: 1, title: 'Kickoff', starts_at: '2027-01-10T02:00:00Z', ends_at: null, location: null, project: null, creator: null, agenda: null,
    status: 'completed', has_transcript: true, summary: 'We met.', decisions: ['Launch in March'], summary_status: 'done', summary_error: null,
    summary_demo: true, can: { update: true, delete: true }, updated_at: '2027-01-10T03:00:00Z', ...over,
  })

  it('shows the summary as demo output and saves an edited copy', async () => {
    const onSave = vi.fn(async () => {})
    renderWithProviders(<SummaryEditor meeting={meeting()} canEdit aiOn onSave={onSave} onSummarise={vi.fn()} />)
    expect(screen.getByText('Demo output')).toBeTruthy()
    expect(screen.getByText('Launch in March')).toBeTruthy()

    await userEvent.click(screen.getByRole('button', { name: 'Edit' }))
    const box = screen.getByRole('textbox', { name: 'Summary' })
    await userEvent.clear(box)
    await userEvent.type(box, 'Edited notes')
    await userEvent.click(screen.getByRole('button', { name: 'Save summary' }))

    expect(onSave).toHaveBeenCalledWith({ summary: 'Edited notes', decisions: ['Launch in March'] })
  })

  it('shows progress, and a failure with Retry that keeps the transcript', async () => {
    const onSummarise = vi.fn()
    const { rerender } = renderWithProviders(<SummaryEditor meeting={meeting({ summary: null, summary_status: 'running' })} canEdit aiOn onSave={vi.fn()} onSummarise={onSummarise} />)
    expect(screen.getByRole('status').textContent).toContain('Preparing the summary')

    rerender(<SummaryEditor meeting={meeting({ summary: null, summary_status: 'failed', summary_error: 'The AI service is busy.' })} canEdit aiOn onSave={vi.fn()} onSummarise={onSummarise} />)
    expect(screen.getByRole('alert').textContent).toContain('The transcript is kept.')
    await userEvent.click(screen.getByRole('button', { name: 'Retry' }))
    expect(onSummarise).toHaveBeenCalled()
  })
})
