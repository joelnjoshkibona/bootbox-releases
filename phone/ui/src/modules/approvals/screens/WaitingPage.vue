<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import type { ListResponse } from '@/app/composables/useListQuery'
import type { InboxExtra, InboxScope, RequestRow } from '@/modules/approvals/pages/approvals'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useDecideRequest } from '@/app/lib/useDecideRequest'
import { go, hasPage } from '@/app/lib/nav'
import { useMe } from '@/app/lib/session'
import { usePagedList } from '@/app/lib/usePagedList'
import { useWaiting } from '@/app/lib/waiting'
import DecideSheet from '@/modules/approvals/sheets/DecideSheet.vue'
import Btn from '@/components/ui/Btn.vue'
import Header from '@/components/ui/Header.vue'
import ListState from '@/components/ui/ListState.vue'
import LoadMore from '@/components/ui/LoadMore.vue'
import Pill from '@/components/ui/Pill.vue'
import Seg from '@/components/ui/Seg.vue'
import { agoText, waitingItems, type WaitingItem } from './waitingItems'
import { approvalsApi, type Delegation } from '@/modules/approvals/pages/approvals'
import DelegationAsk from './DelegationAsk.vue'
import { stepOf } from './delegationBits'

/*
 * Waiting for you (prototype Waiting): one card per request, decided on the spot: Decline (asks for the
 * reason) and Approve. Tabs: Waiting for me, My requests, All (My locations for users who may not see everyone), kept
 * in ?tab=. A request that names a record (a quote, a user) opens that record, the others open the request; your own
 * requests (My requests) are rows that open the request, with the step it is at, so you can remind or cancel it. A
 * delegation asked of you is a card on top of Waiting for me, with Decline and Accept; the header opens Delegations.
 * The count on the drawer is set here after every load and decision.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const { auth } = useMe()
const { setWaiting } = useWaiting()
const { decide, busy } = useDecideRequest()

const TABS: InboxScope[] = ['waiting', 'mine', 'all']
const tab = computed<InboxScope>(() => (TABS.includes(route.query.tab as InboxScope) ? (route.query.tab as InboxScope) : 'waiting'))
const extra = ref<InboxExtra>({})

const L = usePagedList<RequestRow>('/requests/list', {
  sort: 'created_at',
  order: 'desc',
  perPage: 20,
  fetcher: async (endpoint, query, signal) => {
    const q = { ...query, params: { ...(query.params as Record<string, unknown>), scope: tab.value } }
    const res = payload<ListResponse<RequestRow> & InboxExtra>(await api(endpoint, { query: q, signal }))
    extra.value = { counts: res.counts, see_all: res.see_all }
    return res
  },
})
async function load() {
  await L.load()
  syncBadge()
}
/** The drawer's count is what waits for this user, whichever tab is open. */
function syncBadge() {
  const n = extra.value.counts?.waiting
  if (typeof n === 'number') setWaiting(n)
}
/* the delegations asked of this user: no permission is needed to be asked */
const asked = ref<Delegation[]>([])
async function loadAsked() {
  try {
    asked.value = (await approvalsApi.myDelegations()).filter((d) => d.can_answer)
  } catch {
    asked.value = []
  }
}
onMounted(() => {
  void load()
  void loadAsked()
})
watch(tab, load)

const tabs = computed(() => [
  { id: 'waiting', label: t('phone.waiting.tabWaiting'), count: (extra.value.counts?.waiting ?? 0) + asked.value.length || undefined },
  { id: 'mine', label: t('requests.tabs.mine'), count: extra.value.counts?.mine },
  { id: 'all', label: extra.value.see_all === false ? t('requests.tabs.myLocations') : t('requests.tabs.all') },
])
const items = computed(() => waitingItems(L.rows.value, tab.value === 'waiting', hasPage))
const empty = computed(() => !items.value.length && !(tab.value === 'waiting' && asked.value.length))
const emptyTitle = computed(() => (tab.value === 'waiting' ? t('phone.waiting.emptyTitle') : tab.value === 'mine' ? t('phone.waiting.emptyMine') : t('requests.empty.noMatch')))
const emptyText = computed(() => (tab.value === 'waiting' ? t('phone.waiting.emptyText') : tab.value === 'mine' ? t('phone.waiting.emptyMineText') : undefined))

const STATUS_TONE: Record<string, 'success' | 'warning' | 'destructive' | 'muted'> = { approved: 'success', rejected: 'destructive', canceled: 'muted', submitted: 'warning', in_review: 'warning', draft: 'muted' }
const canAct = (i: WaitingItem) => !!i.request?.can_act && !auth.viewAs
/* your own request opens the request itself: where it is, and Send a reminder now or Cancel request */
const open = (i: WaitingItem) => go(tab.value === 'mine' && i.request ? `/approvals/${i.request.uuid}` : i.to)
const stepLine = (r: RequestRow) => {
  const s = stepOf(r.step_states)
  return [r.type.name, agoText(r.created_at, t), s.of ? t('phone.usersAndApprovals.requests.step', s) : ''].filter(Boolean).join(' · ')
}

