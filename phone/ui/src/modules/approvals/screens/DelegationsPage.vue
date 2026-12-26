<script setup lang="ts">
import { ApiError } from '@/app/lib/api'
import { ask } from '@/app/lib/confirm'
import { fmtDay } from '@/app/lib/format'
import { useMe } from '@/app/lib/session'
import { toast } from '@/components/app/toast'
import { avatarOf } from '@/components/ui/avatar'
import { approvalsApi, type Delegation } from '@/modules/approvals/pages/approvals'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { Icon } from '@/components/ui/icon'
import Av from '@/components/ui/Av.vue'
import Btn from '@/components/ui/Btn.vue'
import FooterBar from '@/components/ui/FooterBar.vue'
import Header from '@/components/ui/Header.vue'
import Pill from '@/components/ui/Pill.vue'
import AskColleagueSheet from '@/modules/approvals/sheets/AskColleagueSheet.vue'
import DelegationAsk from './DelegationAsk.vue'
import { DELEGATION_TONE, delegationWord, splitDelegations } from './delegationBits'

/*
 * Delegations (prototype Delegations), from Profile and from the Waiting page's header: while you are away a colleague
 * approves for you. Those asked of you (Decline and Accept while asked, End once accepted), then yours, each with its
 * state (Asked, Accepted, Declined, Ended) and End; Ask a colleague opens the sheet. Asked of you and your open ones are
 * GET /approval-delegations/mine (no permission needed to be asked); your ended and declined ones come from the list,
 * for whoever may list delegations. The website's Delegations page, as a phone draws it.
 */
const { t, locale } = useI18n()
const route = useRoute()
const { auth, can } = useMe()
const day = (iso: string) => fmtDay(iso, locale.value)

const open = ref<Delegation[]>([])
const history = ref<Delegation[] | null>(null)
const loading = ref(true)
const failed = ref(false)
async function load() {
  loading.value = true
  failed.value = false
  try {
    const me = auth.user?.uuid ?? ''
    const [mine, from] = await Promise.all([approvalsApi.myDelegations(), can('ApprovalDelegations.list') && me ? approvalsApi.delegationsFrom(me).catch(() => null) : Promise.resolve(null)])
    open.value = mine
    history.value = from
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
onMounted(load)
const parts = computed(() => splitDelegations(open.value, auth.user?.uuid ?? '', history.value))

async function end(d: Delegation) {
  const mineToEnd = d.from.uuid === auth.user?.uuid
  const other = mineToEnd ? d.to.name : d.from.name
  if (!(await ask({ title: t('phone.usersAndApprovals.delegations.endTitle'), text: mineToEnd ? t('phone.usersAndApprovals.delegations.endMine', { name: other }) : t('phone.usersAndApprovals.delegations.endTheirs', { name: other }), action: t('phone.usersAndApprovals.delegations.endIt'), tone: 'destructive', cancel: t('phone.common.keepIt') }))) return
  try {
    await approvalsApi.endDelegation(d.uuid)
    toast(t('phone.usersAndApprovals.delegations.ended'), '', 'Ban')
    await load()
  } catch (e) {
    toast(e instanceof ApiError ? e.message : t('phone.usersAndApprovals.delegations.failed'), { tone: 'danger', icon: 'CircleAlert' })
  }
}

const asking = ref(false)
function asked(d: Delegation) {
  toast(t('phone.usersAndApprovals.ask.sent', { name: d.to.name }), '', 'Forward')
  void load()
}
const canAsk = computed(() => can('ApprovalDelegations.create') && !auth.viewAs)
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('phone.usersAndApprovals.delegations.title')" pushed hide-search :parent="`/${String(route.params.org)}/profile`" />
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="space-y-3 p-3 pb-6" data-testid="delegations">
        <p class="px-1 text-sm text-muted-foreground">{{ t('phone.usersAndApprovals.delegations.intro') }}</p>
        <div v-if="loading && !open.length" class="space-y-3"><div class="skel h-20 rounded-xl"></div><div class="skel h-32 rounded-xl"></div></div>
        <div v-else-if="failed" class="flex items-center justify-between rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive" role="alert"><span>{{ t('phone.usersAndApprovals.delegations.loadFailed') }}</span><button type="button" class="press h-8 px-2 font-semibold underline" @click="load">{{ t('phone.common.retry') }}</button></div>
        <template v-else>
          <template v-if="parts.ofMe.length">
            <p class="px-1 pt-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ t('phone.usersAndApprovals.delegations.ofYou') }}</p>
            <template v-for="d in parts.ofMe" :key="d.uuid">
              <DelegationAsk v-if="d.can_answer" :d="d" @answered="load" />
              <div v-else class="flex items-center gap-3 rounded-xl border bg-card px-4 py-3" :data-delegation="d.uuid">
                <Av :c="avatarOf(d.from)" :size="36" />
                <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ d.from.name }}</span><span class="block text-xs text-muted-foreground">{{ t('phone.usersAndApprovals.delegations.youFor', { from: day(d.starts), to: day(d.ends) }) }}<template v-if="d.reason"> · {{ d.reason }}</template></span></span>
                <span class="flex flex-col items-end gap-1"><Pill :tone="DELEGATION_TONE[delegationWord(d.state)]">{{ t(`phone.usersAndApprovals.delegations.state.${delegationWord(d.state)}`) }}</Pill><button v-if="d.can_end && !auth.viewAs" type="button" class="press text-xs font-medium text-destructive" @click="end(d)">{{ t('phone.usersAndApprovals.delegations.end') }}</button></span>
              </div>
            </template>
          </template>
          <p class="px-1 pt-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ t('phone.usersAndApprovals.delegations.yours') }}</p>
          <p v-if="!parts.mine.length" class="rounded-xl border bg-card px-4 py-8 text-center text-sm text-muted-foreground">{{ t('phone.usersAndApprovals.delegations.none') }}</p>
          <div v-else class="divide-y overflow-hidden rounded-xl border bg-card">
            <div v-for="d in parts.mine" :key="d.uuid" class="flex items-center gap-3 px-4 py-3" :data-delegation="d.uuid">
              <Av :c="avatarOf(d.to)" :size="36" />
              <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ d.to.name }}</span><span class="block text-xs text-muted-foreground">{{ t('phone.usersAndApprovals.delegations.forYou', { from: day(d.starts), to: day(d.ends) }) }}<template v-if="d.reason"> · {{ d.reason }}</template></span></span>
              <span class="flex flex-col items-end gap-1"><Pill :tone="DELEGATION_TONE[delegationWord(d.state)]">{{ t(`phone.usersAndApprovals.delegations.state.${delegationWord(d.state)}`) }}</Pill><button v-if="d.can_end && !auth.viewAs" type="button" class="press text-xs font-medium text-destructive" @click="end(d)">{{ t('phone.usersAndApprovals.delegations.end') }}</button></span>
            </div>
          </div>
        </template>
      </div>
    </div>
    <FooterBar v-if="canAsk"><Btn full data-testid="ask-colleague" @click="asking = true"><Icon name="Forward" :size="16" />{{ t('phone.usersAndApprovals.ask.title') }}</Btn></FooterBar>
    <AskColleagueSheet :open="asking" @close="asking = false" @asked="asked" />
  </div>
</template>
