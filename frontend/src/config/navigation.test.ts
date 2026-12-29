import { describe, expect, it } from 'vitest'
import { navFor } from './navigation'

const labels = (role: Parameters<typeof navFor>[0]) => navFor(role).map((g) => g.label)

describe('navFor', () => {
  it('hides the Finance group from Staff', () => {
    expect(labels('Staff')).not.toContain('Finance')
    expect(navFor('Staff').flatMap((g) => g.items.map((i) => i.path))).not.toContain('/billing')
  })

  it('shows Finance to CEO and Admin', () => {
    expect(labels('CEO')).toContain('Finance')
    expect(labels('Admin')).toContain('Finance')
  })

  it('lists Calendar under Workspace and the System pages for every role', () => {
    const paths = (group: string) => navFor('Staff').find((g) => g.label === group)?.items.map((i) => i.path)
    expect(paths('Workspace')).toEqual(['/', '/projects', '/calendar', '/meetings'])
    expect(paths('System')).toEqual(['/notifications', '/settings', '/profile'])
  })

  it('orders groups and gives every item an icon', () => {
    expect(labels('CEO')).toEqual(['Workspace', 'People', 'Finance', 'Resources', 'System'])
    for (const item of navFor('CEO').flatMap((g) => g.items)) expect(item.icon).toBeDefined()
  })
})