const reject = ref<WaitingItem | null>(null)
async function approve(i: WaitingItem) {
  if (!i.request) return
  if (await decide(i.request.uuid, 'approve', '', i.request.current_step)) await load()
}
async function rejectWith(comment: string) {
  const i = reject.value
  if (!i?.request) return
  if (await decide(i.request.uuid, 'reject', comment, i.request.current_step)) {
    reject.value = null
    await load()
  }
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('phone.drawer.items.waiting')" hide-search>
      <template #right><button type="button" class="press grid h-9 w-9 place-items-center rounded-full" :aria-label="t('phone.usersAndApprovals.delegations.title')" data-testid="waiting-delegations" @click="go('/delegations')"><Icon name="Forward" :size="20" /></button></template>
    </Header>
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="sticky top-0 z-10 border-b bg-background px-3 py-2.5"><Seg :model-value="tab" :tabs="tabs" @update:model-value="(id) => router.replace({ query: id === 'waiting' ? {} : { tab: id } })" /></div>
      <div class="px-4 pb-6 pt-4">
        <ListState :loading="L.loading.value" :failed="L.failed.value" :empty="empty" empty-icon="CircleCheck" :empty-title="emptyTitle" :empty-text="emptyText" :failed-text="t('requests.loadFailed')" :skeletons="3" skeleton-height="h-[132px]" @retry="load">
          <div v-if="tab === 'waiting' && asked.length" class="mb-3 space-y-3"><DelegationAsk v-for="d in asked" :key="d.uuid" :d="d" @answered="loadAsked" /></div>
          <div v-if="tab === 'mine' && items.length" class="mb-3 divide-y overflow-hidden rounded-xl border bg-card">
            <button v-for="i in items" :key="i.key" type="button" class="press flex w-full items-center gap-3 px-4 py-3 text-left" :data-request="i.request?.number" :data-testid="`waiting-${i.key}`" @click="open(i)">
              <span class="grid h-9 w-9 shrink-0 place-items-center rounded-md bg-muted"><Icon :name="i.icon" :size="18" class="text-muted-foreground" /></span>
              <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ i.label }}</span><span class="block break-words text-xs text-muted-foreground">{{ i.request ? stepLine(i.request) : i.sub }}</span></span>
              <Pill v-if="i.request" :tone="STATUS_TONE[i.request.status] ?? 'muted'">{{ t(`approvals.status.${i.request.status}`) }}</Pill>
            </button>
          </div>
          <div v-for="i in tab === 'mine' ? [] : items" :key="i.key" class="rise mb-3 rounded-xl border bg-card p-4" :data-testid="`waiting-${i.key}`">
            <button type="button" class="press -m-1 flex w-[calc(100%+8px)] items-start gap-3 rounded-md p-1 text-left" :aria-label="t('requests.waiting.open', { no: i.request?.number ?? i.label })" @click="open(i)">
              <span class="grid h-9 w-9 shrink-0 place-items-center rounded-md bg-warning/15 text-warning"><Icon :name="i.icon" :size="20" /></span>
              <span class="min-w-0 flex-1">
                <span class="flex flex-wrap items-center gap-1.5"><Pill tone="warning">{{ i.pill }}</Pill><Pill v-if="i.request && tab !== 'waiting'" :tone="STATUS_TONE[i.request.status] ?? 'muted'">{{ t(`approvals.status.${i.request.status}`) }}</Pill></span>
                <span class="mt-1.5 block text-sm font-semibold leading-snug">{{ i.label }}</span>
                <span class="mt-0.5 block text-sm text-muted-foreground">{{ i.sub }}</span>
                <span v-if="i.request && tab !== 'waiting'" class="mt-0.5 block text-xs text-muted-foreground">{{ i.request.number }} · {{ i.request.requester.name }}</span>
              </span>
            </button>
            <div v-if="canAct(i)" class="mt-4 grid grid-cols-2 gap-2">
              <Btn v="outline" size="md" :disabled="!!busy" @click="reject = i">{{ t('phone.waiting.decline') }}</Btn>
              <Btn size="md" :disabled="!!busy" @click="approve(i)">{{ t('approvals.approve') }}</Btn>
            </div>
          </div>
          <LoadMore :show="L.hasMore()" :loading="L.loadingMore.value" @more="L.more" />
        </ListState>
      </div>
    </div>
    <DecideSheet :open="!!reject" mode="reject" :number="reject?.request?.number ?? ''" :sub="reject?.label" :busy="!!busy" @close="reject = null" @confirm="rejectWith" />
  </div>
</template>
