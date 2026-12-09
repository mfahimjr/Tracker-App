// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { cleanup, fireEvent, screen } from '@testing-library/react'
import { renderWithProviders } from '../test/renderWithProviders'
import { Sidebar } from './Sidebar'
import { SIDEBAR_STORAGE_KEY, useSidebarCollapsed } from './useSidebarCollapsed'

function Harness() {
  const { collapsed, toggle } = useSidebarCollapsed()
  return <Sidebar collapsed={collapsed} onToggle={toggle} />
}

beforeEach(() => {
  localStorage.clear()
})

afterEach(() => {
  cleanup()
})

describe('Sidebar toggle placement (req 1.1, 1.5)', () => {
  it('renders exactly one toggle, inside the header and not at the end of the nav', () => {
    renderWithProviders(<Sidebar collapsed={false} onToggle={() => {}} />)
    const nav = screen.getByRole('navigation', { name: 'Primary' })
    const toggles = screen.getAllByRole('button')
    expect(toggles).toHaveLength(1)
    const toggle = toggles[0]
    const header = nav.firstElementChild
    expect(header).not.toBeNull()
    expect(header?.contains(toggle)).toBe(true)
    expect(nav.lastElementChild?.contains(toggle)).toBe(false)
  })

  it('keeps a single header toggle when collapsed', () => {
    renderWithProviders(<Sidebar collapsed onToggle={() => {}} />)
    const nav = screen.getByRole('navigation', { name: 'Primary' })
    const toggles = screen.getAllByRole('button')
    expect(toggles).toHaveLength(1)
    expect(nav.firstElementChild?.contains(toggles[0])).toBe(true)
    expect(nav.lastElementChild?.contains(toggles[0])).toBe(false)
  })
})

describe('Sidebar toggle accessibility (req 1.6)', () => {
  it('is expanded with a collapse label when expanded', () => {
    renderWithProviders(<Sidebar collapsed={false} onToggle={() => {}} />)
    const toggle = screen.getByRole('button')
    expect(toggle.getAttribute('aria-expanded')).toBe('true')
    expect(toggle.getAttribute('aria-label')).toBe('Collapse sidebar')
  })

  it('is not expanded with an expand label when collapsed', () => {
    renderWithProviders(<Sidebar collapsed onToggle={() => {}} />)
    const toggle = screen.getByRole('button')
    expect(toggle.getAttribute('aria-expanded')).toBe('false')
    expect(toggle.getAttribute('aria-label')).toBe('Expand sidebar')
  })
})

describe('Sidebar toggle with useSidebarCollapsed (req 1.7, 9.4)', () => {
  it('flips state and persists collapsed under SIDEBAR_STORAGE_KEY', () => {
    renderWithProviders(<Harness />)
    fireEvent.click(screen.getByRole('button'))
    const toggle = screen.getByRole('button')
    expect(toggle.getAttribute('aria-expanded')).toBe('false')
    expect(toggle.getAttribute('aria-label')).toBe('Expand sidebar')
    expect(localStorage.getItem(SIDEBAR_STORAGE_KEY)).toBe('collapsed')
  })

  it('flips back to expanded on a second activation', () => {
    renderWithProviders(<Harness />)
    fireEvent.click(screen.getByRole('button'))
    fireEvent.click(screen.getByRole('button'))
    expect(screen.getByRole('button').getAttribute('aria-expanded')).toBe('true')
    expect(localStorage.getItem(SIDEBAR_STORAGE_KEY)).toBe('expanded')
  })
})
