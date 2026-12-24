<script setup lang="ts">
import { ApiSelect } from '@/components/app/api-select'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Switch } from '@/components/ui/switch'
import { createSelectLabels, provideSelectLabels, type SelectId, type SelectOption, type SelectQuery, type SelectResponse } from '@/app/composables/useSelectLabels'
import { toQuery } from '@/app/lib/api'
import { reactive, ref } from 'vue'

/*
 * Offline demo (prototype DS_COMPONENTS "API select"): an in-memory GET /select/{module} with the
 * prototype's sample rows, ranked search, page or keyset-cursor paging, has_more and ids[] lookups.
 * The panel on the right lists the requests the real client would send.
 */
type Row = SelectOption & { restricted?: boolean }
const LTYPE: Record<string, string> = { org: 'Organization', zone: 'Zone', branch: 'Branch', warehouse: 'Warehouse', office: 'Office' }
const LOCS: Array<[string, string, string, string, string | null, string?]> = [
  ['k0', 'Kilima Retail', 'KR', 'org', null],
  ['ho', 'Head Office', 'HO', 'office', 'k0'],
  ['nz', 'Northern Zone', 'NZ', 'zone', 'k0'],
  ['aru', 'Arusha Branch', 'ARU-01', 'branch', 'nz'],
  ['aruw', 'Arusha Warehouse', 'ARU-W1', 'warehouse', 'aru'],
  ['msh', 'Moshi Branch', 'MSH-01', 'branch', 'nz'],
  ['lz', 'Lake Zone', 'LZ', 'zone', 'k0'],
  ['mwz', 'Mwanza Branch', 'MWZ-01', 'branch', 'lz'],
  ['shy', 'Shinyanga Branch', 'SHY-01', 'branch', 'lz', 'inactive'],
  ['cz', 'Coastal Zone', 'CZ', 'zone', 'k0'],
  ['kko', 'Kariakoo Branch', 'DAR-01', 'branch', 'cz'],
  ['mlc', 'Mlimani City Branch', 'DAR-02', 'branch', 'cz'],
]
const nameOf = (id: string | null) => LOCS.find((l) => l[0] === id)?.[1]
const WARD_NAMES = ['Kati', 'Unga Limited', 'Sombetini', 'Kaloleni', 'Levolosi', 'Themi', 'Sekei', 'Olorien', 'Mawenzi', 'Kiusa', 'Majengo', 'Pasua', 'Bondeni', 'Pamba', 'Mirongo', 'Isamilo', 'Nyamagana', 'Igogo', 'Mkuyuni', 'Kambarage', 'Ndala', 'Kariakoo', 'Gerezani', 'Mchikichini', 'Upanga Mashariki', 'Upanga Magharibi', 'Kivukoni', 'Msasani', 'Mikocheni', 'Kinondoni', 'Ubungo', 'Sinza', 'Manzese', 'Mbezi', 'Kurasini', 'Temeke', "Chang'ombe", 'Tandika', 'Dunda', 'Magomeni', 'Tumbi', 'Mailimoja', 'Kibaha', 'Mlandizi', 'Chalinze', 'Uhuru', 'Mjini', 'Kilimani', 'Makorora', 'Chumbageni']
const DISTRICTS = ['Arusha City', 'Moshi Municipal', 'Nyamagana', 'Ilala', 'Kinondoni', 'Temeke', 'Ubungo', 'Bagamoyo', 'Kibaha', 'Tanga City']
const SOURCES: Record<string, { paging: 'page' | 'cursor'; all: () => Row[] }> = {
  locations: { paging: 'page', all: () => LOCS.map(([id, name, code, type, parent, status]) => ({ value: id, label: name, sub: `${LTYPE[type]} · ${code}${parent ? ` · in ${nameOf(parent)}` : ''}`, status: status === 'inactive' ? 'archived' : 'active' })) },
  wards: { paging: 'cursor', all: () => WARD_NAMES.flatMap((w, i) => [{ value: w, label: w, sub: `${DISTRICTS[i % DISTRICTS.length]} district`, status: 'active' as const }, { value: `${w} Kusini`, label: `${w} Kusini`, sub: `${DISTRICTS[(i + 3) % DISTRICTS.length]} district`, status: 'active' as const }]) },
}

const enc = (s: string) => btoa(unescape(encodeURIComponent(s))).replace(/=+$/, '')
const dec = (s: string) => decodeURIComponent(escape(atob(s)))

function server(module: string, q: SelectQuery): SelectResponse {
  const src = SOURCES[module]
  const full = src.all()
  const s = (q.search || '').trim().toLowerCase()
  const rank = (r: Row) => {
    const l = r.label.toLowerCase()
    return !s ? 0 : l === s ? 0 : l.startsWith(s) ? 1 : `${l} ${r.sub || ''}`.toLowerCase().includes(s) ? 2 : 9
  }
  const rows = full.filter((r) => !r.restricted && r.status !== 'archived' && !(q.exclude || []).includes(r.value) && (s.length < 2 || rank(r) < 9))
  rows.sort((a, b) => rank(a) - rank(b) || a.label.localeCompare(b.label) || String(a.value).localeCompare(String(b.value)))
  const per = q.per_page ?? 20
  let data: Row[] = []
  let meta: SelectResponse['meta'] = { has_more: false }
  if (per === 0) data = []
  else if (src.paging === 'cursor') {
    const key = (r: Row) => `${rank(r)}|${r.label}|${r.value}`
    const after = q.after ? dec(q.after) : ''
    const start = after ? rows.findIndex((r) => key(r) > after) : 0
    data = start < 0 ? [] : rows.slice(start, start + per)
    const more = start >= 0 && start + per < rows.length
    meta = { has_more: more, next_cursor: more ? enc(key(data[data.length - 1])) : null }
  } else {
    const page = q.page || 1
    data = rows.slice((page - 1) * per, page * per)
    meta = { has_more: page * per < rows.length }
  }
  const selected = (q.ids || []).map((id): SelectOption => {
    const r = full.find((x) => x.value === id)
    if (!r) return { value: id, label: 'Deleted record', status: 'missing' }
    if (r.restricted) return { value: id, label: 'Restricted record', status: 'restricted' }
    return { value: r.value, label: r.label, sub: r.sub, status: r.status }
  })
  return { data: data.map(({ value, label, sub, status }) => ({ value, label, sub, status })), selected, meta }
}

