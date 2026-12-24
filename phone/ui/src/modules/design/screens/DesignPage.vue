<script lang="ts">
import { reactive } from 'vue'

// The hidden space's state outlives the page, like a module's own would: leaving the page locks it (guardHiddenSpace).
const space = reactive({ passphrase: '', open: false })
let guarded = false
</script>

<script setup lang="ts">
import { toast } from '@/components/app/toast'
import AmountField from '@/components/ui/AmountField.vue'
import Btn from '@/components/ui/Btn.vue'
import ChoiceSheet from '@/components/ui/ChoiceSheet.vue'
import Composer from '@/components/ui/Composer.vue'
import FirstRun, { type FirstRunStep } from '@/components/ui/FirstRun.vue'
import HoldBtn from '@/components/ui/HoldBtn.vue'
import Header from '@/components/ui/Header.vue'
import { Icon } from '@/components/ui/icon'
import MessageBubble, { type BubbleStatus } from '@/components/ui/MessageBubble.vue'
import MessageDetails, { type DetailsMessage } from '@/components/ui/MessageDetails.vue'
import PassphraseFields from '@/components/ui/PassphraseFields.vue'
import RecoveryKey from '@/components/ui/RecoveryKey.vue'
import Sheet from '@/components/ui/Sheet.vue'
import SwipeRow from '@/components/ui/SwipeRow.vue'
import { guardHiddenSpace, tryOpen } from '@/app/lib/hiddenSpace'
import { onBeforeUnmount, ref } from 'vue'
import { useRouter } from 'vue-router'

/*
 * The Design page (development and debug builds only): the shell's pieces that no Bootbox screen uses yet, each live with
 * the kit's demo data (Amina, Omari, Rehema at Kilima Retail), so a product sees what it can build with. Like the web's
 * Design page it is a developer reference: its words are English only and are not translated.
 *
 *  - A conversation: MessageBubble (Sending, Sent, Delivered, Not sent with Retry), MessageDetails on a tap, Composer
 *    (the SIM chip, the SMS parts counter).
 *  - A list whose rows swipe: SwipeRow, one action per side, the row's menu on a long press.
 *  - Steps that matter: a request swiped to decide (the swipe only opens its sheet), approving it with a press and hold
 *    (HoldBtn), and an amount typed on the pad (AmountField).
 *  - A question with one choice: ChoiceSheet.
 *  - A first run that asks for each permission at the moment of need: FirstRun.
 *  - A hidden space: PassphraseFields, RecoveryKey shown once, then the passphrase typed into search opens it (tryOpen),
 *    and leaving the page locks it (guardHiddenSpace).
 */
const router = useRouter()

/* ---- a conversation */
interface Msg { id: number; dir: 'in' | 'out'; body: string; status: BubbleStatus; ts: number }
const now = Date.now()
const thread = ref<Msg[]>([
  { id: 1, dir: 'in', body: 'Habari Amina, the delivery for Kilima Retail is at the gate.', status: 'received', ts: now - 3_600_000 },
  { id: 2, dir: 'out', body: 'Thank you Omari, Rehema will sign for it.', status: 'delivered', ts: now - 3_400_000 },
  { id: 3, dir: 'out', body: 'Please send the count sheet too.', status: 'failed', ts: now - 600_000 },
])
const draft = ref('')
const sim = ref('SIM 1')
const sending = ref(false)
const details = ref<DetailsMessage | null>(null)
const hhmm = (ts: number) => new Date(ts).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })

function deliver(m: Msg) {
  m.status = 'sending'
  setTimeout(() => (m.status = 'sent'), 600)
  setTimeout(() => (m.status = 'delivered'), 1500)
}
function send() {
  const body = draft.value.trim()
  if (!body) return
  thread.value.push({ id: Date.now(), dir: 'out', body, status: 'queued', ts: Date.now() })
  draft.value = ''
  deliver(thread.value[thread.value.length - 1]) // the reactive copy, so its status changes show
}
function retry(m: Msg) {
  deliver(m)
}
function open(m: Msg) {
  details.value = { direction: m.dir, status: m.status, ts: m.ts, sent_at: m.dir === 'out' ? m.ts : m.ts - 4000, delivered_at: m.status === 'delivered' ? m.ts + 2000 : null, parts: { total: m.body.length > 160 ? 2 : 1 } }
}

/* ---- rows that swipe */
const names = ref(['Amina Juma', 'Omari Said', 'Rehema Mushi'])

