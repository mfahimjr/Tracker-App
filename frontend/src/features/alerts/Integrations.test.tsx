// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../../test/renderWithProviders'
import type { AlertDto, AlertPage, GmailStatus } from '../../api/integrations'
import { AlertsCard } from './AlertsCard'
import { AlertBanner } from './AlertBanner'
import { GmailComposeDialog } from '../gmail/GmailComposeDialog'
import { GmailConnectCard } from '../gmail/GmailConnectCard'

const alert = (over: Partial<AlertDto> = {}): AlertDto => ({
  id: 1, type: 'weather', severity: 'danger', title: 'Dangerous continuous rain', body: 'Stay <b>safe</b>.', areas: ['Kelantan'],
  source: 'demo-weather', source_url: null, demo: true, issued_at: '2030-03-04T00:00:00Z', expires_at: '2030-03-05T00:00:00Z', active: true, ...over,
})
const page = (data: AlertDto[], states = ['Kelantan']): AlertPage => ({
  data, meta: { current_page: 1, last_page: 1, total: data.length, states, last_updated: { weather: '2030-03-04T00:10:00Z', flood: null }, mode: { weather: 'demo', flood: 'demo' } },
})

const state = vi.hoisted(() => ({
  mine: null as unknown as AlertPage,
  forState: null as unknown as AlertPage,
  gmail: null as unknown as GmailStatus,
  send: vi.fn(),
}))

vi.mock('../../hooks/useIntegrations', () => ({
  useMyAlerts: () => ({ data: state.mine, isPending: false, isError: false }),
  useAlertsForState: (s: string | null | undefined) => ({ data: s ? state.forState : undefined }),
  useAlert: (id: number | null) => ({ data: id ? state.mine.data.find((a) => a.id === id) : undefined }),
  useRefreshAlerts: () => ({ mutate: vi.fn(), isPending: false }),
  useGmailStatus: () => ({ data: state.gmail, isPending: false, isError: false }),
  useGmailMessages: () => ({ data: [] }),
  useConnectGmail: () => ({ mutate: vi.fn(), isPending: false }),
  useDisconnectGmail: () => ({ mutate: vi.fn(), isPending: false }),
  useSendGmail: () => ({ mutateAsync: state.send, isPending: false }),
}))

beforeEach(() => {
  state.mine = page([alert(), alert({ id: 2, severity: 'watch', title: 'Thunderstorms', type: 'weather' })])
  state.forState = state.mine
  state.gmail = { mode: 'simulator', connected: true, status: 'active', email: 'demo-1@gmail.simulator', simulated: true, limits: { daily: 50, per_minute: 10 } }
  state.send.mockReset()
})

describe('AlertsCard', () => {
  it('shows severity as text, the demo label and last updated, and opens the detail as plain text', async () => {
    const { container } = renderWithProviders(<AlertsCard />)
    expect(screen.getByText('Danger')).toBeTruthy()
    expect(screen.getByText('Watch')).toBeTruthy()
    expect(screen.getByText('Demo data')).toBeTruthy()
    expect(screen.getByText(/Last updated/)).toBeTruthy()

    await userEvent.click(screen.getByRole('button', { name: /Dangerous continuous rain/ }))
    expect(screen.getByRole('dialog', { name: 'Dangerous continuous rain' })).toBeTruthy()
    expect(screen.getByText('Stay <b>safe</b>.')).toBeTruthy()
    expect(container.ownerDocument.querySelector('[role="dialog"] b')).toBeNull()
  })

  it('has empty states for no area and no alerts', () => {
    state.mine = page([], [])
    const { unmount } = renderWithProviders(<AlertsCard />)
    expect(screen.getByText(/Set your state in Profile/)).toBeTruthy()
    unmount()

    state.mine = page([])
    renderWithProviders(<AlertsCard />)
    expect(screen.getByText('No active alerts.')).toBeTruthy()
  })
})

describe('AlertBanner', () => {
  it('shows warnings and danger for the state, never watches, and never blocks', () => {
    const { unmount } = renderWithProviders(<><AlertBanner state="Kelantan" /><button type="button">Clock in</button></>)
    expect(screen.getByRole('status').textContent).toContain('Danger for Kelantan: Dangerous continuous rain (demo data)')
    expect(screen.getByRole('button', { name: 'Clock in' })).toHaveProperty('disabled', false)
    unmount()

    state.forState = page([alert({ severity: 'watch' })])
    const { container } = renderWithProviders(<AlertBanner state="Kelantan" />)
    expect(container.textContent).toBe('')
    renderWithProviders(<AlertBanner state={null} />)
    expect(screen.queryByRole('status')).toBeNull()
  })
})

describe('Gmail', () => {
  it('validates before sending and sends the recipients as a list', async () => {
    state.send.mockResolvedValue({})
    const onClose = vi.fn()
    renderWithProviders(<GmailComposeDialog initial={{ to: 'a@example.com, b@example.com', subject: 'Reminder: x' }} simulated onClose={onClose} />)
    expect(screen.getByText('Simulator')).toBeTruthy()

    await userEvent.click(screen.getByRole('button', { name: 'Send' }))
    expect(screen.getByText('Write a message.')).toBeTruthy()
    expect(state.send).not.toHaveBeenCalled()

    await userEvent.type(screen.getByLabelText('Message'), 'Hello')
    await userEvent.click(screen.getByRole('button', { name: 'Send' }))
    expect(state.send).toHaveBeenCalledWith({ to: ['a@example.com', 'b@example.com'], subject: 'Reminder: x', body: 'Hello' })
    expect(onClose).toHaveBeenCalled()
  })

  it('shows server errors beside the fields and the not-connected message', async () => {
    const { ApiError } = await import('../../api/client')
    state.send.mockRejectedValueOnce(new ApiError(422, 'Invalid', { 'to.0': ['The to.0 field must be a valid email address.'] }))
    renderWithProviders(<GmailComposeDialog initial={{ to: 'a@example.com', subject: 's', body: 'b' }} simulated={false} onClose={vi.fn()} />)
    await userEvent.click(screen.getByRole('button', { name: 'Send' }))
    expect(await screen.findByText('The to.0 field must be a valid email address.')).toBeTruthy()

    state.send.mockRejectedValueOnce(new ApiError(409, 'Connect Gmail in Settings to send email.'))
    await userEvent.click(screen.getByRole('button', { name: 'Send' }))
    expect(await screen.findByText('Connect Gmail in Settings to send email.')).toBeTruthy()
  })

  it('labels the simulator and offers reconnect when the grant was revoked', () => {
    const { unmount } = renderWithProviders(<GmailConnectCard />)
    expect(screen.getByText('Simulator')).toBeTruthy()
    expect(screen.getByText('demo-1@gmail.simulator')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Disconnect' })).toBeTruthy()
    unmount()

    state.gmail = { ...state.gmail, mode: 'live', connected: false, status: 'needs_reconnect', simulated: false }
    renderWithProviders(<GmailConnectCard />, { initialEntries: ['/settings?tab=email&gmail=error'] })
    expect(screen.getByText('Needs reconnecting')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Reconnect Gmail' })).toBeTruthy()
    expect(screen.getByRole('status').textContent).toContain('could not be connected')
  })
})
