// @vitest-environment jsdom
import type { ReactNode } from 'react'
import { act, cleanup, renderHook } from '@testing-library/react'
import { MemoryRouter, useLocation, useNavigate } from 'react-router-dom'
import { afterEach, describe, expect, it } from 'vitest'
import { useTabParam } from './useTabParam'

const KEYS = ['overview', 'billing', 'files'] as const

afterEach(cleanup)

function setup(initialEntries: string[]) {
  const wrapper = ({ children }: { children: ReactNode }) => (
    <MemoryRouter initialEntries={initialEntries}>{children}</MemoryRouter>
  )
  return renderHook(
    () => {
      const [tab, setTab] = useTabParam(KEYS, 'overview')
      return { tab, setTab, location: useLocation(), navigate: useNavigate() }
    },
    { wrapper },
  )
}

describe('useTabParam', () => {
  it('returns a valid tab value from the URL', () => {
    const { result } = setup(['/p?tab=billing'])
    expect(result.current.tab).toBe('billing')
  })

  it('falls back to the default for an unknown value without rewriting the URL', () => {
    const { result } = setup(['/p?tab=nope'])
    expect(result.current.tab).toBe('overview')
    expect(result.current.location.search).toBe('?tab=nope')
  })

  it('falls back to the default when the param is missing', () => {
    const { result } = setup(['/p'])
    expect(result.current.tab).toBe('overview')
    expect(result.current.location.search).toBe('')
  })

  it('keeps other params when setting the tab', () => {
    const { result } = setup(['/p?x=1'])
    act(() => result.current.setTab('files'))
    const params = new URLSearchParams(result.current.location.search)
    expect(params.get('x')).toBe('1')
    expect(params.get('tab')).toBe('files')
    expect(result.current.tab).toBe('files')
  })

  it('replaces the history entry instead of pushing', () => {
    const { result } = setup(['/prev', '/p?x=1'])
    act(() => result.current.setTab('billing'))
    expect(result.current.location.search).toContain('tab=billing')
    act(() => result.current.navigate(-1))
    expect(result.current.location.pathname).toBe('/prev')
  })
})
