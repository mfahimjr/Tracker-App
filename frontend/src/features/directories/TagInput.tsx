import { useId, useState } from 'react'
import { X } from 'lucide-react'
import { useDocumentTags } from '../../hooks/useDirectories'
import { useDebounced } from '../../hooks/useDebounced'

const MAX_TAGS = 10

// Same normalisation as the server (requirement 6.2): trimmed, lower case, 1 to 30 characters.
const normaliseTag = (t: string) => t.trim().toLowerCase().slice(0, 30)

// Tag chips with suggestions of tags the user can already see (requirement 6.4).
export function TagInput({ value, onChange }: { value: string[]; onChange: (tags: string[]) => void }) {
  const [text, setText] = useState('')
  const term = useDebounced(normaliseTag(text), 250)
  const suggestions = useDocumentTags(term)
  const listId = useId()

  function add(raw: string) {
    const tag = normaliseTag(raw)
    if (tag && !value.includes(tag) && value.length < MAX_TAGS) onChange([...value, tag])
    setText('')
  }

  const options = (suggestions.data ?? []).map((s) => s.tag).filter((t) => !value.includes(t))

  return (
    <div>
      <label htmlFor={`${listId}-input`} className="text-xs font-medium text-mu">Tags (up to {MAX_TAGS})</label>
      <div className="mt-1 flex flex-wrap items-center gap-1.5 rounded-lg border border-bd bg-card px-2 py-1.5">
        {value.map((tag) => (
          <span key={tag} className="inline-flex items-center gap-1 rounded-full bg-acs px-2 py-0.5 text-xs text-ac">
            {tag}
            <button type="button" aria-label={`Remove tag ${tag}`} onClick={() => onChange(value.filter((t) => t !== tag))} className="cursor-pointer">
              <X className="size-3" />
            </button>
          </span>
        ))}
        {value.length < MAX_TAGS && (
          <input
            id={`${listId}-input`}
            list={listId}
            value={text}
            maxLength={30}
            placeholder={value.length === 0 ? 'Type a tag and press Enter' : ''}
            onChange={(e) => {
              // Picking a datalist option fires a change with the full value.
              if (options.includes(e.target.value)) add(e.target.value)
              else setText(e.target.value)
            }}
            onKeyDown={(e) => {
              if (e.key === 'Enter' || e.key === ',') {
                e.preventDefault()
                add(text)
              } else if (e.key === 'Backspace' && !text && value.length > 0) {
                onChange(value.slice(0, -1))
              }
            }}
            onBlur={() => text && add(text)}
            className="min-w-24 flex-1 bg-transparent text-sm outline-none"
          />
        )}
        <datalist id={listId}>
          {options.map((t) => <option key={t} value={t} />)}
        </datalist>
      </div>
    </div>
  )
}
