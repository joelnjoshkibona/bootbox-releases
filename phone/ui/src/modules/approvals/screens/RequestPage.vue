<script setup lang="ts">
import { done } from '@/app/motion/done'
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import { ApiError } from '@/app/lib/api'
import { approvalsApi, type RequestView } from '@/modules/approvals/pages/approvals'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { ask } from '@/app/lib/confirm'
import { go } from '@/app/lib/nav'
import { useMe } from '@/app/lib/session'
import { useRecord } from '@/app/lib/useRecord'
import { useDecideRequest } from '@/app/lib/useDecideRequest'
import { useWaiting } from '@/app/lib/waiting'
import DecideSheet from '@/modules/approvals/sheets/DecideSheet.vue'
import Btn from '@/components/ui/Btn.vue'
import Card from '@/components/ui/Card.vue'
import Empty from '@/components/ui/Empty.vue'
import FooterBar from '@/components/ui/FooterBar.vue'
import Header from '@/components/ui/Header.vue'
import Pill from '@/components/ui/Pill.vue'
import RecordTop from '@/components/ui/RecordTop.vue'
import Row from '@/components/ui/Row.vue'
import { RequestChanges, RequestRows } from '@/components/app/approvals'
import { ModuleSlot } from '@/components/app/module-slot'
import { NotSavedYet } from '@/app/lib/held'

/*
 * One request (prototype has none; the website's RequestPage): what is asked, who asked and when, the steps with
 * who can approve and what each decided, and what happens when it is approved. Approve and Reject for whoever can act
 * now (labeled when under a delegation), Complete step for the owner on a short step, Send a reminder now and Cancel
 * request for the requester (at the foot, unless they also decide it). It is where a card on Waiting for you opens when the request is about no record of its own.
 */
const { t } = useI18n()
const route = useRoute()
const { auth } = useMe()
const { setWaiting, waiting } = useWaiting()
const { decide, busy } = useDecideRequest()
const uuid = computed(() => String(route.params.uuid))
const R = useRecord<RequestView>((signal) => approvalsApi.view(uuid.value, signal), uuid)
const r = computed(() => R.record.value)
onMounted(() => void R.load())

const act = computed(() => (auth.viewAs ? null : (r.value?.acting_for ?? null)))
const completable = computed(() => !!r.value?.can_complete && !auth.viewAs)
/** the one who asked follows it: a reminder now, or cancel it */
const follows = computed(() => !!r.value && (r.value.can_remind || r.value.can_cancel) && !auth.viewAs)
const sheet = ref<'approve' | 'reject' | null>(null)
const working = ref(false)

