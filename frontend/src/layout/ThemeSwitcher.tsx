import { Monitor, Moon, Sun, type LucideIcon } from 'lucide-react'
import { useSaveTheme } from '../theme/useAccountTheme'
import { useTheme } from '../theme/useTheme'
import type { ThemePreference } from '../theme/resolve'

const OPTIONS: { value: ThemePreference; label: string; icon: LucideIcon }[] = [
  { value: 'light', label: 'Light', icon: Sun },
  { value: 'dark', label: 'Dark', icon: Moon },
  { value: 'system', label: 'System', icon: Monitor },
]

// Req 3.1: Light, Dark and System. Applies immediately and saves to the account (phase 2 completion 5.1).
export function ThemeSwitcher() {
  const { preference } = useTheme()
  const saveTheme = useSaveTheme()
  return (
    <div role="radiogroup" aria-label="Theme" className="flex items-center rounded-lg border border-bd bg-card p-0.5">
      {OPTIONS.map(({ value, label, icon: Icon }) => {
        const selected = preference === value
        return (
          <button
            key={value}
            type="button"
            role="radio"
            aria-checked={selected}
            aria-label={label}
            title={label}
            onClick={() => void saveTheme(value)}
            className={`grid size-7 place-items-center rounded-md transition focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ac ${
              selected ? 'bg-acs text-ac' : 'text-mu hover:text-tx'
            }`}
          >
            <Icon className="size-4" aria-hidden="true" />
          </button>
        )
      })}
    </div>
  )
}
