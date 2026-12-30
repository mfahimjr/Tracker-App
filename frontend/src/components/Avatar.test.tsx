// @vitest-environment jsdom
import fc from 'fast-check'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, describe, expect, it } from 'vitest'
import { AVATAR_PALETTE, AVATAR_TEXT, Avatar, avatarColor, contrastRatio, initials } from './Avatar'

afterEach(cleanup)

describe('Avatar', () => {
  it('every palette colour has text contrast of at least 4.5 to 1', () => {
    for (const c of AVATAR_PALETTE) expect(contrastRatio(c, AVATAR_TEXT)).toBeGreaterThanOrEqual(4.5)
  })

  it('Property 6: colour is deterministic and legible for any name', () => {
    fc.assert(
      fc.property(fc.string(), (name) => {
        const c = avatarColor(name)
        expect(avatarColor(name)).toBe(c)
        expect(contrastRatio(c, AVATAR_TEXT)).toBeGreaterThanOrEqual(4.5)
      }),
    )
  })

  it('takes up to two initials', () => {
    expect(initials('Aisyah binti Ali')).toBe('AB')
    expect(initials('  zul ')).toBe('Z')
    expect(initials('')).toBe('')
  })

  it('exposes the name as its label and shows initials without a photo', () => {
    render(<Avatar name="Aisyah Ali" />)
    expect(screen.getByRole('img', { name: 'Aisyah Ali' }).textContent).toBe('AA')
  })

  it('falls back to initials when the image fails to load', () => {
    const { container } = render(<Avatar name="Aisyah Ali" photoUrl="/broken.png" />)
    const img = container.querySelector('img')!
    expect(img).toBeTruthy()
    fireEvent.error(img)
    expect(container.querySelector('img')).toBeNull()
    expect(screen.getByRole('img', { name: 'Aisyah Ali' }).textContent).toBe('AA')
  })
})

