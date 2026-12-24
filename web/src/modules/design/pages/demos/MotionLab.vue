<script setup lang="ts">
import { KpiTile } from '@/components/app/kpi-tile'
import { ListRows, type ListColumn } from '@/components/app/list-card'
import { Collapse, Meter, Num, TabPanel, motionInvalid } from '@/components/app/motion'
import { SaveBar } from '@/components/app/save-bar'
import { Skeleton } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Sheet } from '@/components/ui/sheet'
import { Tabs } from '@/components/ui/tabs'
import { reactive, ref } from 'vue'

/*
 * Motion lab (dev builds only, English like the rest of the Design system page): the tokens and one live demo
 * per motion, each with Replay. Motion explains a change: something arrives, leaves, moves, changes or was refused.
 */
const TOKENS: [string, string, string][] = [
  ['--dur-fast', '120ms', 'exits, tab content, a dialog leaving'],
  ['--dur-base', '180ms', 'tab pill, error lines, collapses, crossfades'],
  ['--dur-slow', '280ms', 'sheets, the save bar, a dialog rising on a phone'],
  ['--ease-standard', 'cubic-bezier(.2,.8,.2,1)', 'everything that arrives or moves'],
  ['--ease-exit', 'cubic-bezier(.4,0,1,1)', 'everything that leaves'],
]
const MOTIONS: [string, string][] = [
  ['Dialogs and sheets', 'in 160ms (scale .96 + fade), out 120ms; under 640px up 280ms / down 200ms; sheets 280 / 200'],
  ['List rows', 'first load rises (6px, 30ms apart, first 8); a new row highlights 1.2s; a changed row flashes 1s; a removed row collapses 180ms; a changed query moves nothing'],
  ['Tabs', 'the pill slides 180ms; the content fades in 120ms'],
  ['Save bar', 'slides up 280ms; Saved for 900ms; away 200ms'],
  ['Refused submit', 'the first field with an error shakes once (6px, 300ms) and takes focus; error lines slide down 180ms'],
  ['Numbers', 'move to a new value in 400ms; KPI tiles count up in 700ms the first time they are in view'],
  ['Skeleton and collapse', 'skeleton to content crossfades (100 / 180ms); sections open 180ms, close 135ms'],
  ['Press', 'buttons scale to .98, clickable rows to .995, 80ms'],
  ['Data draws in', 'bars fill 600ms (40ms apart, up to 12) the first time they are in view, and move when their value changes'],
]

// dialogs and sheets
const dlg = ref(false)
const sheet = ref(false)

// list rows
interface Row {
  id: string
  name: string
  qty: number
}
let seq = 4
const rows = ref<Row[]>([
  { id: 'r1', name: 'Arusha Branch', qty: 12 },
  { id: 'r2', name: 'Dodoma Branch', qty: 40 },
  { id: 'r3', name: 'Mwanza Branch', qty: 7 },
])
const listKey = ref(0)
const cols: ListColumn<Row>[] = [
  { key: 'name', label: 'Name', identity: true, priority: 1, min: 160, text: (r) => r.name },
  { key: 'qty', label: 'Count', hero: true, priority: 1, text: (r) => r.qty },
]
const addRow = () => (rows.value = [...rows.value, { id: `r${seq}`, name: `New place ${seq++}`, qty: Math.round(Math.random() * 50) }])
const removeRow = () => (rows.value = rows.value.slice(0, -1))
const refreshRows = () => (rows.value = rows.value.map((r, i) => (i === 0 ? { ...r, qty: r.qty + 1 } : r)))

// tabs
const tab = ref('a')
const tabItems = [
  { value: 'a', label: 'Overview' },
  { value: 'b', label: 'Users', count: 6 },
  { value: 'c', label: 'History' },
]

// save bar
const S = reactive({ dirty: false, saving: false })
function save() {
  S.saving = true
  setTimeout(() => {
    S.dirty = false
    S.saving = false
  }, 500)
}

