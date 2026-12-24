import { beforeEach, describe, expect, it } from 'vitest'
import { RECENT_KEY, readRecent, rememberSearch } from '@/components/app/header-search/recent'
import { accessFor, allLeaves, findLeafBySegment, orgPath, relativePath, segmentOf, toMenuNodes, type ApiMenu } from '@/app/lib/menus'

const leaf = (id: string, title: string, route: string, permission: string | null, visible = true): ApiMenu => ({ id, title, icon: 'Circle', route, mode: null, animation: null, group_label: null, permission, permission_title: permission ? `Title of ${permission}` : null, visible, children: [] })
const tree: ApiMenu[] = [
  leaf('dashboard', 'Dashboard', '', null),
  leaf('forms', 'Forms', 'forms', 'Forms.list'),
  { id: 'access', title: 'Users and access', icon: 'ShieldCheck', route: null, mode: 'dropdown', animation: null, group_label: null, permission: null, visible: true, children: [leaf('roles', 'Roles', 'roles', 'Roles.list', false), leaf('users', 'Users', 'users', 'Users.list')] },
  { id: 'empty', title: 'Empty parent', icon: 'Circle', route: null, mode: 'panel', visible: false, children: [] },
]

describe('menu → routes mapping', () => {
  it('maps the API tree to sidebar nodes with organization-relative routes; parents carry none', () => {
    const nodes = toMenuNodes(tree)
    expect(nodes[0]).toMatchObject({ id: 'dashboard', title: 'Dashboard', route: '/', permission: null, visible: true })
    expect(nodes[1].route).toBe('/forms')
    expect(nodes[2]).toMatchObject({ route: null, mode: 'dropdown' })
    expect(nodes[2].children?.map((c) => [c.route, c.visible])).toEqual([['/roles', false], ['/users', true]])
    expect(nodes[3]).toMatchObject({ route: null, mode: 'panel', visible: false })
  })

  it('lists every leaf with its parent, skipping parents without leaves', () => {
    expect(allLeaves(tree).map((l) => [l.leaf.id, l.parent?.id])).toEqual([['dashboard', undefined], ['forms', undefined], ['roles', 'access'], ['users', 'access']])
  })

  it('finds a leaf by the first path segment; the Dashboard is the empty segment', () => {
    expect(findLeafBySegment(tree, '')?.leaf.id).toBe('dashboard')
    expect(findLeafBySegment(tree, 'users')?.parent?.title).toBe('Users and access')
    expect(findLeafBySegment(tree, 'nope')).toBeUndefined()
  })

  it('builds and reads organization paths', () => {
    expect(orgPath('acme', '/')).toBe('/acme')
    expect(orgPath('acme', '/forms')).toBe('/acme/forms')
    expect(orgPath('acme', 'forms')).toBe('/acme/forms')
    expect(relativePath('/acme', 'acme')).toBe('/')
    expect(relativePath('/acme/forms/7', 'acme')).toBe('/forms/7')
    expect(segmentOf('/acme', 'acme')).toBe('')
    expect(segmentOf('/acme/forms/7', 'acme')).toBe('forms')
    // a slug that is a prefix of another does not confuse the reading
    expect(relativePath('/acme-two/forms', 'acme')).toBe('/acme-two/forms')
  })
})

describe('permission → No access decision', () => {
  const can = (held: string[]) => (p: string) => held.includes(p)

  it('opens a leaf the user holds the permission for, and the Dashboard for everyone', () => {
    expect(accessFor(tree, 'forms', can(['Forms.list'])).kind).toBe('ok')
    expect(accessFor(tree, '', can([])).kind).toBe('ok')
  })

  it('denies a leaf without the permission, and a leaf the server marked hidden, and names the leaf for the page', () => {
    const denied = accessFor(tree, 'forms', can([]))
    expect(denied.kind).toBe('denied')
    expect(denied.kind === 'denied' && denied.found.leaf.permission).toBe('Forms.list')
    expect(accessFor(tree, 'roles', can(['Roles.list'])).kind).toBe('denied') // visible=false wins
  })

  it('an unknown segment is not found, never "no access"', () => {
    expect(accessFor(tree, 'unknown-page', can(['Forms.list'])).kind).toBe('unknown')
  })
})

describe('recent searches', () => {
  beforeEach(() => localStorage.clear())

  it('trims, moves a repeated term to the front and survives a damaged value', () => {
    expect(rememberSearch('  arusha ', ['mwanza', 'arusha'])).toEqual(['arusha', 'mwanza'])
    localStorage.setItem(RECENT_KEY, '{nope')
    expect(readRecent()).toEqual([])
    localStorage.setItem(RECENT_KEY, JSON.stringify(['a', 3, 'b']))
    expect(readRecent()).toEqual(['a', 'b'])
  })
})
