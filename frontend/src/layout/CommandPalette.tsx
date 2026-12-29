import { Search } from 'lucide-react'
import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { resultPath, searchApi, type SearchResult } from '../api/search'
import { navFor } from '../config/navigation'
import { useDebounced } from '../hooks/useDebounced'
import { useMe } from '../store/useMe'

interface Item {
  key: string
  group: string
  title: string
  subtitle?: string
  path: string
}

const GROUP_LABEL: Record<SearchResult['type'], string> = {
  project: 'Projects',
  task: 'Action items',
  contact: 'Contacts',
  reminder: 'Reminders',
  meeting: 'Meetings',
}

// Phase 2 completion 20.2: the top bar button that opens the palette.
export function SearchButton({ onOpen }: { onOpen: () => void }) {
  const mac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform)
  return (
    <button
      type="button"
      onClick={onOpen}
      aria-label="Search"
      aria-keyshortcuts={mac ? 'Meta+K' : 'Control+K'}
      className="flex h-9 items-center gap-2 rounded-lg border border-bd bg-card px-2.5 text-sm text-mu hover:bg-acs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ac"
    >
      <Search className="size-4" aria-hidden="true" />
      <span className="hidden lg:inline">Search</span>
      <kbd className="hidden rounded border border-bd px-1.5 text-[10px] font-semibold lg:inline">{mac ? '⌘' : 'Ctrl'} K</kbd>
    </button>
  )
}

// Phase 2 completion 20.3 to 20.11.
export function CommandPalette({ onClose }: { onClose: () => void }) {
  const me = useMe()
  const navigate = useNavigate()
  const [query, setQuery] = useState('')
  const [active, setActive] = useState(0)
  const inputRef = useRef<HTMLInputElement>(null)
  const dialogRef = useRef<HTMLDivElement>(null)
  const returnFocus = useRef<Element | null>(document.activeElement)

  const term = useDebounced(query.trim(), 250)
  const search = useQuery({
    queryKey: ['search', term],
    queryFn: () => searchApi.search(term),
    enabled: term.length >= 2 && term.length <= 100,
    staleTime: 30_000,
  })

  useEffect(() => {
    inputRef.current?.focus()
    const previous = returnFocus.current
    return () => {
      if (previous instanceof HTMLElement) previous.focus()
    }
  }, [])

  const items = useMemo<Item[]>(() => {
    const q = query.trim().toLowerCase()
    const pages = navFor(me.role)
      .flatMap((g) => g.items)
      .filter((i) => !q || i.label.toLowerCase().includes(q))
      .map((i) => ({ key: `page-${i.path}`, group: 'Pages', title: i.label, path: i.path }))
    const results =
      search.data && term.length >= 2
        ? [...search.data.projects, ...search.data.tasks, ...search.data.contacts, ...search.data.reminders, ...(search.data.meetings ?? [])].map((r) => ({
            key: `${r.type}-${r.id}`,
            group: GROUP_LABEL[r.type],
            title: r.title,
            subtitle: r.subtitle,
            path: resultPath(r),
          }))
        : []
    return [...pages, ...results]
  }, [query, me.role, search.data, term])

  const activeIndex = Math.min(active, Math.max(items.length - 1, 0))

  function choose(item: Item | undefined) {
    if (!item) return
    onClose()
    navigate(item.path)
  }

  function onKeyDown(e: KeyboardEvent<HTMLDivElement>) {
    if (e.key === 'ArrowDown') {
      e.preventDefault()
      setActive((i) => (items.length ? (Math.min(i, items.length - 1) + 1) % items.length : 0))
    } else if (e.key === 'ArrowUp') {
      e.preventDefault()
      setActive((i) => (items.length ? (Math.min(i, items.length - 1) - 1 + items.length) % items.length : 0))
    } else if (e.key === 'Enter') {
      e.preventDefault()
      choose(items[activeIndex])
    } else if (e.key === 'Escape') {
      e.preventDefault()
      onClose()
    } else if (e.key === 'Tab') {
      // Focus stays in the dialog: the input is its only tab stop.
      e.preventDefault()
      inputRef.current?.focus()
    }
  }

  const searching = term.length >= 2 && search.isFetching
  let lastGroup = ''

  return (
    <div className="fixed inset-0 z-50 flex items-start justify-center bg-nav/60 p-3 pt-[12vh] backdrop-blur-sm" onMouseDown={onClose}>
      <div
        ref={dialogRef}
        role="dialog"
        aria-modal="true"
        aria-label="Search Tracker"
        onKeyDown={onKeyDown}
        onMouseDown={(e) => e.stopPropagation()}
        className="w-full max-w-xl overflow-hidden rounded-2xl border border-bd bg-card shadow-pop"
      >
        <div className="flex items-center gap-2 border-b border-bd px-4">
          <Search className="size-4 text-mu" aria-hidden="true" />
          <input
            ref={inputRef}
            role="combobox"
            aria-expanded="true"
            aria-controls="palette-results"
            aria-activedescendant={items[activeIndex] ? `palette-${items[activeIndex].key}` : undefined}
            aria-label="Search pages, projects, action items, contacts and reminders"
            placeholder="Search pages, projects, action items, contacts, reminders…"
            value={query}
            onChange={(e) => {
              setQuery(e.target.value)
              setActive(0)
            }}
            className="h-12 flex-1 bg-transparent text-sm outline-none"
          />
          {searching && <span className="text-xs text-mu" role="status">Searching…</span>}
        </div>
        <p className="sr-only" aria-live="polite">{items.length === 1 ? '1 result' : `${items.length} results`}</p>
        <ul id="palette-results" role="listbox" aria-label="Results" className="max-h-96 overflow-auto py-1">
          {items.map((item, index) => {
            const header = item.group !== lastGroup ? item.group : null
            lastGroup = item.group
            return (
              <li key={item.key} role="presentation">
                {header && <div className="px-4 pt-2 pb-1 text-[11px] font-semibold tracking-wider text-mu uppercase">{header}</div>}
                <div
                  id={`palette-${item.key}`}
                  role="option"
                  aria-selected={index === activeIndex}
                  onMouseEnter={() => setActive(index)}
                  onClick={() => choose(item)}
                  className={`mx-1.5 cursor-pointer rounded-lg px-3 py-2 ${index === activeIndex ? 'bg-acs text-ac' : ''}`}
                >
                  <span className="block text-sm font-medium">{item.title}</span>
                  {item.subtitle && <span className="block text-xs text-mu">{item.subtitle}</span>}
                </div>
              </li>
            )
          })}
        </ul>
        {search.isError && term.length >= 2 && <p role="alert" className="px-4 pb-3 text-sm text-danger">Search failed. Pages are still listed.</p>}
        {items.length === 0 && !searching && <p className="px-4 pb-4 text-sm text-mu">No results</p>}
        <p className="border-t border-bd px-4 py-2 text-[11px] text-mu">↑ ↓ to move · Enter to open · Esc to close</p>
      </div>
    </div>
  )
}
