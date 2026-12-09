export interface Task {
  id: string
  text: string
  owner: string
  due: string | null
  done: boolean
}

export type DerivedStatus = 'Completed' | 'On hold' | 'Overdue' | 'Ongoing' | 'Upcoming'

export interface Project {
  id: string
  // Optional fields are filled from the API (see api/projects.ts toProject).
  code?: string
  ownerId?: number | null
  ownerName?: string
  description?: string | null
  memberIds?: number[]
  derivedStatus?: DerivedStatus
  taskCounts?: { total: number; done: number }
  name: string
  client: string
  start: string | null
  deadline: string | null
  // One index per lifecycle stage, into STAGE_STATUSES (0 Complete ... 4 Not set).
  stages: number[]
  tasks: Task[]
}

export interface FileItem {
  id: string
  name: string
  note: string
}

export interface FolderNode {
  id: string
  name: string
  folders: FolderNode[]
  files: FileItem[]
}

export interface AppData {
  root: FolderNode
}
