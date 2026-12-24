import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'
import { i18n } from '@/app/i18n'
import { RequestRows } from '@/components/app/approvals'
import { approvalsApi } from '@/modules/approvals/pages/approvals'

afterEach(() => vi.unstubAllGlobals())

it('an approver reads every record of a request about many, page by page, as the server answers them', async () => {
  const all = Array.from({ length: 64 }, (_, i) => ({ label: `Task ${i + 1}`, note: null }))
  const fetched = vi.fn(async (url: string | URL | Request) => {
    const page = Number(new URL(String(url), 'http://x').searchParams.get('page'))
    return new Response(JSON.stringify({ status: true, data: all.slice((page - 1) * 50, page * 50) }), { status: 200, headers: { 'Content-Type': 'application/json' } })
  })
  vi.stubGlobal('fetch', fetched)
  const w = mount(RequestRows, { props: { rows: { count: 64, first: all.slice(0, 5) }, load: (n: number) => approvalsApi.rows('r1', n) }, global: { plugins: [i18n] } })
  expect(w.findAll('li').length).toBe(5)
  await w.get('button').trigger('click')
  await flushPromises()
  expect(w.findAll('li').length).toBe(50)
  await w.get('button').trigger('click')
  await flushPromises()
  expect([w.findAll('li').length, w.findAll('li').at(-1)!.text(), w.find('button').exists()]).toEqual([64, 'Task 64', false])
})
