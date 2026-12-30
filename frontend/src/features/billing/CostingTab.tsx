import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus, Trash2 } from 'lucide-react'
import { ApiError } from '../../api/client'
import { computeCosting, costingApi, ratesApi, type CostingLine, type CostingScenario } from '../../api/financeExtras'
import { Badge, Button, Card, EmptyState, TableScroll, td, th } from '../../components/ui'
import { useFeedback } from '../../feedback/useFeedback'
import { errorMessage, useProjects } from '../../hooks/useProjects'
import { COSTING_SECTIONS, type CostingSection } from '../../lib/constants'
import { fmtDate, money } from '../../lib/format'
import { ringgitToSen, senToRinggit } from './money'

const CONTROL = 'w-full rounded-lg border border-bd bg-card px-2.5 py-1.5 text-sm'

interface Row {
  section: CostingSection
  description: string
  quantity: string
  cost: string
}

const blank = (section: CostingSection = 'labour'): Row => ({ section, description: '', quantity: '1', cost: '' })

// Master prompt section 15: costs by section, contingency, target margin, gross profit, margin and break-even.
export function CostingTab() {
  const qc = useQueryClient()
  const { toast, confirm } = useFeedback()
  const scenarios = useQuery({ queryKey: ['costing-scenarios'], queryFn: () => costingApi.list() })
  const inflation = useQuery({ queryKey: ['reference', 'inflation'], queryFn: ratesApi.inflation, staleTime: 3_600_000 })
  const projects = useProjects({ per_page: 100, sort: 'name' })

  const [editingId, setEditingId] = useState<number | null>(null)
  const [name, setName] = useState('')
  const [projectId, setProjectId] = useState('')
  const [rows, setRows] = useState<Row[]>([blank('labour')])
  const [contingency, setContingency] = useState('10')
  const [margin, setMargin] = useState('30')
  const [quoted, setQuoted] = useState('')
  const [errors, setErrors] = useState<Record<string, string[]>>({})

  const lines: CostingLine[] = rows.map((r) => ({ section: r.section, description: r.description.trim(), quantity: Number(r.quantity) || 0, unit_cost_sen: ringgitToSen(r.cost) }))
  const result = computeCosting(lines, Number(contingency) || 0, Number(margin) || 0, quoted ? ringgitToSen(quoted) : null)

  function load(s: CostingScenario) {
    setEditingId(s.id)
    setName(s.name)
    setProjectId(s.project ? String(s.project.id) : '')
    setRows(s.lines.map((l) => ({ section: l.section, description: l.description ?? '', quantity: String(l.quantity), cost: senToRinggit(l.unit_cost_sen) })))
    setContingency(String(s.contingency_pct))
    setMargin(String(s.target_margin_pct))
    setQuoted(s.quoted_price_sen ? senToRinggit(s.quoted_price_sen) : '')
    setErrors({})
  }

  function reset() {
    setEditingId(null)
    setName('')
    setProjectId('')
    setRows([blank('labour')])
    setContingency('10')
    setMargin('30')
    setQuoted('')
    setErrors({})
  }

  async function save() {
    setErrors({})
    if (!name.trim()) return setErrors({ name: ['Name the scenario to save it.'] })
    const input = {
      name: name.trim(),
      project_id: projectId ? Number(projectId) : null,
      lines,
      contingency_pct: Number(contingency) || 0,
      target_margin_pct: Number(margin) || 0,
      quoted_price_sen: quoted ? ringgitToSen(quoted) : null,
    }
    try {
      const saved = editingId ? await costingApi.update(editingId, input) : await costingApi.create(input)
      setEditingId(saved.id)
      toast(`Scenario "${saved.name}" saved`)
      await qc.invalidateQueries({ queryKey: ['costing-scenarios'] })
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) setErrors(e.errors)
      else toast(errorMessage(e))
    }
  }

  const setRow = (k: number, patch: Partial<Row>) => setRows((rs) => rs.map((r, i) => (i === k ? { ...r, ...patch } : r)))
  const marginTooLow = result.margin_pct !== null && result.margin_pct < (Number(margin) || 0)

  return (
    <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(260px,1fr)]">
      <Card className="!mb-0">
        <div className="mb-3 grid gap-3 sm:grid-cols-2">
          <div>
            <label htmlFor="cs-name" className="text-xs font-medium text-mu">Scenario name</label>
            <input id="cs-name" value={name} onChange={(e) => setName(e.target.value)} className={CONTROL + ' mt-1'} />
            {errors.name && <p role="alert" className="mt-1 text-xs text-danger">{errors.name[0]}</p>}
          </div>
          <div>
            <label htmlFor="cs-project" className="text-xs font-medium text-mu">Project</label>
            <select id="cs-project" value={projectId} onChange={(e) => setProjectId(e.target.value)} className={CONTROL + ' mt-1'}>
              <option value="">No project</option>
              {(projects.data?.projects ?? []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
          </div>
        </div>

        <TableScroll>
          <table className="w-full min-w-150 border-collapse text-sm">
            <thead>
              <tr>{['Section', 'Description', 'Qty / hours', 'Unit cost (RM)', 'Cost', ''].map((h) => <th key={h} className={th}>{h}</th>)}</tr>
            </thead>
            <tbody>
              {rows.map((r, k) => {
                const cost = Math.floor((Math.round((Number(r.quantity) || 0) * 100) * ringgitToSen(r.cost) + 50) / 100)
                return (
                  <tr key={k}>
                    <td className={td}>
                      <select aria-label={`Line ${k + 1} section`} value={r.section} onChange={(e) => setRow(k, { section: e.target.value as CostingSection })} className={CONTROL}>
                        {COSTING_SECTIONS.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
                      </select>
                    </td>
                    <td className={td}><input aria-label={`Line ${k + 1} description`} value={r.description} onChange={(e) => setRow(k, { description: e.target.value })} className={CONTROL} /></td>
                    <td className={td}><input aria-label={`Line ${k + 1} quantity`} type="number" min="0" step="0.01" value={r.quantity} onChange={(e) => setRow(k, { quantity: e.target.value })} className={CONTROL + ' w-24'} /></td>
                    <td className={td}><input aria-label={`Line ${k + 1} unit cost`} type="number" min="0" step="0.01" value={r.cost} onChange={(e) => setRow(k, { cost: e.target.value })} className={CONTROL + ' w-28'} /></td>
                    <td className={td + ' text-right whitespace-nowrap'}>{money(cost)}</td>
                    <td className={td}>
                      <button type="button" aria-label={`Remove line ${k + 1}`} disabled={rows.length === 1} onClick={() => setRows((rs) => rs.filter((_, i) => i !== k))} className="grid size-8 cursor-pointer place-items-center rounded-md text-danger hover:bg-danger/10 disabled:opacity-40">
                        <Trash2 className="size-4" aria-hidden="true" />
                      </button>
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </TableScroll>
        <Button className="mt-2" onClick={() => setRows((rs) => [...rs, blank(rs[rs.length - 1]?.section)])}><Plus className="mr-1 inline size-4" aria-hidden="true" />Add cost line</Button>

        <div className="mt-4 grid gap-3 sm:grid-cols-3">
          <label className="text-xs font-medium text-mu">Contingency %<input type="number" min="0" max="100" value={contingency} onChange={(e) => setContingency(e.target.value)} className={CONTROL + ' mt-1'} /></label>
          <label className="text-xs font-medium text-mu">Target margin %<input type="number" min="0" max="95" value={margin} onChange={(e) => setMargin(e.target.value)} className={CONTROL + ' mt-1'} /></label>
          <label className="text-xs font-medium text-mu">Quoted price (RM, optional)<input type="number" min="0" step="0.01" value={quoted} onChange={(e) => setQuoted(e.target.value)} className={CONTROL + ' mt-1'} /></label>
        </div>
        {Object.entries(errors).filter(([k]) => k !== 'name').map(([k, m]) => <p key={k} role="alert" className="mt-1 text-xs text-danger">{m[0]}</p>)}
        <div className="mt-4 flex flex-wrap gap-2">
          <Button variant="primary" onClick={() => void save()}>{editingId ? 'Save scenario' : 'Save as scenario'}</Button>
          {editingId && <Button onClick={reset}>New scenario</Button>}
        </div>
      </Card>

      <div>
        <Card>
          <h3 className="mb-2 text-sm font-semibold">Result</h3>
          <dl className="space-y-1 text-sm" aria-live="polite">
            {COSTING_SECTIONS.filter((s) => result.by_section[s.value] > 0).map((s) => (
              <div key={s.value} className="flex justify-between text-mu"><dt>{s.label}</dt><dd>{money(result.by_section[s.value])}</dd></div>
            ))}
            <div className="flex justify-between"><dt>Direct cost</dt><dd>{money(result.direct_cost_sen)}</dd></div>
            <div className="flex justify-between"><dt>Contingency</dt><dd>{money(result.contingency_sen)}</dd></div>
            <div className="flex justify-between border-t border-bd pt-1 font-semibold"><dt>Break-even price</dt><dd>{money(result.break_even_sen)}</dd></div>
            <div className="flex justify-between text-base font-bold text-ac"><dt>Price for {Number(margin) || 0}% margin</dt><dd>{money(result.recommended_price_sen)}</dd></div>
            {result.gross_profit_sen !== null && (
              <>
                <div className="flex justify-between border-t border-bd pt-1"><dt>Gross profit at quote</dt><dd className={result.gross_profit_sen < 0 ? 'text-danger' : ''}>{money(result.gross_profit_sen)}</dd></div>
                <div className="flex justify-between"><dt>Margin at quote</dt><dd className={marginTooLow ? 'font-semibold text-danger' : ''}>{result.margin_pct}%{marginTooLow ? ' (below target)' : ''}</dd></div>
              </>
            )}
          </dl>
        </Card>

        <Card>
          <h3 className="mb-1 text-sm font-semibold">Inflation reference</h3>
          {inflation.data && (
            <>
              <p className="text-2xl font-bold">{inflation.data.inflation_pct}%</p>
              <p className="text-xs text-mu">
                Consumer prices, year on year, {fmtDate(inflation.data.date)}. {inflation.data.source === 'Demo' ? <Badge tone="neutral">Demo figure</Badge> : 'Source: OpenDOSM (data.gov.my).'}
              </p>
              <p className="mt-1 text-xs text-mu">A reference for contingency and pricing, not an actual expense.</p>
            </>
          )}
        </Card>

        <Card>
          <h3 className="mb-2 text-sm font-semibold">Saved scenarios</h3>
          {scenarios.data?.length === 0 && <EmptyState title="No scenarios" message="Save a costing to compare options later." />}
          {scenarios.data && scenarios.data.length > 0 && (
            <TableScroll>
              <table className="w-full border-collapse text-sm">
                <thead><tr>{['Scenario', 'Cost', ''].map((h) => <th key={h} className={th}>{h}</th>)}</tr></thead>
                <tbody>
                  {scenarios.data.map((s) => (
                    <tr key={s.id} className={s.id === editingId ? 'bg-acs' : ''}>
                      <td className={td}>
                        <button type="button" onClick={() => load(s)} className="cursor-pointer text-left font-medium text-ac hover:underline">{s.name}</button>
                        {s.project && <span className="block text-xs text-mu">{s.project.name}</span>}
                      </td>
                      <td className={td + ' whitespace-nowrap'}>{money(s.result.total_cost_sen)}</td>
                      <td className={td}>
                        <Button
                          variant="danger"
                          onClick={async () => {
                            if (!(await confirm(`Delete scenario "${s.name}"?`))) return
                            try {
                              await costingApi.remove(s.id)
                              if (s.id === editingId) reset()
                              await qc.invalidateQueries({ queryKey: ['costing-scenarios'] })
                            } catch (e) {
                              toast(errorMessage(e))
                            }
                          }}
                        >
                          Delete
                        </Button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableScroll>
          )}
        </Card>
      </div>
    </div>
  )
}
