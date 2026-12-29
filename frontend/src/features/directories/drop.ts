import type { DragEvent } from 'react'

// Files dropped as a folder arrive as directory entries. Their files are read recursively, so dropping
// a folder uploads what is inside it into the current folder (requirement 3.2).
export async function filesFromDrop(e: DragEvent): Promise<File[]> {
  const items = Array.from(e.dataTransfer.items ?? [])
  const entries = items.map((i) => i.webkitGetAsEntry?.()).filter((x): x is FileSystemEntry => Boolean(x))
  if (entries.length === 0) return Array.from(e.dataTransfer.files ?? [])

  const out: File[] = []
  async function walk(entry: FileSystemEntry): Promise<void> {
    if (entry.isFile) {
      out.push(await new Promise<File>((res, rej) => (entry as FileSystemFileEntry).file(res, rej)))
    } else if (entry.isDirectory) {
      const reader = (entry as FileSystemDirectoryEntry).createReader()
      // readEntries returns the directory in chunks until it returns an empty list.
      for (;;) {
        const chunk = await new Promise<FileSystemEntry[]>((res, rej) => reader.readEntries(res, rej))
        if (chunk.length === 0) break
        for (const child of chunk) await walk(child)
      }
    }
  }
  for (const entry of entries) await walk(entry)
  return out
}