const ago = (at: string) => {
  const s = Math.round((Date.now() - Date.parse(at)) / 1000)
  if (!Number.isFinite(s) || s < 60) return t('approvals.ago.justNow')
  if (s < 3600) return t('approvals.ago.minutes', { n: Math.round(s / 60) })
  if (s < 86400) return t('approvals.ago.hours', { n: Math.round(s / 3600) })
  return t('approvals.ago.days', { n: Math.round(s / 86400) })
}
const STATUS_TONE: Record<string, 'success' | 'warning' | 'destructive' | 'muted'> = { approved: 'success', rejected: 'destructive', canceled: 'muted', submitted: 'warning', in_review: 'warning', draft: 'muted' }
const last = computed(() => {
  const all = (r.value?.steps ?? []).flatMap((s) => s.decisions)
  return all.length ? all.reduce((a, b) => (Date.parse(a.at) >= Date.parse(b.at) ? a : b)) : null
})
/** What came of a request about many: still running, how many were done, or what is asked for next. */
function manyBanner(v: RequestView, by: string) {
  const { outcome: o, next } = v.rows!
  if (next) return { tone: 'ok', icon: 'CircleCheck', text: t('requests.page.banner.askedNext', { by, no: next.number }), next: next.uuid }
  if (o?.status === 'failed') return { tone: 'bad', icon: 'TriangleAlert', text: t('requests.page.banner.stopped', { by, why: o.error ?? '' }) }
  if (o && o.status !== 'completed') return { tone: 'ok', icon: 'CircleCheck', text: t('requests.page.banner.running', { by }) }
  return { tone: 'ok', icon: 'CircleCheck', text: t(o?.not_done ? 'requests.page.banner.ran' : 'requests.page.banner.ranAll', { by, done: o?.done ?? v.rows!.count, not: o?.not_done ?? 0 }) }
}
const banner = computed<{ tone: string; icon: string; text: string; next?: string } | null>(() => {
  const x = r.value
  if (!x) return null
  if (x.status === 'approved' && x.not_run_reason) return { tone: 'bad', icon: 'TriangleAlert', text: t('requests.page.banner.notRun', { by: last.value ? t('requests.page.banner.by', { name: last.value.by.name, ago: ago(last.value.at) }) : '', why: x.not_run_reason }) }
  if (x.status === 'approved' && x.rows) return manyBanner(x, last.value ? t('requests.page.banner.by', { name: last.value.by.name, ago: ago(last.value.at) }) : '')
  if (x.status === 'approved') return { tone: 'ok', icon: 'CircleCheck', text: t('requests.page.banner.approved', { by: last.value ? t('requests.page.banner.by', { name: last.value.by.name, ago: ago(last.value.at) }) : '', effect: x.type.effect }) }
  if (x.status === 'rejected') return { tone: 'bad', icon: 'CircleX', text: t('requests.page.banner.rejected', { name: last.value?.by.name ?? '', comment: last.value?.comment ?? '' }) }
  if (x.status === 'canceled') return { tone: 'muted', icon: 'Ban', text: t('requests.page.banner.canceled', { name: x.requester.name }) }
  return null
})
const STEP_ICON: Record<string, string> = { done: 'CircleCheck', current: 'CircleDot', rejected: 'CircleX', waiting: 'Circle', canceled: 'Ban' }
const STEP_CLS: Record<string, string> = { done: 'text-success', current: 'text-primary', rejected: 'text-destructive', waiting: 'text-muted-foreground', canceled: 'text-muted-foreground' }
// What was asked opens the record when the API gives its path (the module that asked registers it), else nowhere.
const subjectRoute = computed(() => (r.value?.subject.path ? `/${r.value.subject.path.replace(/^\/+/, '')}` : null))