type LogEntry = { id: number; url: string; state: 'pending' | 'ok' | 'failed' | 'canceled'; ms: number; n: number }
const log = reactive<LogEntry[]>([])
const fail = ref(false)
let seq = 0

const store = provideSelectLabels(
  createSelectLabels({
    fetcher: (module, q, signal) => {
      const qs = toQuery({ ...q })
      const entry = reactive<LogEntry>({ id: ++seq, url: `/select/${module}${qs ? `?${decodeURIComponent(qs)}` : ''}`, state: 'pending', ms: 0, n: 0 })
      log.unshift(entry)
      if (log.length > 12) log.pop()
      const ms = 220 + Math.round(Math.random() * 260)
      return new Promise((resolve, reject) => {
        const timer = setTimeout(() => {
          entry.ms = ms
          if (fail.value) {
            entry.state = 'failed'
            reject(new Error('Network error'))
            return
          }
          const out = server(module, q)
          entry.state = 'ok'
          entry.n = out.data.length + out.selected.length
          resolve(out)
        }, ms)
        signal?.addEventListener('abort', () => {
          clearTimeout(timer)
          entry.state = 'canceled'
          reject(new DOMException('Aborted', 'AbortError'))
        })
      })
    },
  }),
)

const s = reactive<{ api1: SelectId; api2: SelectId[]; ward: SelectId; record: SelectId; api3: SelectId[]; api4: SelectId }>({ api1: 'aru', api2: ['kko', 'mlc'], ward: 'Kati', record: 'nz', api3: ['Kati', 'Unga Limited', 'Sombetini', 'Kaloleni', 'Levolosi', 'Themi', 'Sekei', 'Olorien', 'Mawenzi', 'Kiusa', 'Majengo', 'Pasua', 'Bondeni', 'Pamba', 'Mirongo', 'Isamilo', 'Nyamagana', 'Igogo', 'Mkuyuni', 'Kambarage'], api4: '' })

// "Load a record with 5 linked values": forget the labels, then let the pickers resolve them in one batch per module.
function loadRecord() {
  ;['mwz', 'kko', 'shy', 'zz9'].forEach((id) => delete store.labels[`locations:${id}`])
  delete store.labels['wards:Mawenzi']
  s.api1 = ''
  s.api2 = []
  s.ward = ''
  setTimeout(() => {
    s.api1 = 'mwz'
    s.api2 = ['kko', 'shy', 'zz9']
    s.ward = 'Mawenzi'
  }, 50)
}
</script>

<template>
  <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    <div class="grid gap-4">
      <ApiSelect v-model="s.api1" module="locations" label="Parent location" help="Page-numbered (12 locations)." />
      <ApiSelect v-model="s.api2" module="locations" multiple label="Locations" />
      <ApiSelect v-model="s.ward" module="wards" label="Ward" placeholder="Search 100 wards" help="Cursor paging: scroll the list." />
      <ApiSelect v-model="s.record" module="locations" label="With labels from the record" :selected-options="[{ value: 'nz', label: 'Northern Zone', sub: 'Zone · NZ' }]" help="No lookup request: the record carried the label." />
      <ApiSelect v-model="s.api3" module="wards" multiple label="Wards" help="20 chosen. Several choices are one change, made by Save." />
      <ApiSelect v-model="s.api4" module="locations" presentation="popover" label="Parent location, as a list" help="A product's other choice: the list under the field." />
      <div class="flex flex-wrap items-center gap-3">
        <Button size="sm" variant="outline" @click="loadRecord"><Icon name="RotateCw" :size="13" />Load a record with 5 linked values</Button>
        <label class="flex items-center gap-2 text-xs text-muted-foreground"><Switch v-model="fail" />Simulate a network error</label>
      </div>
    </div>
    <div class="min-w-0 rounded-lg border bg-muted/30 p-2">
      <p class="px-1 pb-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Requests the client sends</p>
      <ol class="grid gap-1">
        <li v-for="r in log" :key="r.id" class="flex items-start gap-2 rounded-md bg-background px-2 py-1.5 font-mono text-[11px]">
          <span :class="['mt-1 h-1.5 w-1.5 shrink-0 rounded-full', r.state === 'ok' ? 'bg-c1' : r.state === 'failed' ? 'bg-destructive' : r.state === 'canceled' ? 'bg-muted-foreground/50' : 'animate-pulse bg-warning']"></span>
          <span class="min-w-0 flex-1 break-all">GET {{ r.url }}</span>
          <span class="shrink-0 text-muted-foreground">{{ r.state === 'pending' ? '…' : r.state === 'failed' || r.state === 'canceled' ? r.state : r.n + ' rows · ' + r.ms + 'ms' }}</span>
        </li>
        <li v-if="!log.length" class="px-2 py-3 text-center text-xs text-muted-foreground">Open a select or load the record.</li>
      </ol>
    </div>
  </div>
</template>
