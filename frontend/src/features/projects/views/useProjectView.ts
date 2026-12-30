import { useCallback } from 'react'
import { useSearchParams } from 'react-router-dom'

export const PROJECT_VIEWS = ['list', 'board', 'timeline'] as const
export type ProjectViewKey = (typeof PROJECT_VIEWS)[number]

const STORAGE_KEY = 'tracker.projects.view'

const isView = (v: string | null): v is ProjectViewKey => PROJECT_VIEWS.includes(v as ProjectViewKey)

function stored(): ProjectViewKey | null {
  try {
    const v = localStorage.getItem(STORAGE_KEY)
    return isView(v) ? v : null
  } catch {
    return null
  }
}

// The view lives in ?view=. Without it, the last choice from local storage, then List (spec 1.1, 1.2).
export function useProjectView(): [ProjectViewKey, (view: ProjectViewKey) => void] {
  const [searchParams, setSearchParams] = useSearchParams()
  const raw = searchParams.get('view')
  const view = isView(raw) ? raw : (stored() ?? 'list')
  const setView = useCallback(
    (next: ProjectViewKey) => {
      try {
        localStorage.setItem(STORAGE_KEY, next)
      } catch {
        // Private mode or blocked storage: the URL still carries the choice.
      }
      setSearchParams(
        (prev) => {
          const q = new URLSearchParams(prev)
          q.set('view', next)
          q.delete('page')
          return q
        },
        { replace: true },
      )
    },
    [setSearchParams],
  )
  return [view, setView]
}