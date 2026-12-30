// Display helpers for documents. The server decides what is served inline; these only pick the viewer.

export type PreviewKind = 'image' | 'pdf' | 'text' | 'none'

// SVG and HTML are never accepted by the server, and never shown inline here either.
const IMAGE = ['image/png', 'image/jpeg', 'image/gif', 'image/webp']
const TEXT = ['text/plain', 'text/markdown', 'text/csv']

// Requirement 8.1: text previews show at most 1 MB.
export const TEXT_PREVIEW_LIMIT = 1024 * 1024

export function previewKind(mime: string | null): PreviewKind {
  if (!mime) return 'none'
  if (IMAGE.includes(mime)) return 'image'
  if (mime === 'application/pdf') return 'pdf'
  if (TEXT.includes(mime)) return 'text'
  return 'none'
}

const TYPE_LABELS: Record<string, string> = {
  'application/pdf': 'PDF',
  'image/png': 'PNG image',
  'image/jpeg': 'JPEG image',
  'image/gif': 'GIF image',
  'image/webp': 'WebP image',
  'text/plain': 'Text',
  'text/markdown': 'Markdown',
  'text/csv': 'CSV',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'Word',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'Excel',
  'application/vnd.openxmlformats-officedocument.presentationml.presentation': 'PowerPoint',
  'application/zip': 'ZIP',
}

export const typeLabel = (mime: string | null) => (mime ? TYPE_LABELS[mime] ?? 'File' : '-')

export function fileSize(bytes: number | null): string {
  if (bytes === null) return '-'
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(bytes < 10 * 1024 ? 1 : 0)} KB`
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`
}

// The allow list of config/directories.php, so the picker offers only files the server accepts.
export const ACCEPT = '.pdf,.png,.jpg,.jpeg,.webp,.gif,.txt,.md,.csv,.docx,.xlsx,.pptx,.zip'
