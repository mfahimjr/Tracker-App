// Pure helpers for LeaveForm.tsx, kept apart so the component file only exports components.

// Payload keys of StoreLeaveRequest. The backend reports overlap and no-working-day errors on
// `from`, the balance cap on `type`, AM/PM and year-span errors on `to` (spec 2.6 to 2.14).
export const LEAVE_FIELDS = ['user_id', 'type', 'from', 'to', 'period', 'reason', 'attachment', 'relief_user_id', 'notes'] as const
export type LeaveField = (typeof LEAVE_FIELDS)[number]
export type LeaveFieldErrors = Partial<Record<LeaveField, string[]>>

// Spec 11.2. The server checks content type and extension again; this is only fast feedback.
export const MAX_ATTACHMENT_BYTES = 5 * 1024 * 1024
const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png']
const MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png']
export const ATTACHMENT_ACCEPT = '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png'

export function attachmentError(file: File): string | null {
  const dot = file.name.lastIndexOf('.')
  const ext = dot >= 0 ? file.name.slice(dot + 1).toLowerCase() : ''
  // Some systems report an empty MIME type; the extension decides then.
  if (!EXTENSIONS.includes(ext) || (file.type !== '' && !MIME_TYPES.includes(file.type))) {
    return 'The attachment must be a PDF, JPG or PNG file.'
  }
  if (file.size > MAX_ATTACHMENT_BYTES) return 'The attachment must not be larger than 5 MB.'
  return null
}

// Splits Laravel's { field: [msg] } into messages shown beside a field and messages for the top
// of the form. Nested keys such as attachment.0 belong to their parent field; unknown keys are general.
export function splitErrors(errors: Record<string, string[]>): { fields: LeaveFieldErrors; general: string[] } {
  const fields: LeaveFieldErrors = {}
  const general: string[] = []
  for (const [key, messages] of Object.entries(errors)) {
    const base = key.split('.')[0]
    if ((LEAVE_FIELDS as readonly string[]).includes(base)) {
      const field = base as LeaveField
      fields[field] = [...(fields[field] ?? []), ...messages]
    } else {
      general.push(...messages)
    }
  }
  return { fields, general }
}
