<script setup lang="ts">
import { ListCard, ListRows, type ListColumn } from '@/components/app/list-card'
import { EmptyState } from '@/components/app/states'
import { StatusPill } from '@/components/app/status-pill'
import type { StatusMap } from '@/components/app/status-pill'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { useListQuery } from '@/app/composables/useListQuery'
import { openModal } from '@/app/composables/useModal'
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { initials } from '@/components/app/approvals'
import { fmtDay } from '@/modules/approvals/pages/ago'
import { approvalsApi, type Delegation } from '@/modules/approvals/pages/approvals'
import NewDelegationDialog from '@/modules/approvals/pages/NewDelegationDialog.vue'
import AskedOfYou from '@/modules/approvals/pages/AskedOfYou.vue'

/*
 * /:org/delegations (prototype DelegationsPage): one ListCard. Identity = who approves for whom; the
 * request types, the dates and the reason fold into the meta line; status (Active / Upcoming / Expired) folds right.
 * End now ends an active or upcoming delegation (Owner, Admin, the user who delegated, or the delegate). A
 * new one is asked of the delegate (Asked), who accepts or declines it above the list. Search, sort and filters are in
 * the link.
 */
const { t, locale } = useI18n()
const auth = useAuthStore()
const orgs = useOrgStore()

const LS = useListQuery<Delegation>('/approval-delegations/list', {
  noun: t('delegations.noun'),
  sorts: [
    { value: 'starts', label: t('delegations.sorts.starts') },
    { value: 'ends', label: t('delegations.sorts.ends') },
  ],
  defaultSort: 'starts',
  defaultOrder: 'desc',
  perPage: 25,
})

const STATE: StatusMap = {
  requested: { label: 'delegations.state.requested', cls: 'bg-c3/15', dot: 'bg-c3' },
  declined: { label: 'delegations.state.declined', cls: 'bg-muted text-muted-foreground', dot: 'bg-destructive/70' },
  active: { label: 'delegations.state.active', cls: 'bg-c1/15', dot: 'bg-c1' },
  upcoming: { label: 'delegations.state.upcoming', cls: 'bg-c3/15', dot: 'bg-c3' },
  expired: { label: 'delegations.state.expired', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/60' },
}
const day = (iso: string) => fmtDay(iso, locale.value)
const typesText = (d: Delegation) => (d.types.length ? d.types.map((x) => x.name).join(', ') : t('delegations.allTypes'))
/* Priority columns (prototype `cols`) */
const columns = computed<ListColumn<Delegation>[]>(() => [
  { key: 'who', label: t('delegations.columns.delegation'), identity: true, priority: 1, min: 260, text: (d) => t('delegations.approvesFor', { to: d.to.name, from: d.from.name }) },
  { key: 'for', label: t('delegations.columns.for'), priority: 4, min: 170, fold: 'meta', text: typesText },
  { key: 'when', label: t('delegations.columns.when'), priority: 3, min: 200, fold: 'meta', sort: 'starts', text: (d) => `${day(d.starts)} → ${day(d.ends)}` },
  { key: 'why', label: t('delegations.columns.reason'), priority: 5, min: 150, fold: 'meta', muted: true, text: (d) => d.reason ?? '' },
  { key: 'state', label: t('delegations.columns.status'), status: true, priority: 2, min: 100, text: (d) => t(`delegations.state.${d.state}`) },
])

const canCreate = computed(() => !auth.viewAs && auth.can('ApprovalDelegations.create'))
function openNew() {
  openModal(NewDelegationDialog, {
    admin: canCreate.value && ['owner', 'admin'].includes(orgs.current?.role ?? ''),   // Owner and Admin delegate for anyone; others their own
    onSaved: (d: Delegation) => {
      toast(t('delegations.saved'), t('delegations.savedBody', { to: d.to.name }), 'Forward')
      void LS.load()
    },
  })
}
async function endNow(d: Delegation) {
  try {
    await approvalsApi.endDelegation(d.uuid)
    toast(t('delegations.ended'), '', 'Ban')
    void LS.load()
  } catch (e) {
    toast(e instanceof ApiError ? e.message : t('delegations.failed'), { tone: 'danger', icon: 'CircleAlert' })
  }
}
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div>
      <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('delegations.title') }}</h2>
      <p class="text-sm text-muted-foreground">{{ t('delegations.subtitle') }}</p>
    </div>
    <AskedOfYou @answered="LS.load()" />
    <div v-if="LS.error.value && !LS.rows.value.length" class="grid justify-items-center gap-2 rounded-xl border border-dashed p-10 text-center" role="alert">
      <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('delegations.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="LS.load()">{{ t('requests.retry') }}</Button>
    </div>
    <ListCard v-else :list="LS">
      <template #actions><Button v-if="canCreate" size="sm" @click="openNew"><Icon name="Plus" :size="15" />{{ t('delegations.new') }}</Button></template>
      <ListRows v-if="LS.rows.value.length" :list="LS" :rows="LS.rows.value" :columns="columns" :row-key="(d) => d.uuid" :clickable="false" :actions-width="88">
        <template #icon="{ row }"><span class="grid h-10 w-10 place-items-center rounded-full bg-primary/10 text-xs font-semibold uppercase text-primary">{{ row.to.initials ?? initials(row.to.name) }}</span></template>
        <template #cell-state="{ row }"><StatusPill :status="row.state" :map="STATE" /></template>
        <template #actions="{ row }"><Button v-if="row.can_end && !auth.viewAs" variant="ghost" size="sm" @click="endNow(row)">{{ t('delegations.endNow') }}</Button></template>
      </ListRows>
      <EmptyState v-else variant="list" icon="Forward" :title="t('delegations.empty')" />
    </ListCard>
  </div>
</template>
