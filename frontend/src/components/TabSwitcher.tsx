import { useRef, type KeyboardEvent, type ReactNode } from 'react'
import { Button } from './ui'

export interface TabDef<K extends string = string> {
  key: K
  label: string
}

interface TabSwitcherProps<K extends string> {
  id: string
  label: string
  tabs: readonly TabDef<K>[]
  selected: K
  onSelect: (key: K) => void
  actions?: ReactNode
}

// WAI-ARIA tabs, manual activation: arrows/Home/End move focus only.
export function TabSwitcher<K extends string>({
  id,
  label,
  tabs,
  selected,
  onSelect,
  actions,
}: TabSwitcherProps<K>) {
  const listRef = useRef<HTMLDivElement>(null)

  function onKeyDown(e: KeyboardEvent<HTMLDivElement>) {
    if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight' && e.key !== 'Home' && e.key !== 'End') return
    const buttons = Array.from(listRef.current?.querySelectorAll<HTMLButtonElement>('[role="tab"]') ?? [])
    const current = buttons.indexOf(document.activeElement as HTMLButtonElement)
    if (current < 0 || buttons.length === 0) return
    e.preventDefault()
    const last = buttons.length - 1
    let next = current
    if (e.key === 'ArrowRight') next = current === last ? 0 : current + 1
    else if (e.key === 'ArrowLeft') next = current === 0 ? last : current - 1
    else if (e.key === 'Home') next = 0
    else next = last
    buttons[next].focus()
  }

  return (
    <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
      <div ref={listRef} role="tablist" aria-label={label} className="flex flex-wrap gap-1.5" onKeyDown={onKeyDown}>
        {tabs.map((t) => (
          <Button
            key={t.key}
            role="tab"
            id={`${id}-tab-${t.key}`}
            aria-selected={t.key === selected}
            aria-controls={`${id}-panel-${t.key}`}
            tabIndex={t.key === selected ? 0 : -1}
            variant={t.key === selected ? 'primary' : 'default'}
            onClick={() => onSelect(t.key)}
          >
            {t.label}
          </Button>
        ))}
      </div>
      {actions}
    </div>
  )
}

export function TabPanel({ tabsId, tabKey, children }: { tabsId: string; tabKey: string; children: ReactNode }) {
  return (
    <div role="tabpanel" id={`${tabsId}-panel-${tabKey}`} aria-labelledby={`${tabsId}-tab-${tabKey}`}>
      {children}
    </div>
  )
}
