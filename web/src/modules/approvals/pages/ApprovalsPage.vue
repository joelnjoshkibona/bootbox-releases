<script setup lang="ts">
import { ApprovalSteps, REQUEST_STATUS, type ApprovalRequest } from '@/components/app/approvals'
import { ListCard, ListRows, type ListColumn, type QuickTab } from '@/components/app/list-card'
import { useTabQuery } from '@/components/app/module-page'
import { EmptyState } from '@/components/app/states'
import { StatusPill } from '@/components/app/status-pill'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Tooltip } from '@/components/ui/tooltip'
import { useListQuery } from '@/app/composables/useListQuery'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { api } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { payload } from '@/app/lib/payload'
import { useAuthStore } from '@/app/stores/auth'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { agoText } from '@/modules/approvals/pages/ago'
import type { InboxExtra, InboxScope, RequestRow } from '@/modules/approvals/pages/approvals'
import { useDecide } from '@/modules/approvals/pages/useDecide'
import AskedOfYou from '@/modules/approvals/pages/AskedOfYou.vue'

/*
 * /:org/approvals (prototype ApprovalsPage): one ListCard with the quick tabs Waiting for me / My requests /
 * All (My locations for users who are not Owner or Admin), kept in ?tab=. Rows are ListRows: identity = what is
 * asked, the number folds to a title badge, status folds right, the rest into the meta line. Approve and Reject sit on
 * the rows the signed-in user can act on. Requests are raised by the actions themselves, so there is no New request.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { decide } = useDecide()
usePageTitle(() => t('requests.title'))   // the top bar says Approvals, not the menu leaf's Inbox (prototype)

const tab = useTabQuery(['waiting', 'mine', 'all'])
const extra = ref<InboxExtra>({})
const LS = useListQuery<RequestRow>('/requests/list', {
  noun: t('requests.noun'),
  sorts: [
    { value: 'created_at', label: t('requests.sorts.submitted') },
    { value: 'number', label: t('requests.sorts.number') },
  ],
  defaultSort: 'created_at',
  defaultOrder: 'desc',
  perPage: 25,
  fetcher: async (endpoint, query, signal) => {
    const q = { ...query, params: { ...(query.params as Record<string, unknown>), scope: tab.value as InboxScope } }
    const res = payload<{ data: RequestRow[] } & InboxExtra>(await api(endpoint, { query: q, signal }))
    extra.value = { counts: res.counts, see_all: res.see_all }
    return res
  },
})
watch(tab, () => void LS.load())

const tabs = computed<QuickTab[]>(() => [
  { value: 'waiting', label: t('requests.tabs.waiting'), count: extra.value.counts?.waiting ?? null },
  { value: 'mine', label: t('requests.tabs.mine'), count: extra.value.counts?.mine ?? null },
  { value: 'all', label: extra.value.see_all === false ? t('requests.tabs.myLocations') : t('requests.tabs.all') },
])

const ago = (at: string) => agoText(t, at)
/* Priority columns (prototype `cols`) */
const columns = computed<ListColumn<RequestRow>[]>(() => [
  { key: 'what', label: t('requests.columns.request'), identity: true, priority: 1, min: 240, text: (r) => `${r.type.name}: ${r.subject.label}` },
  { key: 'no', label: t('requests.columns.number'), priority: 4, min: 110, fold: 'badge', mono: true, sort: 'number', text: (r) => r.number, variant: () => 'outline' },
  { key: 'who', label: t('requests.columns.requester'), priority: 3, min: 140, fold: 'meta', text: (r) => r.requester.name },
  { key: 'loc', label: t('requests.columns.location'), priority: 5, min: 130, fold: 'meta', text: (r) => r.location?.name ?? '' },
  { key: 'at', label: t('requests.columns.submitted'), priority: 6, min: 120, fold: 'meta', sort: 'created_at', muted: true, text: (r) => ago(r.created_at) },
  { key: 'steps', label: t('requests.columns.steps'), priority: 7, min: 150, fold: 'meta', text: () => '' },
  { key: 'status', label: t('requests.columns.status'), status: true, priority: 2, min: 120, text: (r) => t(`approvals.status.${r.status}`) },
])

/** The compact step dots read only the states. */
const dots = (r: RequestRow): ApprovalRequest => ({ id: r.uuid, number: r.number, status: r.status, currentStep: r.current_step, steps: r.step_states.map((state) => ({ name: '', rule: '', state, need: 0, got: 0, users: [], decisions: [] })) })
const canAct = (r: RequestRow) => r.can_act && !auth.viewAs
const open = (r: RequestRow) => void router.push(orgPath(String(route.params.org), `/approvals/${r.uuid}`))
const quick = (r: RequestRow, mode: 'approve' | 'reject') => decide(r.uuid, mode, () => void LS.load())
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div>
      <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('requests.title') }}</h2>
      <p class="text-sm text-muted-foreground">{{ t('requests.subtitle') }}</p>
    </div>
    <AskedOfYou />
    <div v-if="LS.error.value && !LS.rows.value.length" class="grid justify-items-center gap-2 rounded-xl border border-dashed p-10 text-center" role="alert">
      <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('requests.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="LS.load()">{{ t('requests.retry') }}</Button>
    </div>
    <ListCard v-else v-model:quick="tab" :list="LS" :tabs="tabs">
      <ListRows v-if="LS.rows.value.length" :list="LS" :rows="LS.rows.value" :columns="columns" :row-key="(r) => r.uuid" :actions-width="72" @open="open($event)">
        <template #icon="{ row }"><span class="grid h-10 w-10 place-items-center rounded-lg bg-primary/10 text-primary"><Icon :name="row.type.icon" :size="17" /></span></template>
        <template #cell-steps="{ row }"><ApprovalSteps :request="dots(row)" compact /></template>
        <template #cell-status="{ row }"><StatusPill :status="row.status" :map="REQUEST_STATUS" /></template>
        <template #actions="{ row }">
          <template v-if="canAct(row)">
            <Tooltip :content="t('approvals.reject')"><Button size="icon-sm" variant="outline" :aria-label="t('requests.rejectNo', { no: row.number })" @click="quick(row, 'reject')"><Icon name="X" :size="15" /></Button></Tooltip>
            <Tooltip :content="t('approvals.approve')"><Button size="icon-sm" :aria-label="t('requests.approveNo', { no: row.number })" @click="quick(row, 'approve')"><Icon name="Check" :size="15" /></Button></Tooltip>
          </template>
        </template>
      </ListRows>
      <EmptyState v-else variant="list" icon="Stamp" :title="tab === 'waiting' && !LS.search.value && !LS.activeCount.value ? t('requests.empty.waiting') : t('requests.empty.noMatch')" />
    </ListCard>
  </div>
</template>
