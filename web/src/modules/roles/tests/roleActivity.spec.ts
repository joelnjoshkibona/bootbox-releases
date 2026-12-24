import { afterEach, describe, expect, it, vi } from 'vitest'
import * as lib from '@/app/lib/api'
import { roleActivityFetcher } from '@/modules/roles/pages/roleActivity'

// History tab: one permission save is one entry and reads as one sentence.
const t = (key: string, p: Record<string, unknown> = {}) => `${key}${Object.keys(p).length ? ' ' + JSON.stringify(p) : ''}`
const fetcher = roleActivityFetcher(t, () => 'en', () => 'Zone manager')

function respond(data: unknown[], hasMore = false) {
  vi.spyOn(lib, 'api').mockResolvedValue({ data, pagination: { has_more: hasMore } })
}
afterEach(() => vi.restoreAllMocks())

describe('roleActivityFetcher', () => {
  it('says what a save added and removed, with the count as detail', async () => {
    respond([{ id: 1, action: 'update', user: { name: 'Amina Juma' }, created_at: '2026-10-06T08:00:00Z', permissions: { added: ['A.list', 'B.list'], removed: ['C.list'] } }])
    const page = await fetcher('/roles/x/activity', 1, 6, new AbortController().signal)
    expect(page.entries[0]).toMatchObject({ icon: 'KeyRound', who: 'Amina Juma' })
    expect(page.entries[0].what).toContain('roles.history.both')
    expect(page.entries[0].detail).toContain('"n":3')
  })
})
