// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { TabPanel, TabSwitcher, type TabDef } from './TabSwitcher'

// Vitest globals are off, so testing-library cannot register its own cleanup.
afterEach(cleanup)

type Key = 'one' | 'two' | 'three'

const TABS: readonly TabDef<Key>[] = [
  { key: 'one', label: 'One' },
  { key: 'two', label: 'Two' },
  { key: 'three', label: 'Three' },
]

function setup(selected: Key = 'one', actions?: React.ReactNode) {
  const onSelect = vi.fn()
  const user = userEvent.setup()
  render(
    <>
      <TabSwitcher id="t" label="Sections" tabs={TABS} selected={selected} onSelect={onSelect} actions={actions} />
      <TabPanel tabsId="t" tabKey="one">
        Panel one
      </TabPanel>
    </>,
  )
  return { onSelect, user }
}

const tab = (name: string) => screen.getByRole('tab', { name })

describe('TabSwitcher', () => {
  it('renders tabs in the given order', () => {
    setup()
    expect(screen.getAllByRole('tab').map((t) => t.textContent)).toEqual(['One', 'Two', 'Three'])
  })

  it('styles only the selected tab as primary', () => {
    setup('two')
    expect(tab('Two').className).toContain('bg-grad-primary')
    expect(tab('One').className).not.toContain('bg-grad-primary')
    expect(tab('Three').className).not.toContain('bg-grad-primary')
  })

  it('calls onSelect with the key when a tab is clicked', async () => {
    const { onSelect, user } = setup()
    await user.click(tab('Three'))
    expect(onSelect).toHaveBeenCalledTimes(1)
    expect(onSelect).toHaveBeenCalledWith('three')
  })

  it('moves focus with ArrowRight and wraps from last to first without selecting', async () => {
    const { onSelect, user } = setup()
    tab('One').focus()
    await user.keyboard('{ArrowRight}')
    expect(document.activeElement).toBe(tab('Two'))
    await user.keyboard('{ArrowRight}')
    expect(document.activeElement).toBe(tab('Three'))
    await user.keyboard('{ArrowRight}')
    expect(document.activeElement).toBe(tab('One'))
    expect(onSelect).not.toHaveBeenCalled()
  })

  it('moves focus with ArrowLeft and wraps from first to last without selecting', async () => {
    const { onSelect, user } = setup()
    tab('One').focus()
    await user.keyboard('{ArrowLeft}')
    expect(document.activeElement).toBe(tab('Three'))
    await user.keyboard('{ArrowLeft}')
    expect(document.activeElement).toBe(tab('Two'))
    expect(onSelect).not.toHaveBeenCalled()
  })

  it('moves focus to the first and last tab with Home and End', async () => {
    const { onSelect, user } = setup()
    tab('Two').focus()
    await user.keyboard('{End}')
    expect(document.activeElement).toBe(tab('Three'))
    await user.keyboard('{Home}')
    expect(document.activeElement).toBe(tab('One'))
    expect(onSelect).not.toHaveBeenCalled()
  })

  it('selects the focused tab with Enter', async () => {
    const { onSelect, user } = setup()
    tab('One').focus()
    await user.keyboard('{ArrowRight}{Enter}')
    expect(onSelect).toHaveBeenCalledTimes(1)
    expect(onSelect).toHaveBeenCalledWith('two')
  })

  it('selects the focused tab with Space', async () => {
    const { onSelect, user } = setup()
    tab('One').focus()
    await user.keyboard('{ArrowLeft} ')
    expect(onSelect).toHaveBeenCalledTimes(1)
    expect(onSelect).toHaveBeenCalledWith('three')
  })

  it('exposes tablist semantics and roving tabindex', () => {
    setup('two')
    expect(screen.getByRole('tablist', { name: 'Sections' })).toBeTruthy()
    expect(tab('Two').getAttribute('aria-selected')).toBe('true')
    expect(tab('One').getAttribute('aria-selected')).toBe('false')
    expect(tab('Three').getAttribute('aria-selected')).toBe('false')
    expect(tab('One').getAttribute('aria-controls')).toBe('t-panel-one')
    expect(tab('Two').getAttribute('aria-controls')).toBe('t-panel-two')
    expect(tab('Two').getAttribute('tabindex')).toBe('0')
    expect(tab('One').getAttribute('tabindex')).toBe('-1')
    expect(tab('Three').getAttribute('tabindex')).toBe('-1')
  })

  it('links the tab panel back to its tab', () => {
    setup()
    const panel = screen.getByRole('tabpanel')
    expect(panel.getAttribute('id')).toBe('t-panel-one')
    expect(panel.getAttribute('aria-labelledby')).toBe(tab('One').id)
    expect(tab('One').getAttribute('aria-controls')).toBe(panel.id)
  })

  it('renders the actions node beside the tab row', () => {
    setup('one', <button type="button">Add item</button>)
    expect(screen.getByRole('button', { name: 'Add item' })).toBeTruthy()
    expect(screen.getByRole('tablist').contains(screen.getByRole('button', { name: 'Add item' }))).toBe(false)
  })
})