// refused submit
const form = ref<HTMLFormElement | null>(null)
const name = ref('')
const nameErr = ref('')
function submit() {
  nameErr.value = name.value.trim() ? '' : 'Enter a name.'
  if (nameErr.value) motionInvalid(form.value)
}

// numbers, skeleton, collapse
const n = ref(1284)
const loading = ref(false)
const more = ref(false)
function reload() {
  loading.value = true
  setTimeout(() => (loading.value = false), 900)
}

// data
const dataKey = ref(0)
const bars = ref([64, 38, 82, 21, 55])
const newBars = () => (bars.value = bars.value.map(() => Math.round(10 + Math.random() * 85)))
</script>

<template>
  <div class="grid gap-4">
    <section class="rounded-xl border bg-card p-4 shadow-sm sm:p-5">
      <h3 class="font-semibold">Motion</h3>
      <p class="text-sm text-muted-foreground">Motion explains a change: something arrives, leaves, moves, changes or was refused. It never decorates, nothing loops, and all of it is off under prefers-reduced-motion.</p>
      <div class="mt-3 divide-y rounded-lg border">
        <div v-for="tk in TOKENS" :key="tk[0]" class="grid grid-cols-[minmax(0,1fr)_auto] gap-3 p-2.5 text-sm sm:grid-cols-[10rem_14rem_minmax(0,1fr)]">
          <code class="font-mono text-xs">{{ tk[0] }}</code><code class="font-mono text-xs text-muted-foreground">{{ tk[1] }}</code><span class="col-span-2 text-xs text-muted-foreground sm:col-span-1">{{ tk[2] }}</span>
        </div>
      </div>
      <ul class="mt-3 grid gap-1.5 text-sm">
        <li v-for="m in MOTIONS" :key="m[0]"><span class="font-medium">{{ m[0] }}:</span> <span class="text-muted-foreground">{{ m[1] }}</span></li>
      </ul>
    </section>

    <div class="grid gap-4 lg:grid-cols-2 [&>*]:min-w-0">
      <section class="grid content-start gap-3 rounded-xl border bg-card p-4 shadow-sm" data-motion-demo="dialog">
        <h4 class="text-sm font-semibold">Dialogs and sheets</h4>
        <div class="flex flex-wrap gap-2"><Button variant="outline" @click="dlg = true">Open dialog</Button><Button variant="outline" @click="sheet = true">Open sheet</Button></div>
        <AppDialog v-model:open="dlg" title="A dialog" description="It scales in, and leaves instead of vanishing.">
          <p class="text-sm text-muted-foreground">Close it to see it leave.</p>
        </AppDialog>
        <Sheet v-model:open="sheet" title="A sheet"><p class="p-6 text-sm text-muted-foreground">Sheets slide in and out.</p></Sheet>
      </section>

      <section class="grid content-start gap-3 rounded-xl border bg-card p-4 shadow-sm" data-motion-demo="list">
        <h4 class="text-sm font-semibold">List rows</h4>
        <div class="flex flex-wrap gap-2">
          <Button variant="outline" size="sm" data-testid="motion-add" @click="addRow"><Icon name="Plus" :size="14" />Add</Button>
          <Button variant="outline" size="sm" data-testid="motion-remove" :disabled="!rows.length" @click="removeRow"><Icon name="Trash2" :size="14" />Remove last</Button>
          <Button variant="outline" size="sm" data-testid="motion-refresh" @click="refreshRows"><Icon name="RefreshCw" :size="14" />Refresh (one changes)</Button>
          <Button variant="ghost" size="sm" @click="listKey++"><Icon name="RotateCcw" :size="14" />Replay first load</Button>
        </div>
        <div class="overflow-hidden rounded-lg border"><ListRows :key="listKey" :columns="cols" :rows="rows" :clickable="false" /></div>
      </section>

      <section class="grid content-start gap-3 rounded-xl border bg-card p-4 shadow-sm" data-motion-demo="tabs">
        <h4 class="text-sm font-semibold">Tabs</h4>
        <div><Tabs v-model="tab" :items="tabItems" /></div>
        <TabPanel :name="tab" class="rounded-lg border p-3 text-sm text-muted-foreground">Content of “{{ tabItems.find((x) => x.value === tab)?.label }}”.</TabPanel>
      </section>

      <section class="grid content-start gap-3 rounded-xl border bg-card p-4 shadow-sm" data-motion-demo="savebar">
        <h4 class="text-sm font-semibold">Save bar</h4>
        <div><Button variant="outline" size="sm" data-testid="motion-change" @click="S.dirty = true">Make a change</Button></div>
        <div class="min-h-14"><SaveBar :dirty="S.dirty" :saving="S.saving" :added="1" @save="save" @discard="S.dirty = false" /></div>
      </section>

      <section class="grid content-start gap-3 rounded-xl border bg-card p-4 shadow-sm" data-motion-demo="invalid">
        <h4 class="text-sm font-semibold">Refused submit</h4>
        <form ref="form" class="grid gap-3" novalidate @submit.prevent="submit">
          <div class="grid gap-1.5"><label for="motion-name" class="text-sm font-medium">Name</label><Input id="motion-name" v-model="name" /><p v-if="nameErr" class="text-xs text-destructive">{{ nameErr }}</p></div>
          <div><Button type="submit" size="sm" data-testid="motion-submit">Save</Button></div>
        </form>
      </section>

      <section class="grid content-start gap-3 rounded-xl border bg-card p-4 shadow-sm" data-motion-demo="numbers">
        <h4 class="text-sm font-semibold">Numbers, skeleton and collapse</h4>
        <p class="text-2xl font-semibold"><Num :value="n" :format="(x) => x.toLocaleString('en-US')" /></p>
        <div class="flex flex-wrap gap-2">
          <Button variant="outline" size="sm" data-testid="motion-num" @click="n = Math.round(200 + Math.random() * 1800)">New value</Button>
          <Button variant="outline" size="sm" @click="reload">Reload (skeleton)</Button>
          <Button variant="outline" size="sm" :aria-expanded="more" @click="more = !more">{{ more ? 'Less' : 'More' }}</Button>
        </div>
        <Transition name="xfade" mode="out-in">
          <Skeleton v-if="loading" class="h-10 w-full" />
          <p v-else class="grid h-10 place-items-center rounded-md border text-sm">Loaded content</p>
        </Transition>
        <Collapse><p v-if="more" class="rounded-md bg-muted px-3 py-2 text-sm">A section that opens and closes with its height.</p></Collapse>
      </section>

      <section class="grid content-start gap-3 rounded-xl border bg-card p-4 shadow-sm lg:col-span-2" data-motion-demo="data">
        <h4 class="text-sm font-semibold">Data draws in</h4>
        <div class="flex flex-wrap gap-2">
          <Button variant="outline" size="sm" @click="dataKey++"><Icon name="RotateCcw" :size="14" />Replay</Button>
          <Button variant="outline" size="sm" data-testid="motion-bars" @click="newBars">New values</Button>
        </div>
        <div :key="dataKey" class="grid gap-4 sm:grid-cols-[14rem_minmax(0,1fr)] [&>*]:min-w-0">
          <KpiTile label="Completed" :value="bars[0]" suffix="%" icon="CircleCheck"><template #footer><span class="h-1.5 w-full overflow-hidden rounded-full bg-muted"><Meter :value="bars[0]" /></span></template></KpiTile>
          <ul class="grid gap-2">
            <li v-for="(b, i) in bars" :key="i" class="grid grid-cols-[4.5rem_minmax(0,1fr)_2.5rem] items-center gap-3 text-sm">
              <span class="text-muted-foreground">Place {{ i + 1 }}</span>
              <span class="h-2 overflow-hidden rounded-full bg-muted"><Meter :value="b" fill="bg-c1" :delay="Math.min(i, 12) * 40" /></span>
              <span class="tnum text-right"><Num :value="b" /></span>
            </li>
          </ul>
        </div>
      </section>
    </div>
  </div>
</template>
