import type { FolderDto } from '../../api/directories'

// The tree endpoint returns a flat list of the folders the user may view. These helpers rebuild the
// structure for the tree, the breadcrumb and the Up button (requirement 1.6).

export function childrenOf(folders: FolderDto[], parentId: number | null): FolderDto[] {
  return folders.filter((f) => f.parent_id === parentId).sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }))
}

// Folders from the top down to `id`. A parent the user cannot see ends the chain, so a folder shared
// with Staff below a hidden one starts its own breadcrumb.
export function ancestry(folders: FolderDto[], id: number | null): FolderDto[] {
  const byId = new Map(folders.map((f) => [f.id, f]))
  const out: FolderDto[] = []
  let current = id === null ? undefined : byId.get(id)
  while (current && out.length < 50) {
    out.unshift(current)
    current = current.parent_id === null ? undefined : byId.get(current.parent_id)
  }
  return out
}

// Visible folders whose parent is not visible act as top-level entries.
export function roots(folders: FolderDto[]): FolderDto[] {
  const ids = new Set(folders.map((f) => f.id))
  return folders
    .filter((f) => f.parent_id === null || !ids.has(f.parent_id))
    .sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }))
}

// The `?folder=` value as a folder the user can see, or null for the top level.
export function parseFolderParam(value: string | null, folders: FolderDto[]): number | null {
  if (!value || !/^\d+$/.test(value)) return null
  const id = Number(value)
  return folders.some((f) => f.id === id) ? id : null
}

// Ids of `id` and everything below it, used to keep a folder from being moved into itself.
export function subtreeIds(folders: FolderDto[], id: number): Set<number> {
  const out = new Set([id])
  let grew = true
  while (grew) {
    grew = false
    for (const f of folders) {
      if (f.parent_id !== null && out.has(f.parent_id) && !out.has(f.id)) {
        out.add(f.id)
        grew = true
      }
    }
  }
  return out
}
