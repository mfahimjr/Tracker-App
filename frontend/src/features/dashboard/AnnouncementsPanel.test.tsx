// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../../test/renderWithProviders'
import type { AnnouncementDto } from '../../api/announcements'
import { AnnouncementsPanel } from './AnnouncementsPanel'

const state = vi.hoisted(() => ({ rows: [] as unknown[], moderate: vi.fn(), pin: vi.fn() }))

vi.mock('../../store/useMe', () => ({
  useMe: () => ({ name: 'Test User', email: '', phone: '', role: 'Admin', isManager: true }),
}))

vi.mock('../../hooks/useAnnouncements', () => ({
  useAnnouncements: () => ({ data: { data: state.rows, meta: { current_page: 1, last_page: 1, per_page: 5, total: 1 } }, isPending: false, isError: false }),
  usePostAnnouncement: () => ({ mutateAsync: vi.fn() }),
  useModerateAnnouncement: () => ({ mutate: state.moderate }),
  usePinAnnouncement: () => ({ mutate: state.pin }),
  useDeleteAnnouncement: () => ({ mutate: vi.fn() }),
}))

function item(overrides: Partial<AnnouncementDto>): AnnouncementDto {
  return {
    id: 1, title: 'Town hall', body: 'Thursday 3 pm', author: { id: 2, name: 'Siti Noor' }, status: 'Pending',
    pinned: false, publish_at: null, created_at: null, can: { update: true, moderate: true }, ...overrides,
  }
}

describe('AnnouncementsPanel', () => {
  beforeEach(() => {
    state.moderate.mockReset()
    state.pin.mockReset()
  })

  it('lets a moderator approve a pending announcement', async () => {
    state.rows = [item({})]
    const user = userEvent.setup()
    renderWithProviders(<AnnouncementsPanel />)
    expect(screen.getByText('Pending approval')).toBeTruthy()
    await user.click(screen.getByRole('button', { name: 'Approve' }))
    expect(state.moderate).toHaveBeenCalledWith({ id: 1, action: 'approve' }, expect.anything())
  })

  it('pins approved announcements and hides moderation from others', async () => {
    state.rows = [item({ status: 'Approved' }), item({ id: 2, title: 'Other', can: { update: false, moderate: false } })]
    const user = userEvent.setup()
    renderWithProviders(<AnnouncementsPanel />)
    await user.click(screen.getByRole('button', { name: 'Pin' }))
    expect(state.pin).toHaveBeenCalledWith({ id: 1, pinned: true })
    expect(screen.queryAllByRole('button', { name: 'Approve' })).toHaveLength(0)
  })
})
