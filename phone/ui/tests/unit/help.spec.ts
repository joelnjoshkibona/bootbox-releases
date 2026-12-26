import { afterEach, describe, expect, it } from 'vitest'
import { defineBackend, setBackend } from '@/app/backend'
import { helpArticle, helpArticles, helpHtml, helpRelated, type PhoneHelp } from '@/app/help'

const art = (id: string, module: string, extra: Partial<PhoneHelp> = {}): PhoneHelp => ({ id, lang: 'en', title: id, module, area: module, who: 'Everyone', related: [], summary: '', html: '<p>x</p>', text: 'x', ...extra })
const ALL: PhoneHelp[] = [
  art('everything-you-can-do', 'Start here', {
    html: '<p>Every guide.</p>\n<h3>Requests</h3>\n<ul><li data-module="Requests"><a href="#/help/approve" data-help="approve">Approve</a>: yes.</li></ul>\n<h3>Users</h3>\n<ul><li data-module="Users"><a href="#/help/invite" data-help="invite">Invite</a>: one.</li></ul>',
  }),
  art('approve', 'Requests', { related: ['invite'] }),
  art('invite', 'Users', { related: ['approve'], html: '<figure class="help-shot"><img class="shot-light" src="@help/shots/invite-1__app-light.png"></figure>' }),
  art('invite', 'Users', { lang: 'sw', title: 'Alika' }),
]

afterEach(() => void setBackend(null))

describe('help on the phone', () => {
  it('shows a guide in the phone\'s language, else in English, with its pictures from the app', () => {
    expect(helpArticles('sw', ALL).map((a) => a.title)).toEqual(['everything-you-can-do', 'approve', 'Alika'])
    expect(helpArticle('approve', 'sw', ALL)?.lang).toBe('en')
    expect(helpHtml(helpArticle('invite', 'en', ALL)!, 'en', ALL, { './shots/invite-1__app-light.png': '/assets/invite-1.png' })).toContain('src="/assets/invite-1.png"')
  })

  it('shows "The picture for this step is coming." where a picture is not taken yet, with the legend, never a broken picture', () => {
    const fig = (f: string) => `<figure class="help-shot" data-coming="Picha ya hatua hii inakuja."><img class="shot-light" src="@help/shots/${f}-light.png" alt="x"><img class="shot-dark" src="@help/shots/${f}-dark.png" alt="x"><ol class="help-marks"><li>Who</li></ol></figure>`
    const a = art('away', 'ApprovalDelegations', { lang: 'sw', html: fig('sw-away-1__app') })
    const html = helpHtml(a, 'sw', [art('away', 'ApprovalDelegations'), a], { './shots/sw-away-1__app-light.png': '/assets/away-light.png' })
    expect(html).toContain('src="/assets/away-light.png"')
    expect(html).toContain('<p class="help-coming shot-dark">Picha ya hatua hii inakuja.</p>')
    expect(html).not.toContain('src=""')
    expect(html).toContain('<ol class="help-marks">')
  })

  it('leaves out the guides of what this app has not got, in the list, in Everything you can do and in See also', () => {
    setBackend(defineBackend({ capabilities: { approvals: false } }))
    expect(helpArticles('en', ALL).map((a) => a.id)).toEqual(['everything-you-can-do', 'invite'])
    const all = helpHtml(helpArticle('everything-you-can-do', 'en', ALL)!, 'en', ALL)
    expect([all.includes('Approve'), all.includes('<h3>Requests</h3>'), all.includes('Invite')]).toEqual([false, false, true])
    expect(helpRelated(helpArticle('invite', 'en', ALL)!, 'en', ALL)).toEqual([])
  })
})

describe('a request that waits (found while writing the phone\'s help)', () => {
  it('opens its record when the phone has a page for it, else the request itself, never "Not in the app yet"', async () => {
    const { waitingItems } = await import('@/modules/approvals/screens/waitingItems')
    const row = (uuid: string, path: string | null) => ({ uuid, created_at: '2026-12-22T08:00:00Z', note: null, type: { icon: 'Stamp', name: 'Change a user\'s main role' }, subject: { kind: 'Users', label: 'Rehema Mrema', path } }) as never
    const pages = new Set(['/quotes/q1'])
    const items = waitingItems([row('r1', 'users/u1'), row('r2', 'quotes/q1'), row('r3', null)], false, (p) => pages.has(p))
    expect(items.map((i) => i.to)).toEqual(['/approvals/r1', '/quotes/q1', '/approvals/r3'])
  })
})
