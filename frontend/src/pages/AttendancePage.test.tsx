// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../test/renderWithProviders'
import type { AttendanceDto } from '../api/attendance'
import AttendancePage from './AttendancePage'

const me = vi.hoisted(() => ({ isManager: false }))
const state = vi.hoisted(() => ({
  active: null as unknown,
  rows: [] as unknown[],
  clockIn: vi.fn(),
  clockOut: vi.fn(),
  retryGeocode: vi.fn(),
}))

vi.mock('../store/useMe', () => ({
  useMe: () => ({ name: 'Test User', email: '', phone: '', role: me.isManager ? 'Admin' : 'Staff', isManager: me.isManager }),
}))

vi.mock('../hooks/useAttendance', () => ({
  useAttendanceSummary: () => ({ data: { active: state.active, today_seconds: 0, team: null }, isPending: false, isError: false, dataUpdatedAt: Date.now() }),
  useAttendance: () => ({ data: { data: state.rows, meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }, isPending: false, isError: false }),
  useWorkLocations: () => ({ data: [{ id: 1, name: 'HQ', address: null, latitude: 3.1, longitude: 101.6, radius_m: 200, is_office: true }] }),
  useClockIn: () => ({ mutate: state.clockIn, isPending: false }),
  useClockOut: () => ({ mutate: state.clockOut, isPending: false }),
  useReviewAttendance: () => ({ mutateAsync: vi.fn() }),
  useRetryGeocode: () => ({ mutate: state.retryGeocode, isPending: false }),
}))

function record(overrides: Partial<AttendanceDto> = {}): AttendanceDto {
  return {
    id: 7, employee: { id: 1, name: 'Test User' }, place: 'WFO', site: 'HQ', work_location_id: 1,
    clock_in_at: '2030-03-04T01:00:00Z', clock_out_at: null, duration_seconds: null,
    latitude: 3.1, longitude: 101.6, accuracy_m: 12, distance_m: 40, radius_m: 200, map_link: null,
    verification: 'Verified', review: null, ...overrides,
  }
}

function stubGeolocation(result: 'ok' | 'denied') {
  const getCurrentPosition = vi.fn((ok: PositionCallback, fail: PositionErrorCallback) =>
    result === 'ok'
      ? ok({ coords: { latitude: 3.14, longitude: 101.69, accuracy: 18.4 } } as GeolocationPosition)
      : fail({ code: 1 } as GeolocationPositionError),
  )
  Object.defineProperty(navigator, 'geolocation', { value: { getCurrentPosition }, configurable: true })
}

describe('AttendancePage', () => {
  beforeEach(() => {
    me.isManager = false
    state.active = null
    state.rows = []
    state.clockIn.mockReset()
    state.clockOut.mockReset()
  })
  afterEach(() => {
    Object.defineProperty(navigator, 'geolocation', { value: undefined, configurable: true })
  })

  it('sends one GPS reading with accuracy when clocking in', async () => {
    stubGeolocation('ok')
    const user = userEvent.setup()
    renderWithProviders(<AttendancePage />)
    await user.click(screen.getByRole('button', { name: 'Clock in' }))
    await waitFor(() => expect(state.clockIn).toHaveBeenCalled())
    expect(state.clockIn.mock.calls[0][0]).toEqual({
      place: 'WFO', work_location_id: null, map_link: null, latitude: 3.14, longitude: 101.69, accuracy: 18,
    })
  })

  it('clocks in without coordinates when location is refused', async () => {
    stubGeolocation('denied')
    const user = userEvent.setup()
    renderWithProviders(<AttendancePage />)
    await user.click(screen.getByRole('button', { name: 'Clock in' }))
    await waitFor(() => expect(state.clockIn).toHaveBeenCalled())
    expect(state.clockIn.mock.calls[0][0]).not.toHaveProperty('latitude')
  })

  it('requires a Google Maps link for on-site work', async () => {
    stubGeolocation('ok')
    const user = userEvent.setup()
    renderWithProviders(<AttendancePage />)
    await user.selectOptions(screen.getByLabelText('Working place'), 'OnSite')
    await user.click(screen.getByRole('button', { name: 'Clock in' }))
    expect(state.clockIn).not.toHaveBeenCalled()
    expect(await screen.findByText(/Paste the Google Maps link/)).toBeTruthy()
  })

  it('shows the active shift with its verification and a clock-out button', async () => {
    state.active = record({ verification: 'Outside configured area' })
    const user = userEvent.setup()
    renderWithProviders(<AttendancePage />)
    expect(screen.getAllByText('Outside configured area').length).toBeGreaterThan(0)
    await user.click(screen.getByRole('button', { name: 'Clock out' }))
    expect(state.clockOut).toHaveBeenCalled()
  })

  it('offers review of flagged records to managers only', () => {
    state.rows = [record({ verification: 'Low GPS accuracy', clock_out_at: '2030-03-04T09:00:00Z', duration_seconds: 28800 })]
    const { unmount } = renderWithProviders(<AttendancePage />)
    expect(screen.queryByRole('button', { name: 'Review' })).toBeNull()
    unmount()

    me.isManager = true
    renderWithProviders(<AttendancePage />)
    expect(screen.getByRole('button', { name: 'Review' })).toBeTruthy()
  })

  it('shows the address and lets managers look it up again when it is missing', async () => {
    state.rows = [record({ id: 9, latitude: 3.15, longitude: 101.7, address: null, clock_out_at: '2030-03-04T09:00:00Z', duration_seconds: 28800 })]
    const { unmount } = renderWithProviders(<AttendancePage />)
    expect(screen.getByText('not available')).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Look up again' })).toBeNull()
    unmount()

    me.isManager = true
    renderWithProviders(<AttendancePage />)
    fireEvent.click(screen.getByRole('button', { name: 'Look up again' }))
    expect(state.retryGeocode).toHaveBeenCalledWith(9)
  })
})