/* Steps that matter: Rehema's expense waits for Amina; a swipe opens its sheet, approving is a hold */
const expense = ref<{ note: string; amount: number; state: 'waiting' | 'approved' | 'declined' }>({ note: 'Night guard tip', amount: 2000, state: 'waiting' })
const asked = ref<'approve' | 'decline' | null>(null)
const amount = ref(30000)
function decideExpense(yes: boolean) {
  expense.value.state = yes ? 'approved' : 'declined'
  asked.value = null
  toast(yes ? 'Approved: paid from the cash drawer' : 'Declined', '', yes ? 'Check' : 'X')
}
function swiped(name: string, side: 'left' | 'right') {
  if (side === 'right') names.value = names.value.filter((p) => p !== name)
  toast(side === 'right' ? `${name} archived` : `${name} marked as read`, '', side === 'right' ? 'Archive' : 'CheckCheck')
}

/* ---- a question with one choice */
const blocking = ref(false)
function block(moveOld: boolean) {
  blocking.value = false
  toast('Omari Said is blocked', moveOld ? 'The earlier messages moved to Blocked too.' : 'The earlier messages stay where they are.', 'Ban')
}

/* ---- a first run */
const steps: FirstRunStep[] = [
  { key: 'notifications', icon: 'BellRing', title: 'Know when something needs you', text: 'Notifications tell you when a request waits for your decision, even with the app closed.', action: 'Allow notifications', later: true, note: 'Without them you see requests when you open the app. You can allow them later in Profile.' },
  { key: 'battery', icon: 'BatteryCharging', title: 'Keep working in the background', text: 'So the phone does not stop the app while it sends what you saved offline.', action: 'Allow background work', later: true },
  { key: 'done', icon: 'CircleCheck', title: 'You are ready', text: 'Everything else is asked for when a page first needs it.', action: 'Start' },
]
const runAt = ref<number | null>(null)
const runNote = ref('')
function act() {
  runNote.value = ''
  if (runAt.value === null) return
  if (runAt.value >= steps.length - 1) runAt.value = null
  else runAt.value++
}
function later() {
  const step = runAt.value === null ? null : steps[runAt.value]
  if (step?.note) runNote.value = step.note
  if (runAt.value !== null) runAt.value = Math.min(runAt.value + 1, steps.length - 1)
}

/* ---- a hidden space */
const recovery = ref('')
const search = ref('')
function setPassphrase(p: string) {
  space.passphrase = p
  recovery.value = Array.from({ length: 4 }, () => Math.random().toString(36).slice(2, 6).toUpperCase()).join('-')
}
async function searchFor() {
  const opened = await tryOpen(search.value, async (w) => !!space.passphrase && w === space.passphrase)
  if (opened) space.open = true
  else toast(`No results for “${search.value.trim()}”`, '', 'Search')
  search.value = ''
}
if (!guarded) {
  guardHiddenSpace(router, { routes: new Set(['design']), isOpen: () => space.open, lock: () => (space.open = false), home: '/' })
  guarded = true
}
onBeforeUnmount(() => (space.open = false))

