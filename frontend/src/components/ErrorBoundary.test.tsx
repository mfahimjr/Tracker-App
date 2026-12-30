// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { ErrorBoundary } from './ErrorBoundary'

let broken = true
function Page() {
  if (broken) throw new ReferenceError('useSomething is not defined')
  return <p>Page content</p>
}

describe('ErrorBoundary', () => {
  it('shows an error instead of blanking, keeps the rest of the app, and recovers on retry', async () => {
    const quiet = vi.spyOn(console, 'error').mockImplementation(() => {})
    render(
      <>
        <nav>Menu</nav>
        <ErrorBoundary><Page /></ErrorBoundary>
      </>,
    )
    expect(screen.getByRole('alert').textContent).toContain('This page could not be shown')
    expect(screen.getByText('Menu')).toBeTruthy()

    broken = false
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }))
    expect(screen.getByText('Page content')).toBeTruthy()
    quiet.mockRestore()
  })
})
