<script setup lang="ts">
import { HelpArticle, HowDoI, type HelpArticleData, type HelpSummary } from '@/components/app/help'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { orgPath } from '@/app/lib/menus'
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'

/*
 * Help · How do I…: the real HowDoI button (top bar) and HelpArticle (one article with a marked picture, its legend
 * and See also). Faked: GET /help, by an in-memory list passed as HowDoI's `fetchList` (articles filtered by screen,
 * after a short wait); the pictures, drawn here as SVG in both themes where tools/help/build.js would put
 * "@help/shots/…" files (the article fetches nothing then). Choosing a guide or a See also link opens it below.
 */
const slug = String(useRoute().params.org ?? 'kilima')
const helpPath = (id: string) => orgPath(slug, `/help/${id}`)

// One screen of the Users list with markers 1 and 2, as the help build draws it, in light or dark.
function shot(dark: boolean): string {
  const [bg, card, line, text, muted] = dark ? ['#0b0f17', '#151b26', '#2a3342', '#e5e7eb', '#94a3b8'] : ['#f4f5f7', '#ffffff', '#e5e7eb', '#111827', '#6b7280']
  const rows = [['Amina Juma', 'Arusha Branch', 'Owner'], ['Omari Mwinyi', 'Arusha Branch', 'Admin'], ['Rehema Mrema', 'Moshi Branch', 'Viewer']]
  const mark = (x: number, y: number, n: number) => `<circle cx="${x}" cy="${y}" r="11" fill="#ea580c" stroke="#fff" stroke-width="2"/><text x="${x}" y="${y + 4}" font-size="11" font-weight="700" fill="#fff" text-anchor="middle">${n}</text>`
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 230" font-family="system-ui,sans-serif">
<rect width="640" height="230" fill="${bg}"/><text x="24" y="36" font-size="18" font-weight="600" fill="${text}">Users</text>
<rect x="24" y="52" width="250" height="30" rx="6" fill="${card}" stroke="${line}"/><text x="36" y="72" font-size="12" fill="${muted}">Search users</text>
<rect x="284" y="52" width="70" height="30" rx="6" fill="${card}" stroke="${line}"/><text x="300" y="72" font-size="12" fill="${text}">Filters</text>
<rect x="536" y="52" width="80" height="30" rx="6" fill="${card}" stroke="${line}"/><text x="556" y="72" font-size="12" fill="${text}">Export</text>
<rect x="24" y="94" width="592" height="122" rx="8" fill="${card}" stroke="${line}"/>
${rows.map(([n, b, r], i) => `<text x="40" y="${124 + i * 34}" font-size="13" fill="${text}">${n}</text><text x="260" y="${124 + i * 34}" font-size="13" fill="${muted}">${b}</text><text x="470" y="${124 + i * 34}" font-size="13" fill="${muted}">${r}</text>`).join('')}
${mark(354, 52, 1)}${mark(616, 52, 2)}</svg>`
  return `data:image/svg+xml,${encodeURIComponent(svg)}`
}
const figure = (alt: string, legend: string[]) =>
  `<figure class="help-shot">${[false, true].map((d) => `<picture class="shot-${d ? 'dark' : 'light'}"><img src="${shot(d)}" alt="${alt}"></picture>`).join('')}<ol class="help-marks">${legend.map((l, i) => `<li><span class="mk">${i + 1}</span><span>${l}</span></li>`).join('')}</ol></figure>`

const base = { lang: 'en', module: 'Lists', who: 'Anyone who can open the list' }
const ARTICLES: HelpArticleData[] = [
  {
    ...base, id: 'export-a-list', module: 'Exports', who: 'Users allowed to export that list', screens: ['users', 'locations'], related: ['find-records-in-a-list'],
    title: 'Export a list to Excel, CSV or PDF', summary: "A list's Export gives you its rows as a file; a report's export is made in the background.",
    html: `<p>A list's <strong>Export</strong> gives you the rows you see as a file.</p>${figure('The Users list with markers 1 to 2', ['Filters: choose the rows first', 'Export: the rows as a file'])}
<h2>Start the export</h2><ol><li>Filter the list <span class="mk">1</span> (see <a href="#/help/find-records-in-a-list" data-help="find-records-in-a-list">Find what you need in a list</a>).</li><li>Tap <strong>Export</strong> <span class="mk">2</span>.</li></ol>
<p class="note">A report's export runs in the background: you get a notification when it is ready.</p>`,
  },
  {
    ...base, id: 'find-records-in-a-list', screens: ['users', 'locations', 'reports'], related: ['export-a-list'],
    title: 'Find what you need in a list', summary: 'Search, quick tabs, filters and sorting work the same way on every list.',
    html: `<p>Type in <strong>Search</strong> to find a name, for example <code>Amina</code>. <strong>Filters</strong> narrows the rows, say to Arusha Branch; the chips above the list show what is on.</p>
<h2>Sort</h2><p>Tap a column's header to sort by it; tap again to reverse.</p>`,
  },
  {
    ...base, id: 'act-on-many-rows', screens: ['users'], related: ['find-records-in-a-list'], who: 'Users allowed to do that action on those records',
    title: 'Act on many rows at once', summary: 'Tick several rows, or everything your filters match, and act on them together.',
    html: '<p>Tick the rows, then choose the action in the bar that appears. Rows you may not change are skipped, with why.</p>',
  },
]
const SCREENS: Array<[string, string]> = [['users', 'Users'], ['locations', 'Locations'], ['dashboard', 'Dashboard (no guides)']]

const screen = ref('users')
const fetchList = (lang: string, opts: { screen?: string } = {}) =>
  new Promise<HelpSummary[]>((r) => setTimeout(() => r(ARTICLES.filter((a) => a.lang === lang && (!opts.screen || a.screens.includes(opts.screen))).map((a) => ({ ...a, html: undefined }))), 300))

const current = ref('export-a-list')
const article = computed(() => ARTICLES.find((a) => a.id === current.value)!)
const related = computed(() => article.value.related.map((id) => ARTICLES.find((a) => a.id === id)).filter((a) => !!a).map((a) => ({ id: a.id, title: a.title })))
</script>

<template>
  <div class="grid gap-3">
    <div class="flex flex-wrap items-center gap-2 rounded-lg border bg-background px-3 py-1.5 text-sm">
      <span class="text-muted-foreground">Top bar on the screen</span>
      <Button v-for="[id, label] in SCREENS" :key="id" size="sm" :variant="screen === id ? 'secondary' : 'ghost'" @click="screen = id">{{ label }}</Button>
      <span class="ml-auto"><HowDoI :route="screen" lang="en" :fetch-list="fetchList" @open="current = $event" @all="toast('Opens Help and guides (demo)', orgPath(slug, '/help'), 'LifeBuoy')" /></span>
    </div>
    <div class="rounded-xl border bg-card"><HelpArticle :article="article" :related="related" :help-path="helpPath" @open="current = $event" /></div>
  </div>
</template>
