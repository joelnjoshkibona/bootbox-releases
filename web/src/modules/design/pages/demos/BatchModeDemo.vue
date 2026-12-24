<script setup lang="ts">
import { ListCard, ListRows, useBatch, type BatchAnswer, type BatchRequest, type ListColumn } from '@/components/app/list-card'
import { useClientList } from '@/components/app/list-toolbar'
import { toast } from '@/components/app/toast'
import { computed, reactive, ref, watch } from 'vue'

/*
 * Batch mode on a list card: Batch in the toolbar turns it on, rows tick, Tick this page, All N that match, Clear, and
 * the actions (two shown, the rest under More; Delete needs YES). What is faked: the list is useClientList over sample
 * users paged here (the server pages them in the app), and useBatch's `send` answers POST /users/bulk-action from
 * memory: Resend invitation skips who already joined (the result dialog says why), Delete removes the rows, and All
 * that match answers a background run, as the server does. The panel lists the requests the client would send.
 */
interface DemoUser {
  uuid: string
  name: string
  email: string
  branch: string
  role: string
  status: 'Active' | 'Invited' | 'Inactive'
}
const SEED: DemoUser[] = [
  { uuid: 'u1', name: 'Amina Juma', email: 'amina@kilima.example', branch: 'Head Office', role: 'Owner', status: 'Active' },
  { uuid: 'u2', name: 'Omari Mwinyi', email: 'omari@kilima.example', branch: 'Arusha Branch', role: 'Admin', status: 'Active' },
  { uuid: 'u3', name: 'Rehema Mrema', email: 'rehema@kilima.example', branch: 'Moshi Branch', role: 'Viewer', status: 'Invited' },
  { uuid: 'u4', name: 'Baraka Mushi', email: 'baraka@kilima.example', branch: 'Arusha Branch', role: 'Viewer', status: 'Invited' },
  { uuid: 'u5', name: 'Neema Kileo', email: 'neema@kilima.example', branch: 'Mwanza Branch', role: 'Editor', status: 'Active' },
  { uuid: 'u6', name: 'Juma Hassan', email: 'juma@kilima.example', branch: 'Kariakoo Branch', role: 'Viewer', status: 'Inactive' },
  { uuid: 'u7', name: 'Zawadi Lyimo', email: 'zawadi@kilima.example', branch: 'Mlimani City Branch', role: 'Admin', status: 'Invited' },
  { uuid: 'u8', name: 'Saidi Mollel', email: 'saidi@kilima.example', branch: 'Arusha Warehouse', role: 'Editor', status: 'Active' },
]
const demoUsers = ref<DemoUser[]>(SEED.map((m) => ({ ...m })))

const q = ref('')
const client = useClientList<DemoUser>({
  noun: 'users',
  rows: demoUsers,
  query: q,
  search: (r, s) => `${r.name} ${r.email} ${r.branch}`.toLowerCase().includes(s),
  sorts: [{ value: 'name', label: 'Name', get: (r) => r.name }],
  fields: [
    { key: 'status', label: 'Status', type: 'select', options: ['Active', 'Invited', 'Inactive'].map((v) => ({ value: v, label: v })), get: (r) => r.status },
    { key: 'branch', label: 'Branch', type: 'text', get: (r) => r.branch },
  ],
})

/* a stand-in for useListQuery's paging: five rows a page, the total is every row that matches */
const page = ref(1)
const perPage = ref(5)
watch([q, client.filters], () => (page.value = 1))
const matching = client.rows
const shown = computed(() => matching.value.slice((page.value - 1) * perPage.value, page.value * perPage.value))
const meta = computed(() => {
  const total = matching.value.length
  return { total, per_page: perPage.value, current_page: page.value, last_page: Math.max(1, Math.ceil(total / perPage.value)), from: total ? (page.value - 1) * perPage.value + 1 : 0, to: Math.min(page.value * perPage.value, total) }
})
const list = {
  ...client,
  rows: shown,
  meta,
  page,
  perPage,
  goToPage: (n: number) => (page.value = n),
  setPerPage: (n: number) => {
    perPage.value = n
    page.value = 1
  },
}

