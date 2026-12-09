import { useState, type ReactNode } from 'react'
import { createDemoData } from './demo'
import { DataContext } from './context'
import type { AppData } from './types'

// Holds the Billing and Directories demo data for the signed-in session. Lives only in memory: a reload resets it.
export function DataProvider({ children }: { children: ReactNode }) {
  const [data, setData] = useState<AppData>(createDemoData)

  return <DataContext.Provider value={{ data, update: (change) => setData(change) }}>{children}</DataContext.Provider>
}
