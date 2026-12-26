import { has } from '@/app/backend'
import type { BackendCapabilities } from '@/app/backend'
import articles from './articles.json'

/*
 * Help and guides on the phone: the articles that have a section "On the phone", built into the app by
 * tools/help/build.js (articles.json, and the pictures in shots/), so Help opens with no signal and with no server. Each is
 * the article's first paragraph, its phone section and See also. A picture is named "@help/shots/<file>" in an article's
 * html; a link to another article is "#/help/<id>" with data-help="<id>".
 */
export interface PhoneHelp {
  id: string
  lang: string
  title: string
  module: string
  area: string
  who: string
  related: string[]
  summary: string
  html: string
  text: string
}

const ALL = articles as PhoneHelp[]
const pictures = import.meta.glob<string>('./shots/*.png', { eager: true, query: '?url', import: 'default' })

/** a module that needs a backend feature: without it its articles are left out, as its screens are */
const NEEDS: Record<string, keyof BackendCapabilities> = { Requests: 'approvals', ApprovalDelegations: 'approvals', RequestTypes: 'approvals', Notifications: 'notifications', Announcements: 'notifications' }
const shown = (a: PhoneHelp) => !NEEDS[a.module] || has(NEEDS[a.module])

/** The articles in a language, each in English when that language has none of it; Everything you can do first. */
export function helpArticles(lang: string, all: PhoneHelp[] = ALL): PhoneHelp[] {
  const english = all.filter((a) => a.lang === 'en' && shown(a))
  return english.map((a) => all.find((x) => x.lang === lang && x.id === a.id) ?? a)
}

export function helpArticle(id: string, lang: string, all: PhoneHelp[] = ALL): PhoneHelp | undefined {
  return helpArticles(lang, all).find((a) => a.id === id)
}

/**
 * A picture not taken yet: the figure's own words ("The picture for this step is coming.", in the article's language)
 * in its place, under the same theme class, so the legend stays and no broken picture shows.
 */
export function comingHtml(html: string, gone: (file: string) => boolean): string {
  return html.replace(/<figure class="help-shot" data-coming="([^"]*)">[\s\S]*?<\/figure>/g, (fig, words: string) =>
    fig.replace(/<picture class="(shot-\w+)">[\s\S]*?<\/picture>|<img class="(shot-\w+)"[^>]*>/g, (pic, a?: string, b?: string) =>
      [...pic.matchAll(/@help\/shots\/([\w-]+\.png)/g)].some((m) => gone(m[1])) ? `<p class="help-coming ${a ?? b}">${words}</p>` : pic,
    ),
  )
}

/**
 * The html as the phone shows it: its pictures from the app (the words in the place of one not taken yet), its links
 * to articles it has, lines of what it lacks gone.
 */
export function helpHtml(a: PhoneHelp, lang: string, all: PhoneHelp[] = ALL, pics: Record<string, string> = pictures): string {
  const here = new Set(helpArticles(lang, all).map((x) => x.id))
  return comingHtml(a.html, (file) => !pics[`./shots/${file}`])
    .replace(/<li data-module="[^"]*"><a href="#\/help\/([\w-]+)"[^>]*>.*?<\/li>/g, (line, id: string) => (here.has(id) ? line : ''))
    .replace(/<h3>[^<]*<\/h3>\s*<ul><\/ul>/g, '')
    .replace(/(src|srcset)="@help\/shots\/([\w-]+\.png)"/g, (_, attr: string, file: string) => `${attr}="${pics[`./shots/${file}`] ?? ''}"`)
}

/** See also: the related articles the phone has. */
export const helpRelated = (a: PhoneHelp, lang: string, all: PhoneHelp[] = ALL) => a.related.map((id) => helpArticle(id, lang, all)).filter((x): x is PhoneHelp => !!x)
