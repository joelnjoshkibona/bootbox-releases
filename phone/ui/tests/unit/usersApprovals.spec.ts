import { describe, expect, it } from 'vitest'
import type { Delegation, DelegationState } from '@/modules/approvals/pages/approvals'
import { delegationWord, splitDelegations, stepOf } from '@/modules/approvals/screens/delegationBits'
import { agoText } from '@/modules/approvals/screens/waitingItems'
import { activityLine, cannotRemove, userPlaces } from '@/modules/users/screens/userBits'

/*
 * Users and approvals on the phone: who may be removed from the organization, how a delegation reads and where it goes on
 * the Delegations page, and where a request is.
 */
const t = (k: string, p?: Record<string, unknown>) => (p ? `${k} ${JSON.stringify(p)}` : k)
const AMINA = { uuid: 'u-amina', name: 'Amina Juma' }
const OMARI = { uuid: 'u-omari', name: 'Omari Mwinyi' }
const REHEMA = { uuid: 'u-rehema', name: 'Rehema Mrema' }
const deleg = (uuid: string, from: typeof AMINA, to: typeof AMINA, state: DelegationState): Delegation => ({ uuid, from, to, types: [], starts: '2026-12-24', ends: '2027-01-02', reason: null, state, can_end: state !== 'expired' && state !== 'declined', can_answer: state === 'requested' })

describe('removing a user from the organization', () => {
  it('is never offered for the Owner or for yourself, and is for anyone else', () => {
    expect(cannotRemove({ uuid: AMINA.uuid, main_role: { key: 'owner', label: 'Owner' } }, OMARI.uuid)).toBe('owner')
    expect(cannotRemove({ uuid: OMARI.uuid, main_role: { key: 'admin', label: 'Admin' } }, OMARI.uuid)).toBe('self')
    expect(cannotRemove({ uuid: REHEMA.uuid, main_role: { key: 'viewer', label: 'Viewer' } }, OMARI.uuid)).toBeNull()
    // the Owner looking at themselves: the Owner's line wins (it is the stronger reason)
    expect(cannotRemove({ uuid: AMINA.uuid, main_role: { key: 'owner', label: 'Owner' } }, AMINA.uuid)).toBe('owner')
  })
})

describe("a user's page", () => {
  it('lists their locations from either answer shape, the primary one first', () => {
    const rows = [
      { is_primary: false, role: { name: 'Viewer' }, location: { uuid: 'l2', name: 'Arusha Branch' } },
      { is_primary: true, role: { name: 'Admin' }, location: { uuid: 'l1', name: 'Head Office' } },
      { is_primary: false, role: null, location: null }, // a location out of this organization: left out
    ]
    const want = [{ uuid: 'l1', name: 'Head Office', role: 'Admin', primary: true }, { uuid: 'l2', name: 'Arusha Branch', role: 'Viewer', primary: false }]
    expect(userPlaces(rows)).toEqual(want)
    expect(userPlaces({ data: rows })).toEqual(want)
    expect(userPlaces(null)).toEqual([])
  })

  it('says what changed in their record in words', () => {
    expect(activityLine({ id: 1, action: 'update', created_at: '', changed_fields_summary: ['email', 'status_id'] }, t).text).toBe('phone.usersAndApprovals.activity.changed {"fields":"email, status"}')
    // the API's names for the fields, as the form says them in the reader's language, win over the columns
    expect(activityLine({ id: 4, action: 'update', created_at: '', changed_fields_summary: ['email', 'status_id'], changed_fields_labels: ['Barua pepe', 'Hali'] }, t).text).toBe('phone.usersAndApprovals.activity.changed {"fields":"Barua pepe, Hali"}')
    expect(activityLine({ id: 2, action: 'create', created_at: '' }, t)).toEqual({ icon: 'CirclePlus', text: 'phone.usersAndApprovals.activity.create' })
    expect(activityLine({ id: 3, action: 'import', created_at: '' }, t)).toEqual({ icon: 'History', text: 'import' })
  })
})

describe('delegations', () => {
  it('read as Asked, Accepted, Declined or Ended', () => {
    expect((['requested', 'active', 'upcoming', 'declined', 'expired'] as DelegationState[]).map(delegationWord)).toEqual(['asked', 'accepted', 'accepted', 'declined', 'ended'])
  })

  it('split into those asked of you and your own, your ended ones from the list when you may list them', () => {
    const asked = deleg('d1', AMINA, OMARI, 'requested')
    const mineOpen = deleg('d2', OMARI, REHEMA, 'active')
    const mineEnded = deleg('d3', OMARI, REHEMA, 'expired')
    const others = deleg('d4', AMINA, REHEMA, 'active') // an Admin's list shows everyone's: not on Omari's page
    expect(splitDelegations([asked, mineOpen], OMARI.uuid, null)).toEqual({ ofMe: [asked], mine: [mineOpen] })
    expect(splitDelegations([asked, mineOpen], OMARI.uuid, [mineOpen, mineEnded, others])).toEqual({ ofMe: [asked], mine: [mineOpen, mineEnded] })
  })
})

describe('following a request', () => {
  it('is at the first step not done, and at the last once all are done', () => {
    expect(stepOf(['done', 'current', 'waiting'])).toEqual({ n: 2, of: 3 })
    expect(stepOf(['current'])).toEqual({ n: 1, of: 1 })
    expect(stepOf(['done', 'done'])).toEqual({ n: 2, of: 2 })
    expect(stepOf(['done', 'canceled'])).toEqual({ n: 2, of: 2 })
  })

  it('says how long ago it was asked', () => {
    const now = Date.parse('2026-12-22T12:00:00Z')
    expect(agoText('2026-12-22T11:59:30Z', t, now)).toBe('approvals.ago.justNow')
    expect(agoText('2026-12-22T11:00:00Z', t, now)).toBe('approvals.ago.hours {"n":1}')
    expect(agoText('2026-12-20T12:00:00Z', t, now)).toBe('approvals.ago.days {"n":2}')
  })
})
