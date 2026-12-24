<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Tabs } from '@/components/ui/tabs'
import { useTheme } from '@/app/composables/useTheme'
import { ACCENTS, DEMO_FILES, DS_BP, DS_COMPONENTS, DS_ICON, DS_MOTION, DS_RADIUS, DS_SHADOW, DS_SPACE, DS_TOKENS, DS_TYPE, DS_Z } from '@/modules/design/pages/designData'
import MotionLab from '@/modules/design/pages/demos/MotionLab.vue'
import { computed, defineAsyncComponent, nextTick, onMounted, reactive, watch, type Component } from 'vue'

/*
 * The Design system page (dev builds only): tokens, type, components with live demos, layout
 * rules, and links to the kit's frontend rules and component contracts. Ported from the prototype's DesignPage (parts_shell.js); it is
 * the living parity check. Its prose is a developer reference and
 * stays English-only.
 */
// The kit owns the frontend rules and the component contracts; Bootbox keeps no copy and links to them at the commit
// its kit.json pins. A product whose repository has no kit.json beside the web app links to the kit's main branch.
const KIT_JSON = Object.values(import.meta.glob<{ kit: string; kit_commit: string }>('../../../../../kit.json', { import: 'default', eager: true }))[0]
const KIT = `https://github.com/${KIT_JSON?.kit ?? 'joelnjoshkibona/platform-shell-kit'}/blob/${KIT_JSON?.kit_commit ?? 'main'}/docs`
const KIT_DOCS = [
  { file: 'FRONTEND_RULES.md', title: 'Frontend rules', text: 'Locked rules, layout, lists, forms, dialogs, state and loading, the backend contract.' },
  { file: 'COMPONENTS.md', title: 'Component library', text: 'Every component: props, emits, slots, and what to do and not do with it.' },
]

const { isDark, toggle } = useTheme()
const D = reactive({ tab: 'foundations', q: '', tag: 'All', play: {} as Record<string, boolean>, vals: {} as Record<string, string> })

function readTokens() {
  const cs = getComputedStyle(document.documentElement)
  DS_TOKENS.forEach((t) => (D.vals[t.name] = cs.getPropertyValue(`--${t.name}`).trim()))
}
onMounted(readTokens)
watch(isDark, () => nextTick(readTokens))

const tags = ['All', ...new Set(DS_COMPONENTS.map((c) => c.tag))]
const comps = computed(() => DS_COMPONENTS.filter((c) => (D.tag === 'All' || c.tag === D.tag) && (!D.q || `${c.name}${c.ui}${c.used}`.toLowerCase().includes(D.q.toLowerCase()))))

// One demo SFC per library entry (./demos/<Name>Demo.vue), loaded on demand.
const demoModules = import.meta.glob<Component>('./demos/*Demo.vue', { import: 'default' })
const demos: Record<string, Component | undefined> = Object.fromEntries(
  Object.entries(DEMO_FILES).map(([name, file]) => {
    const load = demoModules[`./demos/${file}Demo.vue`]
    return [name, load ? defineAsyncComponent(load) : undefined]
  }),
)
const onToast = (title: string) => toast(title, '', 'MousePointerClick')

function play(k: string) {
  D.play[k] = false
  requestAnimationFrame(() => requestAnimationFrame(() => (D.play[k] = true)))
}

function hslToHex(v?: string) {
  const m = (v || '').match(/([\d.]+)\s+([\d.]+)%\s+([\d.]+)%/)
  if (!m) return ''
  const h = +m[1]
  const s = +m[2] / 100
  const l = +m[3] / 100
  const k = (n: number) => (n + h / 30) % 12
  const a = s * Math.min(l, 1 - l)
  const f = (n: number) => l - a * Math.max(-1, Math.min(k(n) - 3, Math.min(9 - k(n), 1)))
  return `#${[f(0), f(8), f(4)].map((x) => Math.round(x * 255).toString(16).padStart(2, '0')).join('')}`
}
</script>

