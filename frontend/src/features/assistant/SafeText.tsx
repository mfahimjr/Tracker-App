import type { ReactNode } from 'react'

// Model output as text (tracker-2-phase4-ai, requirements 5.4 and 9.5). A small grammar only: paragraphs,
// "- " or "* " bullet lists, `inline code`, and links for https URLs. Everything else, including any HTML,
// is rendered as plain text by React. Links to other schemes (javascript:, data:, http:) stay as text.

const URL_RE = /(https:\/\/[^\s<>"')\]]+)/g

function inline(text: string, key: string): ReactNode[] {
  const out: ReactNode[] = []
  text.split(/(`[^`\n]+`)/g).forEach((part, i) => {
    if (part.startsWith('`') && part.endsWith('`') && part.length > 2) {
      out.push(<code key={`${key}-c${i}`} className="rounded bg-s4 px-1 font-mono text-[0.9em]">{part.slice(1, -1)}</code>)
      return
    }
    part.split(URL_RE).forEach((piece, j) => {
      if (j % 2 === 1) {
        out.push(
          <a key={`${key}-a${i}-${j}`} href={piece} target="_blank" rel="noopener noreferrer nofollow" className="text-ac underline break-all">
            {piece}
          </a>,
        )
      } else if (piece) {
        out.push(piece)
      }
    })
  })
  return out
}

const BULLET = /^\s*[-*] /

// Within each blank-line separated block, consecutive bullet lines form a list and other lines a paragraph.
function groups(text: string): { list: boolean; lines: string[] }[] {
  const out: { list: boolean; lines: string[] }[] = []
  for (const block of text.replace(/\r\n?/g, '\n').trim().split(/\n{2,}/)) {
    let current: { list: boolean; lines: string[] } | null = null
    for (const line of block.split('\n')) {
      const list = BULLET.test(line)
      if (!current || current.list !== list) {
        current = { list, lines: [] }
        out.push(current)
      }
      current.lines.push(list ? line.replace(BULLET, '') : line)
    }
  }
  return out
}

export function SafeText({ text, className = '' }: { text: string; className?: string }) {
  return (
    <div className={`flex flex-col gap-2 ${className}`}>
      {groups(text).map((g, b) =>
        g.list ? (
          <ul key={b} className="list-disc space-y-0.5 pl-5">
            {g.lines.map((l, i) => <li key={i}>{inline(l, `${b}-${i}`)}</li>)}
          </ul>
        ) : (
          <p key={b} className="whitespace-pre-line">
            {inline(g.lines.join('\n'), String(b))}
          </p>
        ),
      )}
    </div>
  )
}