const SECTION = 'px-1 pb-1.5 pt-4 text-xs font-semibold uppercase tracking-wide text-muted-foreground'
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header title="Design" pushed hide-search :parent="`/${String($route.params.org)}/profile`" />
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="p-3" :style="{ paddingBottom: 'calc(32px + var(--sa-bottom))' }" data-testid="design">
        <p class="rounded-xl border bg-card p-4 text-sm text-muted-foreground">The shell's pieces that no Bootbox screen uses yet, live. Development and debug builds only.</p>

        <p :class="SECTION">A conversation</p>
        <section class="overflow-hidden rounded-xl border bg-card" data-testid="design-conversation">
          <div class="space-y-2 p-3">
            <MessageBubble v-for="m in thread" :key="m.id" :dir="m.dir" :body="m.body" :time="hhmm(m.ts)" :status="m.status" @retry="retry(m)" @click="open(m)" />
          </div>
          <Composer v-model="draft" :sim="sim" :sending="sending" placeholder="Write to Omari" @send="send" @sim="sim = sim === 'SIM 1' ? 'SIM 2' : 'SIM 1'" />
        </section>
        <p class="px-1 pt-1 text-xs text-muted-foreground">Tap a message for its details. Not sent has Retry. The chip changes the SIM; the counter shows the SMS parts.</p>

        <p :class="SECTION">Rows that swipe</p>
        <section class="divide-y overflow-hidden rounded-xl border bg-card" data-testid="design-swipe">
          <SwipeRow v-for="p in names" :key="p" :left="{ label: 'Read', icon: 'CheckCheck' }" :right="{ label: 'Archive', icon: 'Archive' }" @swipe="swiped(p, $event)" @open="toast(`Open ${p}`, '', 'MessageSquare')" @menu="toast(`${p}: the row's menu`, 'Every swipe action is also in it.', 'Ellipsis')">
            <div class="flex items-center gap-3 px-4 py-3"><Icon name="CircleUser" :size="22" class="text-muted-foreground" /><span class="text-sm font-medium">{{ p }}</span></div>
          </SwipeRow>
          <p v-if="!names.length" class="p-4 text-sm text-muted-foreground">All archived. <button type="button" class="font-medium text-primary" @click="names = ['Amina Juma', 'Omari Said', 'Rehema Mushi']">Bring them back</button></p>
        </section>

        <p :class="SECTION">Steps that matter</p>
        <section class="overflow-hidden rounded-xl border bg-card" data-testid="design-decide">
          <SwipeRow v-if="expense.state === 'waiting'" :left="{ label: 'Approve', icon: 'Check', tone: 'success', decides: true }" :right="{ label: 'Decline', icon: 'X', tone: 'destructive', decides: true }" @decide="asked = $event === 'left' ? 'approve' : 'decline'" @open="asked = 'approve'" @menu="asked = 'approve'">
            <div class="flex items-center gap-3 px-4 py-3"><Icon name="Coins" :size="20" class="text-warning" /><span class="min-w-0 flex-1 text-sm font-medium">{{ expense.note }} · Rehema</span><span class="text-sm font-semibold tabular-nums">TZS 2,000</span></div>
          </SwipeRow>
          <p v-else class="p-4 text-sm text-muted-foreground">{{ expense.state === 'approved' ? 'Approved.' : 'Declined.' }} <button type="button" class="font-medium text-primary" @click="expense.state = 'waiting'">Again</button></p>
          <div class="border-t p-3"><p class="mb-1.5 text-xs font-medium text-muted-foreground">Amount</p><AmountField v-model="amount" label="Amount" currency="TZS" :max="100000" testid="design-amount" /></div>
        </section>
        <p class="px-1 pt-1 text-xs text-muted-foreground">Swipe the expense: it only opens its sheet, and approving is a press and hold, or a tap that asks first. The amount opens the pad.</p>
        <Sheet :open="!!asked" :title="expense.note" sub="TZS 2,000 · by Rehema" @close="asked = null">
          <p class="px-4 pb-4 text-sm text-muted-foreground">{{ asked === 'approve' ? 'Approving pays it from the cash drawer. Press and hold, or tap to be asked.' : 'Decline it, or close to keep it waiting.' }}</p>
          <template #footer>
            <div class="grid grid-cols-2 items-center gap-2"><Btn :v="asked === 'decline' ? 'destructive' : 'outline'" @click="decideExpense(false)">Decline</Btn><HoldBtn label="Hold to approve" icon="Check" :ask="{ title: 'Approve TZS 2,000?', text: 'Night guard tip, paid from the cash drawer.', action: 'Approve' }" @done="decideExpense(true)" /></div>
          </template>
        </Sheet>

        <p :class="SECTION">A question with one choice</p>
        <section class="rounded-xl border bg-card p-3" data-testid="design-choice"><Btn full v="destructive-outline" @click="blocking = true">Block Omari Said</Btn></section>

        <p :class="SECTION">A first run</p>
        <section class="rounded-xl border bg-card p-3" data-testid="design-first-run"><Btn full v="outline" @click="runAt = 0">Walk through the first run</Btn></section>

        <p :class="SECTION">A hidden space</p>
        <section class="space-y-3 rounded-xl border bg-card p-3" data-testid="design-hidden">
          <template v-if="!space.passphrase">
            <p class="text-sm text-muted-foreground">No menu shows it. Choose its passphrase:</p>
            <PassphraseFields action="Make the hidden space" @submit="setPassphrase" />
          </template>
          <RecoveryKey v-else-if="recovery" :value="recovery" @done="recovery = ''" />
          <template v-else-if="!space.open">
            <p class="text-sm text-muted-foreground">Type the passphrase into search to open it; anything else is an ordinary search.</p>
            <form class="flex gap-2" @submit.prevent="searchFor">
              <input v-model="search" type="search" class="min-w-0 flex-1 rounded-lg border bg-background px-3 py-2 text-sm" placeholder="Search" aria-label="Search" data-testid="design-search" />
              <Btn size="md" @click="searchFor">Search</Btn>
            </form>
          </template>
          <div v-else class="flex items-center gap-3" data-testid="design-hidden-open">
            <Icon name="LockOpen" :size="20" class="text-primary" />
            <p class="flex-1 text-sm">The hidden space is open. Leaving this page locks it.</p>
            <Btn size="md" v="outline" @click="space.open = false">Lock</Btn>
          </div>
        </section>
      </div>
    </div>

    <MessageDetails :open="!!details" :message="details" :sim="sim" who="Omari Said" @close="details = null" />
    <ChoiceSheet :open="blocking" title="Block Omari Said?" text="Their new messages go to Blocked." choice="Also move the earlier messages" action="Block" tone="destructive" @close="blocking = false" @confirm="block" />
    <FirstRun v-if="runAt !== null" :steps="steps" :index="runAt" :note="runNote" @act="act" @later="later" />
  </div>
</template>
