import { useCallback, useState } from 'react'

export const SIDEBAR_STORAGE_KEY = 'tracker-sidebar'

function read(): boolean {
  try {
    return localStorage.getItem(SIDEBAR_STORAGE_KEY) === 'collapsed'
  } catch {
    return false
  }
}

// Req 4.3: collapse choice survives reloads.
export function useSidebarCollapsed() {
  const [collapsed, setCollapsed] = useState(read)
  const toggle = useCallback(() => {
    setCollapsed((prev) => {
      const next = !prev
      try {
        localStorage.setItem(SIDEBAR_STORAGE_KEY, next ? 'collapsed' : 'expanded')
      } catch {
        // storage unavailable: keep the in-memory choice
      }
      return next
    })
  }, [])
  return { collapsed, toggle }
}
