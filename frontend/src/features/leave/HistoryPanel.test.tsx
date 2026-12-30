// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest'
import { cleanup, render, screen, within } from '@testing-library/react'
import type { LeaveHistoryEntry } from '../../api/leaves'
import { LEAVE_ACTIONS } from '../../lib/constants'
import { fmtDate, fmtIsoTime, isoDay } from '../../lib/format'
import { HistoryPanel } from './HistoryPanel'

afterEach(cleanup)

const history: LeaveHistoryEntry[] = [
  { action: 'Submitted', by: 'Siti Noor', note: null, at: '2030-03-01T01:00:00Z' },
  { action: 'Clarification requested', by: 'Daniel Lee', note: 'Which project covers you?', at: '2030-03-02T02:30:00Z' },
  { action: 'Updated', by: 'Siti Noor', note: null, at: '2030-03-02T09:15:00Z' },
  { action: 'Approved', by: 'Daniel Lee', note: 'Enjoy', at: '2030-03-03T16:45:00Z' },
]

const items = () => within(screen.getByRole('list')).getAllByRole('listitem')

describe('HistoryPanel', () => {
  it('lists entries oldest first, in the order the API sent them', () => {
    render(<HistoryPanel history={history} />)
    expect(screen.getByRole('list').tagName).toBe('OL')
    expect(items().map((li) => li.querySelector('b')?.textContent)).toEqual([
      'Submitted',
      'Clarification requested',
      'Updated',
      'Approved',
    ])
  })

  it('shows each action as a text label with its actor', () => {
    render(<HistoryPanel history={LEAVE_ACTIONS.map((action) => ({ action, by: 'Aina Rahman', note: null, at: null }))} />)
    const rows = items()
    LEAVE_ACTIONS.forEach((action, i) => {
      expect(rows[i].textContent).toContain(`${action} by Aina Rahman`)
    })
  })

  it('shows notes only on entries that have one', () => {
    render(<HistoryPanel history={history} />)
    const rows = items()
    expect(rows[1].textContent).toContain('“Which project covers you?”')
    expect(rows[3].textContent).toContain('“Enjoy”')
    expect(rows[0].querySelector('p')).toBeNull()
    expect(rows[2].querySelector('p')).toBeNull()
  })

  it('shows the UTC timestamp in the display timezone', () => {
    render(<HistoryPanel history={history} />)
    // 16:45 UTC on 3 March is 00:45 on 4 March in Kuala Lumpur.
    const at = '2030-03-03T16:45:00Z'
    const time = items()[3].querySelector('time')
    expect(time?.getAttribute('datetime')).toBe(at)
    expect(time?.textContent).toBe(`${fmtDate(isoDay(at))}, ${fmtIsoTime(at)}`)
    expect(time?.textContent).toBe('4 Mar 2030, 00:45')
  })

  it('shows a fallback message when there is no history', () => {
    render(<HistoryPanel history={[]} />)
    expect(screen.queryByRole('list')).toBeNull()
    expect(screen.getByText('No history recorded for this application yet.')).toBeTruthy()
  })
})