/* the requests the client would send, newest first */
const log = reactive<{ id: number; body: string; answer: string }[]>([])
let seq = 0

/* POST /users/bulk-action, answered here: ids are done at once, All that match runs in the background */
async function send(req: BatchRequest): Promise<BatchAnswer> {
  await new Promise((r) => setTimeout(r, 450))
  let answer: BatchAnswer
  if (req.mode === 'filter') answer = { run: { uuid: 'run-demo', title: `${req.label} · users` } }
  else {
    const rows = demoUsers.value.filter((m) => req.ids!.includes(m.uuid))
    const skip = (m: DemoUser) => (req.action === 'reinvite' && m.status !== 'Invited' ? 'Already joined' : req.action === 'delete' && m.role === 'Owner' ? 'The owner cannot be deleted' : req.action === 'deactivate' && m.role === 'Owner' ? 'The owner stays active' : '')
    const skipped = rows.filter(skip).map((m) => ({ uuid: m.uuid, label: m.name, reason: skip(m) }))
    const done = rows.filter((m) => !skip(m))
    if (req.action === 'delete') demoUsers.value = demoUsers.value.filter((m) => !done.includes(m))
    if (req.action === 'deactivate') done.forEach((m) => (m.status = 'Inactive'))
    answer = { done: done.length, skipped }
  }
  log.unshift({ id: ++seq, body: JSON.stringify(req), answer: JSON.stringify(answer) })
  if (log.length > 4) log.pop()
  return answer
}

const batch = useBatch(list, {
  endpoint: '/users',
  noun: 'users',
  actions: [
    { key: 'deactivate', label: 'Deactivate', icon: 'UserX', confirm: 'They can no longer sign in until they are made active again.' },
    { key: 'reinvite', label: 'Resend invitation', icon: 'Send' },
    { key: 'delete', label: 'Delete', icon: 'Trash2', danger: true, typeYes: true },
  ],
  send,
  openRun: () => toast('A background run opens its page', { description: 'In the app: My exports and reports, with its progress and result.', icon: 'Hourglass' }),
})

const tone = (s: DemoUser['status']) => (s === 'Active' ? 'success' : s === 'Invited' ? 'warning' : 'secondary')
const cols: ListColumn<DemoUser>[] = [
  { key: 'name', label: 'Name', identity: true, priority: 1, min: 200, sort: 'name', text: (r) => r.name },
  { key: 'role', label: 'Role', priority: 3, min: 110, fold: 'badge', text: (r) => r.role },
  { key: 'branch', label: 'Branch', priority: 4, min: 160, fold: 'meta', text: (r) => r.branch },
  { key: 'status', label: 'Status', status: true, priority: 2, min: 100, text: (r) => r.status, variant: (r) => tone(r.status) },
]
const reset = () => {
  batch.stop()
  demoUsers.value = SEED.map((m) => ({ ...m }))
}
</script>

<template>
  <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,18rem)]">
    <ListCard v-model:search="q" :list="list" :refresh="false" :per-page-options="[5, 10]" placeholder="Search users">
      <ListRows :list="list" :rows="shown" :columns="cols" :row-key="(r) => r.uuid" :base-meta="(r) => r.email" empty="No users match." />
    </ListCard>
    <div class="grid min-w-0 content-start gap-2 rounded-lg border bg-muted/30 p-2">
      <div class="flex items-center justify-between px-1">
        <p class="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Requests the client sends</p>
        <button type="button" class="text-xs text-primary hover:underline" @click="reset">Reset rows</button>
      </div>
      <ol class="grid gap-1">
        <li v-for="r in log" :key="r.id" class="grid gap-1 rounded-md bg-background px-2 py-1.5 font-mono text-[11px]">
          <span class="break-all">POST /users/bulk-action {{ r.body }}</span>
          <span class="break-all text-muted-foreground">→ {{ r.answer }}</span>
        </li>
        <li v-if="!log.length" class="px-2 py-3 text-center text-xs text-muted-foreground">Turn on Batch, tick a few users and pick an action. Try Resend invitation on Amina Juma (skipped), or All that match.</li>
      </ol>
    </div>
  </div>
</template>
