import { useState } from 'react'

// Dark backgrounds with white text. Every pair is at least 4.5 to 1 (checked in Avatar.test.tsx, spec 7.7).
export const AVATAR_PALETTE = [
  '#1d4ed8',
  '#047857',
  '#b45309',
  '#be123c',
  '#6d28d9',
  '#0e7490',
  '#4d7c0f',
  '#a21caf',
] as const

export const AVATAR_TEXT = '#ffffff'

// Up to two initials. Splits on any whitespace.
export function initials(name: string) {
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => Array.from(part)[0].toUpperCase())
    .join('')
}

// Same name, same colour. A simple string hash over the palette.
export function avatarColor(name: string): string {
  let h = 0
  for (const ch of name.trim().toLowerCase()) h = (h * 31 + (ch.codePointAt(0) ?? 0)) >>> 0
  return AVATAR_PALETTE[h % AVATAR_PALETTE.length]
}

// WCAG relative luminance contrast ratio of two #rrggbb colours.
export function contrastRatio(a: string, b: string): number {
  const lum = (hex: string) => {
    const [r, g, b2] = [1, 3, 5].map((i) => {
      const c = parseInt(hex.slice(i, i + 2), 16) / 255
      return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4
    })
    return 0.2126 * r + 0.7152 * g + 0.0722 * b2
  }
  const [hi, lo] = [lum(a), lum(b)].sort((x, y) => y - x)
  return (hi + 0.05) / (lo + 0.05)
}

// Photo, or initials on a colour from the name. A broken image falls back to initials (spec 7.9).
export function Avatar({
  name,
  photoUrl = null,
  size = 'size-8 text-xs',
}: {
  name: string
  photoUrl?: string | null
  size?: string
}) {
  const [failedUrl, setFailedUrl] = useState<string | null>(null)
  const showPhoto = Boolean(photoUrl) && failedUrl !== photoUrl
  return (
    <span
      role="img"
      aria-label={name || 'Unknown'}
      className={`inline-grid shrink-0 place-items-center overflow-hidden rounded-full font-semibold ${size}`}
      style={{ backgroundColor: avatarColor(name), color: AVATAR_TEXT }}
    >
      {showPhoto ? (
        <img src={photoUrl!} alt="" className="size-full object-cover" onError={() => setFailedUrl(photoUrl)} />
      ) : (
        <span aria-hidden="true">{initials(name) || '?'}</span>
      )}
    </span>
  )
}
