import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'

/*
 * The user guide (Help and guides). The articles are written in docs/help/articles/<lang>/*.md and built by tools/help/build.js into
 * api/resources/help/help.json, which GET /help serves: the list (no bodies), filtered by screen or a search, and one article
 * with its html. Pictures are referenced as "@help/shots/<file>" and fetched with the session (GET /help/shots/<file>),
 * like a media file. An article's link to another is "#/help/<id>" with data-help="<id>".
 */
export interface HelpSummary {
  id: string
  lang: string
  title: string
  module: string
  /** the heading it is listed under: "Your account", "Users" (the help tool fills it from the module when not set) */
  area?: string
  who: string
  screens: string[]
  related: string[]
  summary: string
}
export interface HelpArticleData extends HelpSummary {
  html: string
  text?: string
}

export async function fetchHelpList(lang: string, opts: { screen?: string; q?: string; signal?: AbortSignal } = {}): Promise<HelpSummary[]> {
  const query: Record<string, string> = { lang }
  if (opts.screen) query.screen = opts.screen
  if (opts.q?.trim()) query.q = opts.q.trim()
  const res = await api<{ data?: HelpSummary[] } | HelpSummary[]>('/help', { query, signal: opts.signal })
  return Array.isArray(res) ? res : (res.data ?? [])
}

export async function fetchHelpArticle(id: string, lang: string, signal?: AbortSignal): Promise<HelpArticleData> {
  return payload<HelpArticleData>(await api(`/help/${encodeURIComponent(id)}`, { query: { lang }, signal }))
}

/** Articles grouped by area, in the order the API gave them (the tool sorts by area, then order; Start here first). */
export function byArea<T extends { module: string; area?: string }>(list: T[]): { area: string; items: T[] }[] {
  const out: { area: string; items: T[] }[] = []
  for (const a of list) {
    const area = a.area || a.module
    const g = out.find((x) => x.area === area)
    if (g) g.items.push(a)
    else out.push({ area, items: [a] })
  }
  return out
}

/** The picture files an article's html names ("@help/shots/x.png" → "x.png"), each once. */
export function shotFiles(html: string): string[] {
  return [...new Set([...html.matchAll(/@help\/shots\/([\w-]+\.png)/g)].map((m) => m[1]))]
}

/** The html with each picture pointing at a loaded object URL (or nothing yet) and help links made into app links. */
export function articleHtml(html: string, urls: Record<string, string>, helpPath: (id: string) => string): string {
  return html
    .replace(/(src|srcset)="@help\/shots\/([\w-]+\.png)"/g, (_, attr: string, file: string) => (urls[file] ? `${attr}="${urls[file]}"` : `data-help-shot="${file}"`))
    .replace(/href="#\/help\/([\w-]+)"/g, (_, id: string) => `href="${helpPath(id)}"`)
}

const shotCache = new Map<string, Promise<string>>()
/** An object URL for one picture, fetched once per page load with the session token. */
export function loadShot(file: string): Promise<string> {
  let p = shotCache.get(file)
  if (!p) {
    p = api<Response>(`/help/shots/${encodeURIComponent(file)}`, { raw: true }).then(async (res) => {
      if (!res.ok) throw new Error(res.statusText)
      return URL.createObjectURL(await res.blob())
    })
    p.catch(() => shotCache.delete(file))
    shotCache.set(file, p)
  }
  return p
}
