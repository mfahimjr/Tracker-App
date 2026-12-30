// Req 4.9. Default text; task 11.1 adds api/appConfig.ts, after which the text can come from /api/app-config.
export const DEMO_WORKSPACE_LABEL = 'Pepper Labs Demo Workspace'

export function DemoBadge({ label = DEMO_WORKSPACE_LABEL }: { label?: string }) {
  return (
    <span className="inline-flex items-center gap-1.5 rounded-full border border-bd bg-acs px-2.5 py-1 text-xs font-medium whitespace-nowrap text-ac">
      <span className="size-1.5 rounded-full bg-warning" aria-hidden="true" />
      {label}
    </span>
  )
}
