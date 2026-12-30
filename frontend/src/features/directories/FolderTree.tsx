import { useState } from 'react'
import { ChevronDown, ChevronRight, Lock } from 'lucide-react'
import type { FolderDto } from '../../api/directories'
import { Button } from '../../components/ui'
import { ancestry, childrenOf, roots } from './path'

interface TreeProps {
  folders: FolderDto[]
  selected: number | null
  onSelect: (id: number | null) => void
}

function Node({ folder, folders, selected, onSelect, open, toggle, depth }: TreeProps & {
  folder: FolderDto
  open: Set<number>
  toggle: (id: number) => void
  depth: number
}) {
  const kids = childrenOf(folders, folder.id)
  const expanded = open.has(folder.id)
  return (
    <li>
      <div className="flex items-center" style={{ paddingLeft: depth * 12 }}>
        {kids.length > 0 ? (
          <button type="button" aria-label={expanded ? `Collapse ${folder.name}` : `Expand ${folder.name}`} onClick={() => toggle(folder.id)} className="cursor-pointer rounded p-0.5 text-mu hover:bg-acs">
            {expanded ? <ChevronDown className="size-3.5" /> : <ChevronRight className="size-3.5" />}
          </button>
        ) : (
          <span className="w-4.5" />
        )}
        <button
          type="button"
          aria-current={selected === folder.id ? 'page' : undefined}
          onClick={() => onSelect(folder.id)}
          className={`flex min-w-0 flex-1 cursor-pointer items-center gap-1 rounded-md px-1.5 py-1 text-left text-sm ${selected === folder.id ? 'bg-acs font-semibold text-ac' : 'hover:bg-acs'}`}
        >
          <span className="truncate">{folder.name}</span>
          {folder.managers_only && <Lock className="size-3 shrink-0 text-mu" aria-label="Managers only" />}
        </button>
      </div>
      {expanded && kids.length > 0 && (
        <ul>
          {kids.map((k) => (
            <Node key={k.id} folder={k} folders={folders} selected={selected} onSelect={onSelect} open={open} toggle={toggle} depth={depth + 1} />
          ))}
        </ul>
      )}
    </li>
  )
}

export function FolderTree({ folders, selected, onSelect }: TreeProps) {
  // The path to the selected folder starts expanded.
  const [open, setOpen] = useState<Set<number>>(() => new Set(ancestry(folders, selected).map((f) => f.id)))
  const toggle = (id: number) => setOpen((s) => {
    const next = new Set(s)
    if (next.has(id)) next.delete(id)
    else next.add(id)
    return next
  })
  const select = (id: number | null) => {
    if (id !== null) setOpen((s) => new Set([...s, ...ancestry(folders, id).map((f) => f.id)]))
    onSelect(id)
  }

  return (
    <nav aria-label="Folders">
      <button
        type="button"
        onClick={() => select(null)}
        aria-current={selected === null ? 'page' : undefined}
        className={`mb-1 w-full cursor-pointer rounded-md px-1.5 py-1 text-left text-sm ${selected === null ? 'bg-acs font-semibold text-ac' : 'hover:bg-acs'}`}
      >
        All folders
      </button>
      <ul>
        {roots(folders).map((f) => (
          <Node key={f.id} folder={f} folders={folders} selected={selected} onSelect={select} open={open} toggle={toggle} depth={0} />
        ))}
      </ul>
    </nav>
  )
}

// Up, the top level and each folder on the way down (requirement 1.6).
export function Breadcrumbs({ folders, selected, onSelect }: TreeProps) {
  const chain = ancestry(folders, selected)
  return (
    <nav aria-label="Breadcrumb" className="flex flex-wrap items-center gap-1">
      {chain.length > 0 && (
        <Button variant="ghost" onClick={() => onSelect(chain.length > 1 ? chain[chain.length - 2].id : null)}>← Up</Button>
      )}
      <Button variant="ghost" onClick={() => onSelect(null)}>Directories</Button>
      {chain.map((c) => (
        <span key={c.id} className="flex items-center gap-1">
          /
          <Button variant="ghost" aria-current={c.id === selected ? 'page' : undefined} onClick={() => onSelect(c.id)}>{c.name}</Button>
        </span>
      ))}
    </nav>
  )
}
