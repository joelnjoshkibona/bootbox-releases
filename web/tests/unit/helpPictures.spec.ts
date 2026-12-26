import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '@/app/i18n'
import HelpArticle from '@/components/app/help/HelpArticle.vue'
import type { HelpArticleData } from '@/components/app/help'

/*
 * A help picture not taken yet: pictures are retaken in their own pull request, after the feature that changed the screen,
 * so an article can name a picture the server does not have. The reader sees "The picture for this step is coming." in
 * its place, never a broken picture, and the legend under it; the pictures the server has show as always.
 */
const server = vi.hoisted(() => ({ has: new Set<string>() }))
vi.mock('@/app/lib/api', () => ({
  api: vi.fn(async (url: string) => {
    const file = decodeURIComponent(url.split('/').pop()!)
    return server.has.has(file) ? { ok: true, blob: async () => new Blob(['png']) } : { ok: false, statusText: 'Not Found' }
  }),
}))

/** An article as the help builder writes it (written out here: the web part is also used without the API beside it). */
const picture = (theme: string) => `<picture class="shot-${theme}"><source media="(max-width: 640px)" srcset="@help/shots/send-an-announcement-1__phone-${theme}.png"><img src="@help/shots/send-an-announcement-1__desktop-${theme}.png" alt="Send an announcement: the screen with markers 1 to 1" loading="lazy"></picture>`
const built: HelpArticleData = {
  id: 'send-an-announcement',
  lang: 'en',
  title: 'Send an announcement',
  module: 'Announcements',
  area: 'Announcements',
  who: 'Owners and admins',
  screens: ['notifications'],
  related: [],
  summary: 'Tell everyone in the organization something.',
  html: `<figure class="help-shot" data-coming="The picture for this step is coming.">${picture('light')}${picture('dark')}<ol class="help-marks"><li><span class="mk">1</span><span>Write a new announcement</span></li></ol></figure>`,
}
const files = [...built.html.matchAll(/@help\/shots\/([\w-]+\.png)/g)].map((m) => m[1])

beforeEach(() => {
  let n = 0
  vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => `blob:help-${++n}`), revokeObjectURL: vi.fn() }))
})

async function read(article: HelpArticleData) {
  const w = mount(HelpArticle, { props: { article, helpPath: (id: string) => `/demo/help/${id}` }, global: { plugins: [i18n] } })
  await flushPromises()
  return w
}

describe('a help article whose pictures are not all taken yet', () => {
  it('shows the words in the place of a missing picture, keeps the legend, and shows the pictures that are there', async () => {
    server.has = new Set(files.filter((f) => f.includes('-light')))
    const w = await read(built)
    const figure = w.find('.help-shot')
    expect(figure.find('picture.shot-light img').attributes('src')).toMatch(/^blob:help-/)
    expect(figure.find('picture.shot-dark').exists()).toBe(false)
    expect(figure.find('.help-coming.shot-dark').text()).toBe('The picture for this step is coming.')
    expect(figure.find('.help-marks li').exists()).toBe(true)
    w.unmount()
  })

  it('shows only the words when none of its pictures is taken yet', async () => {
    server.has = new Set()
    const w = await read({ ...built, id: 'not-taken', html: built.html.replace(/@help\/shots\/([\w-]+)\.png/g, '@help/shots/not-taken-$1.png') })
    expect(w.findAll('.help-shot img')).toHaveLength(0)
    expect(w.findAll('.help-coming').length).toBeGreaterThan(0)
    expect(w.findAll('.help-coming').every((p) => p.text() === 'The picture for this step is coming.')).toBe(true)
    w.unmount()
  })
})
