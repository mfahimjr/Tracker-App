// Demo content ported from the prototype (Tracker.html). Replaced by API data as each module ships.
// Only the Directories tree remains here; every other module is served by the API.
import type { AppData } from './types'

export const newId = () => crypto.randomUUID()

export function createDemoData(): AppData {
  return {
    root: {
      id: newId(),
      name: '',
      files: [],
      folders: [
        { id: newId(), name: 'Organisation (All Staff)', folders: [], files: [{ id: newId(), name: 'Staff-Handbook.pdf', note: 'Applies to every staff member' }] },
        { id: newId(), name: 'Operations', folders: [{ id: newId(), name: 'Templates', folders: [], files: [] }], files: [{ id: newId(), name: 'SOP-v1.pdf', note: 'Onboarding steps' }] },
        { id: newId(), name: 'Engineering', folders: [], files: [] },
        { id: newId(), name: 'Finance', folders: [], files: [] },
        { id: newId(), name: 'Inventory', folders: [], files: [] },
        { id: newId(), name: 'Documentation', folders: [], files: [] },
        { id: newId(), name: 'Artifacts', folders: [], files: [] },
      ],
    },
  }
}