<template>
  <div class="mx-auto grid max-w-[1120px] grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div><h2 class="text-xl font-semibold tracking-tight">Design system</h2><p class="text-sm text-muted-foreground">Tokens, type, spacing and components behind every screen. Values match shadcn-vue + Tailwind.</p></div>
      <div class="flex items-center gap-2 rounded-md border bg-card px-3 py-1.5 text-xs text-muted-foreground"><Icon :name="isDark ? 'Moon' : 'Sun'" :size="13" />Showing {{ isDark ? 'dark' : 'light' }} theme values<Button variant="ghost" size="sm" class="h-7" @click="toggle">Switch</Button></div>
    </div>
    <div class="-mx-1 overflow-x-auto px-1"><Tabs v-model="D.tab" :items="[{value:'foundations',label:'Foundations'},{value:'components',label:'Components',count:comps.length},{value:'motion',label:'Motion'},{value:'layout',label:'Layout rules'},{value:'rules',label:'Rules'}]" /></div>

    <!-- FOUNDATIONS -->
    <template v-if="D.tab==='foundations'">
      <section class="kpi rounded-xl border bg-card p-4 shadow-sm sm:p-5">
        <h3 class="font-semibold">Color tokens</h3><p class="text-sm text-muted-foreground">HSL CSS variables. Light and dark are separate steps of the same palette.</p>
        <div class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
          <div v-for="t in DS_TOKENS" :key="t.name" class="flex items-center gap-3 rounded-lg border p-2">
            <span class="h-10 w-10 shrink-0 rounded-md border" :style="{ background: 'hsl(var(--' + t.name + '))' }"></span>
            <div class="min-w-0"><p class="truncate font-mono text-xs font-medium">--{{ t.name }}</p><p class="truncate font-mono text-[11px] text-muted-foreground">{{ D.vals[t.name] }} · {{ hslToHex(D.vals[t.name]) }}</p><p class="truncate text-[11px] text-muted-foreground">{{ t.use }}</p></div>
          </div>
        </div>
        <div class="mt-5 grid gap-4 md:grid-cols-2">
          <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Form accents (per form, respondent view)</p>
            <div class="mt-2 flex flex-wrap gap-2"><div v-for="(a, k) in ACCENTS" :key="k" class="form-theme flex items-center gap-2 rounded-lg border p-1.5 pr-3 text-xs" :style="{ '--fa-l': a.l, '--fa-d': a.d }"><span class="h-7 w-7 rounded-md bg-fa"></span>{{ a.label }}</div></div>
          </div>
          <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Chart palette (fixed order, validated)</p>
            <div class="mt-2 flex flex-wrap gap-2"><div v-for="(c, i) in ['c1','c2','c3','c4','c5','c-other']" :key="c" class="flex items-center gap-2 rounded-lg border p-1.5 pr-3 text-xs"><span class="h-7 w-7 rounded-md" :style="{ background: 'var(--' + c + ')' }"></span>{{ ['1 Teal','2 Amber','3 Blue','4 Rose','5 Violet','Other'][i] }}</div></div>
            <p class="mt-2 text-[11px] text-muted-foreground">Passes color-blind separation and 3:1 contrast in both themes. Max 5 series, then "Other".</p>
          </div>
        </div>
      </section>

      <section class="kpi rounded-xl border bg-card p-4 shadow-sm sm:p-5" style="animation-delay:60ms">
        <h3 class="font-semibold">Typography</h3><p class="text-sm text-muted-foreground">Geist for everything, Geist Mono for codes. Headings use text-wrap: balance; numbers in columns use tabular figures.</p>
        <div class="mt-4 divide-y rounded-lg border">
          <div v-for="t in DS_TYPE" :key="t.role" class="grid gap-1 p-3 md:grid-cols-[9rem_minmax(0,1fr)_12rem] md:items-center md:gap-4">
            <div><p class="text-sm font-medium">{{ t.role }}</p><p class="text-[11px] text-muted-foreground tabular-nums">{{ t.px }}px · {{ t.w }}</p></div>
            <p :class="[t.cls, 'min-w-0 truncate']">{{ t.sample }}</p>
            <div class="min-w-0"><code class="block truncate font-mono text-[11px] text-muted-foreground">{{ t.cls }}</code><p class="truncate text-[11px] text-muted-foreground">{{ t.use }}</p></div>
          </div>
        </div>
      </section>

      <div class="grid gap-4 lg:grid-cols-2">
        <section class="kpi rounded-xl border bg-card p-4 shadow-sm sm:p-5" style="animation-delay:120ms">
          <h3 class="font-semibold">Spacing</h3><p class="text-sm text-muted-foreground">4px base (Tailwind scale). Use gap on flex/grid, not margins.</p>
          <div class="mt-4 grid gap-1.5">
            <div v-for="sp in DS_SPACE" :key="sp[0]" class="grid grid-cols-[3rem_3rem_minmax(0,1fr)] items-center gap-3 text-xs"><code class="font-mono text-muted-foreground">{{ sp[0] }}</code><span class="tabular-nums">{{ sp[1] }}px</span><span class="h-3 rounded-sm bg-primary/70" :style="{ width: sp[1] * 2 + 'px', maxWidth: '100%' }"></span></div>
          </div>
        </section>
        <section class="kpi grid content-start gap-5 rounded-xl border bg-card p-4 shadow-sm sm:p-5" style="animation-delay:150ms">
          <div>
            <h3 class="font-semibold">Radius</h3><p class="text-sm text-muted-foreground">Base --radius: 0.6rem.</p>
            <div class="mt-3 grid grid-cols-5 gap-2"><div v-for="r in DS_RADIUS" :key="r[0]" class="text-center"><div class="mx-auto h-12 w-full max-w-[3.5rem] border-2 border-primary/60 bg-primary/10" :class="r[0]"></div><p class="mt-1 font-mono text-[10px]">{{ r[0].replace('rounded-','') }}</p><p class="text-[10px] text-muted-foreground">{{ r[2] }}</p></div></div>
            <ul class="mt-2 grid gap-0.5 text-[11px] text-muted-foreground"><li v-for="r in DS_RADIUS" :key="'u'+r[0]"><code class="font-mono">{{ r[0] }}</code>: {{ r[3] }}</li></ul>
          </div>
          <div>
            <h3 class="font-semibold">Shadows</h3>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4"><div v-for="sh in DS_SHADOW" :key="sh[0]" class="rounded-lg border bg-background p-3 text-center" :class="sh[0]"><p class="font-mono text-[11px]">{{ sh[0] }}</p><p class="mt-1 text-[10px] text-muted-foreground">{{ sh[1] }}</p></div></div>
          </div>
          <div>
            <h3 class="font-semibold">Icons</h3><p class="text-sm text-muted-foreground">lucide-vue-next, 2px stroke, round caps.</p>
            <div class="mt-3 flex flex-wrap items-end gap-4"><div v-for="ic in DS_ICON" :key="ic[0]" class="text-center"><Icon name="ClipboardList" :size="ic[0]" class="mx-auto" /><p class="mt-1 text-[11px] tabular-nums">{{ ic[0] }}</p></div></div>
            <ul class="mt-2 grid gap-0.5 text-[11px] text-muted-foreground"><li v-for="ic in DS_ICON" :key="'i'+ic[0]"><span class="tabular-nums">{{ ic[0] }}px</span>: {{ ic[1] }}</li></ul>
          </div>
        </section>
      </div>

      <section class="kpi rounded-xl border bg-card p-4 shadow-sm sm:p-5" style="animation-delay:180ms">
        <h3 class="font-semibold">Motion</h3><p class="text-sm text-muted-foreground">All motion turns off with prefers-reduced-motion. Press play to preview.</p>
        <div class="mt-4 divide-y rounded-lg border">
          <div v-for="m in DS_MOTION" :key="m[0]" class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 p-3 md:grid-cols-[minmax(0,1fr)_6rem_12rem_9rem]">
            <p class="text-sm">{{ m[0] }}</p>
            <p class="hidden text-xs tabular-nums md:block">{{ m[1] }} ms</p>
            <code class="hidden truncate font-mono text-[11px] text-muted-foreground md:block">{{ m[2] }}</code>
            <div class="flex items-center justify-end gap-2">
              <span class="relative h-6 w-20 overflow-hidden rounded bg-muted">
                <span class="absolute inset-y-1 left-1 w-4 rounded-sm bg-primary" :style="{ transform: D.play[m[0]] ? 'translateX(56px)' : 'none', transition: D.play[m[0]] ? 'transform ' + String(m[1]).split(' ')[0] + 'ms ' + m[2] : 'none' }"></span></span>
              <Button variant="ghost" size="icon-sm" :aria-label="'Play ' + m[0]" @click="play(m[0])"><Icon name="Play" :size="14" /></Button>
            </div>
          </div>
        </div>
      </section>

      <div class="grid gap-4 lg:grid-cols-2">
        <section class="kpi rounded-xl border bg-card p-4 shadow-sm sm:p-5" style="animation-delay:210ms">
          <h3 class="font-semibold">Breakpoints</h3><p class="text-sm text-muted-foreground">Narrow screens first. Container queries inside respondent forms (560px).</p>
          <ul class="mt-3 grid gap-2"><li v-for="b in DS_BP" :key="b[0]" class="grid grid-cols-[3.5rem_4.5rem_minmax(0,1fr)] gap-3 text-sm"><code class="font-mono text-xs">{{ b[0] }}</code><span class="text-xs tabular-nums text-muted-foreground">{{ b[1] }}</span><span class="text-xs">{{ b[2] }}</span></li></ul>
        </section>
        <section class="kpi rounded-xl border bg-card p-4 shadow-sm sm:p-5" style="animation-delay:240ms">
          <h3 class="font-semibold">Layers (z-index)</h3><p class="text-sm text-muted-foreground">Overlays always portal to the body.</p>
          <ul class="mt-3 grid gap-1.5"><li v-for="z in DS_Z" :key="z[0]" class="flex items-center gap-3 text-sm"><span class="h-2 rounded-full bg-primary/60" :style="{ width: (z[1] / 120 * 100) + 'px' }"></span><span class="flex-1">{{ z[0] }}</span><code class="font-mono text-xs tabular-nums text-muted-foreground">z-{{ z[1] }}</code></li></ul>
        </section>
      </div>
    </template>

    <!-- MOTION -->
    <MotionLab v-else-if="D.tab==='motion'" />

    <!-- COMPONENTS -->
    <template v-else-if="D.tab==='components'">
      <div class="flex flex-wrap items-center gap-2">
        <div class="relative min-w-0 flex-1 basis-56"><Icon name="Search" :size="14" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" /><Input v-model="D.q" class="pl-8" placeholder="Search components" /></div>
        <div class="-mx-1 max-w-full overflow-x-auto px-1"><div class="inline-flex rounded-md bg-muted p-0.5 text-xs" role="radiogroup" aria-label="Category"><button v-for="t in tags" :key="t" type="button" role="radio" :aria-checked="D.tag===t" :class="['h-7 whitespace-nowrap rounded px-2.5 font-medium', D.tag===t ? 'bg-background shadow' : 'text-muted-foreground']" @click="D.tag=t">{{ t }}</button></div></div>
      </div>
      <div class="grid grid-cols-[minmax(0,1fr)] gap-3 xl:grid-cols-2">
        <article v-for="(c, i) in comps" :key="c.name" :class="['kpi min-w-0 rounded-xl border bg-card shadow-sm', ['API select', 'Core module page', 'List toolbar · Filters', 'List card', 'List rows', 'Organization accent', 'Batch mode', 'Report table · Chart builder', 'Job progress · Job page', 'Help · How do I…'].includes(c.name) && 'xl:col-span-2']" :style="{ animationDelay: (i*40)+'ms' }">
          <header class="flex flex-wrap items-start justify-between gap-2 border-b px-4 py-3"><div class="min-w-0"><h3 class="text-sm font-semibold">{{ c.name }}</h3><code class="font-mono text-[11px] text-muted-foreground">{{ c.ui }}</code></div><Badge variant="outline">{{ c.tag }}</Badge></header>
          <div class="min-w-0 overflow-x-auto border-b bg-canvas/60 px-4 py-5"><component :is="demos[c.name]" v-if="demos[c.name]" @toast="onToast" /><p v-else class="text-xs text-muted-foreground">Demo coming with this component.</p></div>
          <dl class="grid gap-1.5 px-4 py-3 text-xs">
            <div v-for="sp in c.specs" :key="sp[0]" class="grid grid-cols-[5.5rem_minmax(0,1fr)] gap-2"><dt class="text-muted-foreground">{{ sp[0] }}</dt><dd>{{ sp[1] }}</dd></div>
            <div class="grid grid-cols-[5.5rem_minmax(0,1fr)] gap-2"><dt class="text-muted-foreground">Variants</dt><dd>{{ c.variants }}</dd></div>
            <div class="grid grid-cols-[5.5rem_minmax(0,1fr)] gap-2"><dt class="text-muted-foreground">Used in</dt><dd>{{ c.used }}</dd></div>
          </dl>
        </article>
      </div>
      <p v-if="!comps.length" class="py-8 text-center text-sm text-muted-foreground">No components match "{{ D.q }}".</p>
    </template>

    <!-- LAYOUT RULES -->
    <template v-else-if="D.tab==='layout'">
      <section class="kpi rounded-xl border bg-card p-4 shadow-sm sm:p-5">
        <h3 class="font-semibold">Page layout</h3>
        <div class="mt-4 overflow-x-auto">
          <table class="w-full min-w-[560px] text-sm">
            <thead><tr class="border-b text-left text-xs text-muted-foreground"><th class="py-2 pr-3 font-medium">Element</th><th class="py-2 pr-3 font-medium">Phone</th><th class="py-2 pr-3 font-medium">≥ 640</th><th class="py-2 font-medium">Classes</th></tr></thead>
            <tbody class="divide-y">
              <tr v-for="r in [['Page gutter','12px','20px','px-3 sm:px-5'],['Page top / bottom','16px / 96px (clears bottom bar)','16px / 40px','pt-4 pb-24 lg:pb-10'],['Content max width','100%','1040–1200px admin · 720px builder · 680px respondent','max-w-[1200px] mx-auto'],['Header height','56px','56px','h-14'],['Card padding','16px','20px','p-4 sm:p-5'],['KPI tile padding','14px','14px','p-3.5'],['Gap between cards','8–12px','12px','gap-2 / gap-3'],['Gap inside a card','12px','16px','gap-3 sm:gap-4'],['Form field: label to input','6px','6px','gap-1.5'],['Section heading to content','12–16px','16px','mt-3 / mt-4'],['Touch target (respondent)','44px min','44px min','min-h-11'],['Touch target (admin)','36px','36px','h-9']]" :key="r[0]">
                <td class="py-2 pr-3 font-medium">{{ r[0] }}</td><td class="py-2 pr-3 text-muted-foreground">{{ r[1] }}</td><td class="py-2 pr-3 text-muted-foreground">{{ r[2] }}</td><td class="py-2"><code class="font-mono text-[11px]">{{ r[3] }}</code></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
      <section class="kpi rounded-xl border bg-card p-4 shadow-sm sm:p-5" style="animation-delay:60ms">
        <h3 class="font-semibold">Anatomy of a card</h3><p class="text-sm text-muted-foreground">Measurements of the standard admin card.</p>
        <div class="mt-4 flex flex-col items-start gap-6 md:flex-row">
          <div class="relative w-full max-w-sm rounded-xl border bg-card shadow-sm" style="background-image:repeating-linear-gradient(0deg,transparent,transparent 19px,hsl(var(--border)/.5) 20px)">
            <div class="m-0 border-2 border-dashed border-primary/50 p-4 sm:p-5"><div class="grid gap-3 border-2 border-dashed border-warning/60 bg-card"><p class="text-sm font-semibold">Card title · 14/600</p><p class="text-xs text-muted-foreground">Meta line · 12/400 muted</p><div class="h-10 rounded-md bg-muted"></div><div class="flex justify-end gap-2"><span class="h-8 w-16 rounded-md bg-muted"></span><span class="h-8 w-20 rounded-md bg-primary"></span></div></div></div>
          </div>
          <ul class="grid gap-2 text-sm">
            <li class="flex items-center gap-2"><span class="h-3 w-3 border-2 border-dashed border-primary/60"></span>Padding 16px, 20px from 640px</li>
            <li class="flex items-center gap-2"><span class="h-3 w-3 border-2 border-dashed border-warning/70"></span>Content stack, 12px gap</li>
            <li class="flex items-center gap-2"><Icon name="Square" :size="13" class="text-muted-foreground" />Radius xl (~14px), 1px border, shadow-sm</li>
            <li class="flex items-center gap-2"><Icon name="MousePointerClick" :size="13" class="text-muted-foreground" />Actions bottom-right, primary last</li>
            <li class="flex items-center gap-2"><Icon name="Layers" :size="13" class="text-muted-foreground" />Hover: shadow-md, lift −2px (clickable cards only)</li>
          </ul>
        </div>
      </section>
      <section class="kpi rounded-xl border bg-card p-4 shadow-sm sm:p-5" style="animation-delay:120ms">
        <h3 class="font-semibold">Writing and content</h3>
        <ul class="mt-3 grid gap-2 text-sm md:grid-cols-2">
          <li class="flex gap-2"><Icon name="Check" :size="15" class="mt-0.5 text-c1" />Buttons say what happens: "Publish", "Grant 5 permissions", then a toast confirms.</li>
          <li class="flex gap-2"><Icon name="Check" :size="15" class="mt-0.5 text-c1" />Errors say what went wrong and how to fix it, no apologies.</li>
          <li class="flex gap-2"><Icon name="Check" :size="15" class="mt-0.5 text-c1" />Sentence case everywhere; uppercase only for 11px group labels.</li>
          <li class="flex gap-2"><Icon name="Check" :size="15" class="mt-0.5 text-c1" />Dates as "10 Oct 2026, 16:48" (en-GB), East Africa Time.</li>
          <li class="flex gap-2"><Icon name="Check" :size="15" class="mt-0.5 text-c1" />State shown with an icon + word, never color alone.</li>
          <li class="flex gap-2"><Icon name="Check" :size="15" class="mt-0.5 text-c1" />Name things the way users know them: "Users", not "organization_users".</li>
        </ul>
      </section>
    </template>

    <!-- RULES: the kit's, at the version this repository follows -->
    <template v-if="D.tab==='rules'">
      <p class="text-xs text-muted-foreground">The kit owns these documents; the web app and the phone app follow them.</p>
      <div class="grid gap-3 sm:grid-cols-2">
        <a v-for="k in KIT_DOCS" :key="k.file" :href="`${KIT}/${k.file}`" target="_blank" rel="noopener" class="kpi flex min-w-0 items-start gap-3 rounded-xl border bg-card p-4 shadow-sm hover:bg-accent/40">
          <Icon name="BookOpen" :size="18" class="mt-0.5 shrink-0 text-primary" />
          <span class="min-w-0"><span class="flex items-center gap-1.5 font-semibold">{{ k.title }}<Icon name="ExternalLink" :size="13" class="text-muted-foreground" /></span><span class="mt-1 block text-sm text-muted-foreground">{{ k.text }}</span><code class="mt-2 block font-mono text-[11px] text-muted-foreground">docs/{{ k.file }}</code></span>
        </a>
      </div>
    </template>
  </div>
</template>
