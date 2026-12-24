import { describe, expect, it } from 'vitest'
import { bodyOf, changes, deleteVerdict, formOf, inTreeOrder, insideOptions, missing, STATUS_ACTIVE, STATUS_INACTIVE, type LocationView, type TreeRow } from '@/modules/locations/screens/locations'
import { channelWords, rulesOn, statusForm, statusPatch, type Rule } from '@/modules/settings/screens/organization'
import type { WorkflowStatus } from '@/app/lib/workflowStatuses'

/* The organization on the phone: the locations' tree and form, the notification rules and the statuses' sheet. */
const row = (id: number, name: string, parent: number | null, code = `C-${id}`): TreeRow => ({ id, uuid: `u-${id}`, parent_id: parent, name, code, location_type_id: parent ? 7 : 1, type: parent ? 'BRANCH' : 'ORGANIZATION', type_code: parent ? 'BR' : 'ORG', status_id: 1, status: 'active', is_root: parent === null, users_count: 0 })
const tree = [row(3, 'Mwanza Branch', 1), row(1, 'Kilima Retail', null, 'KR'), row(4, 'Arusha Store', 2), row(2, 'Arusha Branch', 1, 'KR-01')]
const view = (over: Partial<LocationView> = {}): LocationView => ({ id: 2, uuid: 'u-2', name: 'Arusha Branch', code: 'KR-01', is_root: false, parent_id: 1, location_type_id: 7, status_id: STATUS_ACTIVE, phone: null, address: 'Sokoine Road', location_type: { id: 7, label: 'Branch', code: 'BR' }, parent: { id: 1, label: 'Kilima Retail' }, status: { id: 1, label: 'Active', key: 'active' }, subtree_ids: [2, 4], children: [], counts: { users_here: 1, children: 1 }, ...over })

describe('the list of locations', () => {
  it('starts with the organization, and each location follows the one it sits in, by name', () => {
    expect(inTreeOrder(tree).map((p) => `${'  '.repeat(p.depth)}${p.row.name}`)).toEqual(['Kilima Retail', '  Arusha Branch', '    Arusha Store', '  Mwanza Branch'])
  })
  it('a user who reaches only a branch sees it at the top', () => {
    expect(inTreeOrder(tree.filter((r) => r.id !== 1)).map((p) => [p.row.name, p.depth])).toEqual([['Arusha Branch', 0], ['Arusha Store', 1], ['Mwanza Branch', 0]])
  })
  it('a search finds by name or code, flat', () => {
    expect(inTreeOrder(tree, 'arusha').map((p) => [p.row.name, p.depth])).toEqual([['Arusha Branch', 0], ['Arusha Store', 0]])
    expect(inTreeOrder(tree, 'kr-01').map((p) => p.row.name)).toEqual(['Arusha Branch'])
  })
  it('a location never goes inside itself or a location inside it', () => {
    expect(insideOptions(tree, view()).map((r) => r.name)).toEqual(['Mwanza Branch', 'Kilima Retail'])
  })
})

describe('the location form', () => {
  it('a new location is active, under the parent chosen, and is checked before it is sent', () => {
    const f = { name: ' Moshi Kiosk ', code: 'KR-05', type: 7, parent: 2, status: STATUS_INACTIVE, phone: '', address: '' }
    expect(bodyOf(f, null)).toEqual({ name: 'Moshi Kiosk', code: 'KR-05', location_type_id: 7, status_id: STATUS_ACTIVE, parent_id: 2, phone: null, address: null })
    expect(missing({ ...f, name: ' ', parent: null }, false)).toEqual({ name: true, parent: true })
  })
  it('the organization keeps its type and status and sits inside nothing', () => {
    const root = view({ id: 1, is_root: true, parent_id: null, location_type_id: 1, parent: null })
    const body = bodyOf({ ...formOf(root), name: 'Kilima Retail Ltd', type: 7, status: STATUS_INACTIVE }, root)
    expect(body).toMatchObject({ name: 'Kilima Retail Ltd', location_type_id: 1, status_id: STATUS_ACTIVE })
    expect(body).not.toHaveProperty('parent_id')
    expect(missing({ ...formOf(root), type: null, parent: null }, true)).toEqual({})
  })
  it('a form that changes nothing sends nothing', () => {
    expect(changes(formOf(view()), view())).toBe(false)
    expect(changes({ ...formOf(view()), status: STATUS_INACTIVE }, view())).toBe(true)
  })
})

describe('deleting a location', () => {
  it('is refused in the server’s words while locations are inside it; assigned users only go with it', () => {
    const verdict = deleteVerdict({ can_delete: false, relationships: [{ name: 'child_locations', message: '1 location under it. Delete or move them first.', blocking: true }, { name: 'user_locations', message: '2 users assigned here (assignments are removed).', blocking: false }] })
    expect(verdict).toEqual({ blocked: ['1 location under it. Delete or move them first.'], goes: ['2 users assigned here (assignments are removed).'] })
    expect(deleteVerdict({ can_delete: true, relationships: [{ name: 'user_locations', message: '2 users assigned here.', blocking: false }] }).blocked).toEqual([])
  })
})

describe('notification rules', () => {
  const rule = (over: Partial<Rule>): Rule => ({ key: 'k', label: 'L', description: null, module: null, channels: [], followers: [], always_on: false, on: true, ...over })
  it('counts the rules that may be switched; sign-in messages are always on and not counted', () => {
    expect(rulesOn([rule({ on: true }), rule({ on: false }), rule({ always_on: true })])).toEqual({ on: 1, of: 2 })
  })
  it('says how a rule goes out: in the app always, then its channels', () => {
    const t = (k: string) => ({ 'notifications.channels.in_app': 'In-app', 'notifications.channels.email': 'Email', 'notifications.channels.push': 'Push' })[k] ?? k
    expect(channelWords(rule({ channels: ['inapp', 'push', 'email'] }), t)).toBe('In-app, Email, Push')
  })
})

describe('a status', () => {
  const s: WorkflowStatus = { id: 4, code: 'paid', label: 'Paid', labels: { sw: 'Imelipwa' }, tone: 'ok', sort_order: 1, is_terminal: true }
  it('sends only what changed, and its code never', () => {
    expect(statusPatch(s, { ...statusForm(s, ['sw']), label: 'Settled ' }, ['sw'])).toEqual({ label: 'Settled' })
    expect(statusPatch(s, { ...statusForm(s, ['sw']), tone: 'live', labels: { sw: '' } }, ['sw'])).toEqual({ tone: 'live', labels: { sw: '' } })
    expect(statusPatch(s, statusForm(s, ['sw']), ['sw'])).toBeNull()
  })
  it('keeps its name: an empty one is never sent', () => {
    expect(statusPatch(s, { ...statusForm(s, ['sw']), label: '  ' }, ['sw'])).toBeNull()
  })
})
