import { initials } from './initials'

// Profile photo, or initials when there is none.
export function Avatar({ name, photoUrl, size = 'size-8 text-xs' }: { name: string; photoUrl: string | null; size?: string }) {
  return (
    <span className={`grid shrink-0 place-items-center overflow-hidden rounded-full bg-acs font-semibold text-ac ${size}`}>
      {photoUrl ? <img src={photoUrl} alt="" className="size-full object-cover" /> : initials(name) || '?'}
    </span>
  )
}
