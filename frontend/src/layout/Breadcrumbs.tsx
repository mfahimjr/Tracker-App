import { ChevronRight } from 'lucide-react'
import { Link, useLocation } from 'react-router-dom'
import { pageInfo } from './pageInfo'

export function Breadcrumbs() {
  const { pathname } = useLocation()
  const { title, group } = pageInfo(pathname)
  return (
    <nav aria-label="Breadcrumb">
      <ol className="flex items-center gap-1 text-xs font-medium text-mu">
        <li>
          <Link to="/" className="rounded hover:text-tx focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ac">
            Tracker
          </Link>
        </li>
        {group && (
          <li className="flex items-center gap-1">
            <ChevronRight className="size-3" aria-hidden="true" />
            <span>{group}</span>
          </li>
        )}
        <li className="flex items-center gap-1">
          <ChevronRight className="size-3" aria-hidden="true" />
          <span aria-current="page" className="text-tx">{title}</span>
        </li>
      </ol>
    </nav>
  )
}