/** The drawer's count follows the decision (the request is no longer waiting for this user). */
function settled() {
  if (waiting.value > 0) setWaiting(waiting.value - 1)
}
async function confirm(comment: string) {
  const x = r.value
  const mode = sheet.value
  if (!x || !mode) return
  const after = await decide(x.uuid, mode, comment, x.current_step)
  if (!after) return
  sheet.value = null
  settled()
  await R.load()
}
async function complete() {
  const x = r.value
  if (!x || working.value) return
  working.value = true
  try {
    const v = await approvalsApi.completeStep(x.uuid)
    // a request that ends approved is a write that matters: the done moment, not a toast
    if (v.status === 'approved' && v.not_run_reason) toast(t('requests.toast.notRun'), t('requests.toast.notRunBody', { no: v.number, why: v.not_run_reason }), 'TriangleAlert')
    else if (v.status === 'approved') done({ title: t('requests.toast.approved'), ref: v.number, text: t('requests.toast.approvedBody', { no: v.number, effect: v.type.effect }) })
    else toast(t('requests.page.stepCompleted'), t('requests.page.stepCompletedBody', { no: v.number, step: v.steps[v.current_step]?.name ?? '' }), 'CircleCheck')
    R.set(v)
    settled()
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('requests.toast.failed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    working.value = false
  }
}
async function remind() {
  const x = r.value
  if (!x || working.value) return
  working.value = true
  try {
    R.set(await approvalsApi.remind(x.uuid))
    toast(t('requests.page.reminded'), t('requests.page.remindedBody'), 'AlarmClock')
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('requests.toast.failed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    working.value = false
  }
}
async function cancel() {
  const x = r.value
  if (!x || working.value) return
  if (!(await ask({ title: t('phone.waiting.cancelTitle', { no: x.number }), text: t('phone.waiting.cancelText'), action: t('requests.page.more.cancel'), tone: 'destructive', cancel: t('phone.common.keepIt') }))) return
  working.value = true
  try {
    R.set(await approvalsApi.cancel(x.uuid))
    toast(t('requests.page.canceled'), x.number, 'Ban')
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('requests.toast.failed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    working.value = false
  }
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="r?.number ?? '…'" pushed hide-search :parent="`/${String(route.params.org)}/approvals`" />
    <div v-if="R.notFound.value" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="Stamp" :title="t('requests.page.notFound')" :text="t('phone.common.notFoundText')"><Btn v="outline" class="mt-4" @click="go('/approvals')">{{ t('requests.title') }}</Btn></Empty></div>
    <div v-else-if="R.failed.value && !r" class="scroll min-h-0 flex-1 overflow-y-auto p-3"><div class="flex items-center justify-between rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive" role="alert"><span>{{ t('requests.page.loadFailed') }}</span><button type="button" class="press h-8 px-2 font-semibold underline" @click="R.load()">{{ t('phone.common.retry') }}</button></div></div>
    <div v-else-if="!r" class="scroll min-h-0 flex-1 overflow-y-auto"><div class="space-y-3 p-3"><div class="skel h-28 rounded-xl"></div><div class="skel h-48 rounded-xl"></div><div class="skel h-24 rounded-xl"></div></div></div>
    <template v-else>
      <div class="scroll min-h-0 flex-1 overflow-y-auto">
        <div class="space-y-3 p-3 pb-6">
          <RecordTop :title="`${r.type.name}: ${r.subject.label}`" :icon="r.type.icon" :sub="r.number" :facts="[{ icon: 'Clock', text: ago(r.created_at) }, { icon: 'User', text: t('phone.usersAndApprovals.requests.askedBy', { name: r.requester.name }) }]">
            <template #status><Pill :tone="STATUS_TONE[r.status] ?? 'muted'">{{ t(`approvals.status.${r.status}`) }}</Pill></template>
          </RecordTop>
          <div v-if="banner" :class="['flex items-start gap-2.5 rounded-xl border px-3.5 py-3 text-sm', banner.tone === 'ok' ? 'border-success/30 bg-success/10' : banner.tone === 'bad' ? 'border-destructive/30 bg-destructive/5' : 'bg-muted/50']"><Icon :name="banner.icon" :size="16" :class="['mt-0.5 shrink-0', banner.tone === 'ok' ? 'text-success' : banner.tone === 'bad' ? 'text-destructive' : 'text-muted-foreground']" /><p>{{ banner.text }} <button v-if="banner.next" type="button" class="press font-medium text-primary" @click="go(`/approvals/${banner.next}`)">{{ t('requests.page.banner.openNext') }}</button></p></div>
          <p v-else-if="act && !act.self" class="flex items-center gap-2 rounded-xl border border-primary/30 bg-primary/10 px-3.5 py-3 text-sm"><Icon name="Forward" :size="15" class="shrink-0" />{{ t('requests.page.delegated', { name: act.for.name, until: act.until }) }}</p>
          <p v-if="completable" class="flex items-start gap-2 rounded-xl border border-warning/40 bg-warning/10 px-3.5 py-3 text-sm"><Icon name="TriangleAlert" :size="15" class="mt-0.5 shrink-0 text-warning" /><span>{{ t('requests.page.shortNote') }}</span></p>

          <Card :title="t('requests.page.steps')" icon="ListChecks">
            <ol class="py-1">
              <li v-for="(s, i) in r.steps" :key="i" class="flex gap-3 border-b py-3 last:border-0">
                <Icon :name="STEP_ICON[s.state] ?? 'Circle'" :size="19" :class="['mt-0.5 shrink-0', STEP_CLS[s.state]]" />
                <div class="min-w-0 flex-1">
                  <p class="text-sm font-medium">{{ s.name }}</p>
                  <p class="text-xs text-muted-foreground">{{ s.rule }}</p>
                  <p v-if="s.users.length && s.state !== 'done'" class="mt-1 text-xs text-muted-foreground">{{ s.users.map((p) => p.name).join(', ') }}</p>
                  <p v-if="!s.decisions.length && s.state !== 'done' && s.state !== 'rejected'" class="mt-1 text-xs font-medium" data-step-state>{{ t(`phone.usersAndApprovals.requests.stepState.${s.state}`) }}</p>
                  <p v-for="(d, k) in s.decisions" :key="k" class="mt-1 text-xs"><b>{{ d.by.name }}</b> {{ t(`requests.page.history.${d.decision}`) }} · {{ ago(d.at) }}<template v-if="d.comment"> · “{{ d.comment }}”</template></p>
                </div>
              </li>
            </ol>
          </Card>

          <Card :title="t('requests.page.request')" icon="ClipboardList">
            <Row :k="t('requests.page.by')" :v="r.requester.name" />
            <Row :k="t('requests.page.location')" :v="r.location?.name ?? '–'" />
            <Row :k="t('requests.page.about')"><button v-if="subjectRoute" type="button" class="press text-primary" @click="go(subjectRoute)">{{ r.subject.label }}</button><template v-else>{{ r.subject.label }}</template></Row>
            <Row :k="t('requests.page.note')" :v="r.note || '–'" />
            <ModuleSlot name="approvals.subject" :request="r" :subject="r.subject" />
          </Card>
          <RequestRows v-if="r.rows" :key="r.uuid" :rows="r.rows" :load="(n) => approvalsApi.rows(r!.uuid, n)" card />
          <RequestChanges v-if="r.changes?.length" :changes="r.changes" :creates="r.creates" card />
          <Card :title="t('requests.page.whenApproved')" icon="Sparkles"><p class="pb-1 text-sm text-muted-foreground">{{ r.type.effect }}</p></Card>

          <div v-if="follows && (act || completable)" :class="['grid gap-2', r.can_remind && r.can_cancel ? 'grid-cols-2' : '']">
            <Btn v-if="r.can_remind" v="outline" :disabled="working" @click="remind"><Icon name="AlarmClock" :size="16" />{{ t('requests.page.more.remind') }}</Btn>
            <Btn v-if="r.can_cancel" v="destructive-outline" :disabled="working" @click="cancel"><Icon name="Ban" :size="16" />{{ t('phone.waiting.cancel') }}</Btn>
          </div>
        </div>
      </div>
      <FooterBar v-if="follows && !act && !completable">
        <div :class="['grid gap-2', r.can_remind && r.can_cancel ? 'grid-cols-2' : '']" data-testid="request-follow">
          <Btn v-if="r.can_remind" v="outline" :disabled="working" @click="remind"><Icon name="AlarmClock" :size="16" />{{ t('requests.page.more.remind') }}</Btn>
          <Btn v-if="r.can_cancel" v="destructive-outline" :disabled="working" @click="cancel"><Icon name="Ban" :size="16" />{{ t('phone.waiting.cancel') }}</Btn>
        </div>
      </FooterBar>
      <FooterBar v-else-if="act || completable">
        <div v-if="act" class="grid grid-cols-2 gap-2"><Btn v="outline" :disabled="!!busy" @click="sheet = 'reject'">{{ t('approvals.reject') }}</Btn><Btn :disabled="!!busy" @click="sheet = 'approve'">{{ t('approvals.approve') }}</Btn></div>
        <Btn v-else full :disabled="working" @click="complete"><Icon name="CheckCheck" :size="16" />{{ t('requests.page.complete') }}</Btn>
      </FooterBar>
      <DecideSheet :open="!!sheet" :mode="sheet ?? 'approve'" :number="r.number" :sub="`${r.type.name}: ${r.subject.label}`" :busy="!!busy" :acting="act && !act.self ? t('approvals.dialog.actingFor', { name: act.for.name, until: act.until }) : undefined" @close="sheet = null" @confirm="confirm" />
    </template>
  </div>
</template>
