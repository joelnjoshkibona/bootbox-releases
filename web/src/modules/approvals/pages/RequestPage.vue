<script setup lang="ts">
import { ApprovalSteps, DeliveryChips, REQUEST_STATUS, initials, RequestChanges, RequestRows } from '@/components/app/approvals'
import { BackButton } from '@/components/app/back-button'
import { useTabQuery } from '@/components/app/module-page'
import { RefreshButton } from '@/components/app/refresh-button'
import { RecordLink } from '@/components/app/record-link'
import { StatusPill } from '@/components/app/status-pill'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { Tabs } from '@/components/ui/tabs'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { ApiError } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { useAuthStore } from '@/app/stores/auth'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { agoText } from '@/modules/approvals/pages/ago'
import { approvalsApi, subjectLink, toApprovalRequest, type NotificationsLog, type RequestView } from '@/modules/approvals/pages/approvals'
import { useDecide } from '@/modules/approvals/pages/useDecide'
import { TabPanel } from '@/components/app/motion'
import { ModuleSlot } from '@/components/app/module-slot'

/*
 * /:org/approvals/:uuid (prototype RequestPage): what is asked, its number, age and status; Approve /
 * Reject for whoever can act now (labeled when under a delegation), Complete step as Owner on a short step that has
 * every approval it can get, and More (copy link, send a reminder now, cancel for the requester). Overview = the step
 * timeline with who can approve and why, the request card and what happens when approved; Notifications = who was told
 * and how (sent, skipped, held); History = submitted and every decision. The tab is in ?tab=.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { decide } = useDecide()

const uuid = computed(() => String(route.params.uuid))
const slug = computed(() => String(route.params.org))
const req = ref<RequestView | null>(null)
const log = ref<NotificationsLog | null>(null)
const notFound = ref(false)
const failed = ref(false)
const loading = ref(false)
const updatedAt = ref(Date.now())
usePageTitle(() => req.value?.number)

async function load() {
  loading.value = true
  failed.value = false
  try {
    const [r, l] = await Promise.all([approvalsApi.view(uuid.value), approvalsApi.notifications(uuid.value).catch(() => null)])
    req.value = r
    log.value = l
    notFound.value = false
    updatedAt.value = Date.now()
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound.value = true
    else failed.value = true
  } finally {
    loading.value = false
  }
}
watch(uuid, load, { immediate: true })

const tab = useTabQuery(['overview', 'notifications', 'history'])
const tabs = computed(() => [
  { value: 'overview', label: t('requests.page.tabs.overview') },
  { value: 'notifications', label: t('requests.page.tabs.notifications'), count: log.value?.groups.length ?? null },
  { value: 'history', label: t('requests.page.tabs.history') },
])

const model = computed(() => (req.value ? toApprovalRequest(req.value) : null))
const act = computed(() => (auth.viewAs ? null : req.value?.acting_for ?? null))
const ago = (at: string) => agoText(t, at)
const last = computed(() => {
  const all = (req.value?.steps ?? []).flatMap((s) => s.decisions)
  return all.length ? all.reduce((a, b) => (Date.parse(a.at) >= Date.parse(b.at) ? a : b)) : null
})
/* terminal banners (prototype banner) */
/** What came of a request about many: still running, how many were done, or what is asked for next. */
function manyBanner(v: RequestView, by: string) {
  const { outcome: o, next } = v.rows!
  if (next) return { tone: 'ok', icon: 'CircleCheck', text: t('requests.page.banner.askedNext', { by, no: next.number }), next: next.uuid }
  if (o?.status === 'failed') return { tone: 'bad', icon: 'TriangleAlert', text: t('requests.page.banner.stopped', { by, why: o.error ?? '' }) }
  if (o && o.status !== 'completed') return { tone: 'ok', icon: 'CircleCheck', text: t('requests.page.banner.running', { by }) }
  return { tone: 'ok', icon: 'CircleCheck', text: t(o?.not_done ? 'requests.page.banner.ran' : 'requests.page.banner.ranAll', { by, done: o?.done ?? v.rows!.count, not: o?.not_done ?? 0 }) }
}
const banner = computed<{ tone: string; icon: string; text: string; next?: string } | null>(() => {
  const r = req.value
  if (!r) return null
  const by = last.value ? t('requests.page.banner.by', { name: last.value.by.name, ago: ago(last.value.at) }) : ''
  if (r.status === 'approved' && r.not_run_reason) return { tone: 'bad', icon: 'TriangleAlert', text: t('requests.page.banner.notRun', { by, why: r.not_run_reason }) }
  if (r.status === 'approved' && r.rows) return manyBanner(r, last.value ? t('requests.page.banner.by', { name: last.value.by.name, ago: ago(last.value.at) }) : '')
  if (r.status === 'approved') return { tone: 'ok', icon: 'CircleCheck', text: t('requests.page.banner.approved', { by, effect: r.type.effect }) }
  if (r.status === 'rejected') return { tone: 'bad', icon: 'CircleX', text: t('requests.page.banner.rejected', { name: last.value?.by.name ?? '', comment: last.value?.comment ?? '' }) }
  if (r.status === 'canceled') return { tone: 'muted', icon: 'Ban', text: t('requests.page.banner.canceled', { name: r.requester.name }) }
  return null
})
const completable = computed(() => !!req.value?.can_complete && !auth.viewAs)

const moreItems = computed<MenuItem[]>(() => {
  const r = req.value
  if (!r) return []
  const items: MenuItem[] = [{ id: 'copy', label: t('requests.page.more.copy'), icon: 'Link' }]
  if (r.can_remind && !auth.viewAs) items.push({ id: 'nudge', label: t('requests.page.more.remind'), icon: 'AlarmClock' })
  if (r.can_cancel && !auth.viewAs) items.push({ separator: true }, { id: 'cancel', label: t('requests.page.more.cancel'), icon: 'Ban', destructive: true })
  return items
})
async function onMore(it: MenuItem) {
  const r = req.value
  if (!r) return
  try {
    if (it.id === 'copy') {
      await navigator.clipboard?.writeText(window.location.href).catch(() => undefined)
      toast(t('requests.page.copied'), window.location.href, 'Link')
    } else if (it.id === 'nudge') {
      req.value = await approvalsApi.remind(r.uuid)
      log.value = await approvalsApi.notifications(r.uuid)
      toast(t('requests.page.reminded'), t('requests.page.remindedBody'), 'AlarmClock')
      tab.value = 'notifications'
    } else if (it.id === 'cancel') {
      req.value = await approvalsApi.cancel(r.uuid)
      toast(t('requests.page.canceled'), r.number, 'Ban')
    }
  } catch (e) {
    toast(e instanceof ApiError ? e.message : t('requests.toast.failed'), { tone: 'danger', icon: 'CircleAlert' })
  }
}
const open = (mode: 'approve' | 'reject') => req.value && decide(req.value.uuid, mode, (v) => { req.value = v; void load() }, req.value)
async function complete() {
  const r = req.value
  if (!r) return
  try {
    const v = await approvalsApi.completeStep(r.uuid)
    req.value = v
    if (v.status === 'approved' && v.not_run_reason) toast(t('requests.toast.notRun'), t('requests.toast.notRunBody', { no: v.number, why: v.not_run_reason }), 'TriangleAlert')
    else if (v.status === 'approved') toast(t('requests.toast.approved'), t('requests.toast.approvedBody', { no: v.number, effect: v.type.effect }), 'CircleCheck')
    else toast(t('requests.page.stepCompleted'), t('requests.page.stepCompletedBody', { no: v.number, step: v.steps[v.current_step]?.name ?? '' }), 'CircleCheck')
    void load()
  } catch (e) {
    toast(e instanceof ApiError ? e.message : t('requests.toast.failed'), { tone: 'danger', icon: 'CircleAlert' })
  }
}

/* History (prototype hist): the decisions newest first, then the submission */
const hist = computed(() => {
  const r = req.value
  if (!r) return []
  const ds = r.steps.flatMap((s, i) => s.decisions.map((d) => ({ d, i }))).sort((a, b) => Date.parse(b.d.at) - Date.parse(a.d.at))
  return [
    ...ds.map(({ d, i }) => ({ icon: d.decision === 'approved' ? 'Check' : 'X', text: t(d.acted_by ? 'requests.page.history.decidedFor' : 'requests.page.history.decided', { name: d.by.name, decision: t(`requests.page.history.${d.decision}`), n: i + 1, by: d.acted_by?.name ?? '' }), at: d.at })),
    { icon: 'Send', text: t('requests.page.history.submitted', { name: r.requester.name }), at: r.created_at },
  ]
})
const eventLabel = (e: string) => t(`requests.page.events.${e}`)
const eventIcon = (e: string) => ({ waiting: 'Hourglass', remind: 'AlarmClock', escalate: 'ArrowUp', decision: 'CircleCheck' })[e] ?? 'Bell'
const reminder = computed(() => {
  const n = log.value?.next_reminder
  if (!n) return ''
  return n.done ? t('requests.page.reminders.done', { max: n.max }) : t('requests.page.reminders.next', { n: n.n, max: n.max, h: n.in_hours })
})
const back = () => void router.push(orgPath(slug.value, '/approvals'))
/** What was asked opens the record itself when the API gives its path (as the Home card does), else its module's list. */
const subjectRoute = computed(() => {
  const link = req.value ? subjectLink(req.value.subject) : null
  return link ? orgPath(slug.value, link) : null
})
</script>

<template>
  <div v-if="notFound" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
    <Icon name="SearchX" :size="24" class="text-muted-foreground/60" />
    <p class="font-medium">{{ t('requests.page.notFound') }}</p>
    <Button variant="outline" @click="back"><Icon name="ArrowLeft" :size="14" />{{ t('requests.title') }}</Button>
  </div>
  <div v-else-if="failed && !req" class="mx-auto grid max-w-md justify-items-center gap-3 py-16 text-center" role="alert">
    <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('requests.page.loadFailed') }}</p>
    <Button variant="outline" size="sm" @click="load">{{ t('requests.retry') }}</Button>
  </div>
  <div v-else-if="req && model" class="page-detail grid grid-cols-[minmax(0,1fr)] gap-4">
    <nav class="flex flex-wrap items-center gap-1 text-xs text-muted-foreground" :aria-label="t('requests.page.breadcrumb')"><BackButton :fallback="orgPath(slug, '/approvals')" :label="t('requests.title')" /><button type="button" class="hover:text-foreground" @click="back">{{ t('requests.title') }}</button><Icon name="ChevronRight" :size="12" /><span class="font-mono font-medium text-foreground">{{ req.number }}</span></nav>
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="flex min-w-0 items-center gap-3">
        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon :name="req.type.icon" :size="20" /></span>
        <div class="min-w-0">
          <h2 class="text-xl font-semibold tracking-tight sm:text-2xl" style="text-wrap: balance">{{ req.type.name }}: {{ req.subject.label }}</h2>
          <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground"><span class="font-mono text-xs">{{ req.number }}</span><span>·</span><span>{{ ago(req.created_at) }}</span><StatusPill :status="req.status" :map="REQUEST_STATUS" /></p>
        </div>
      </div>
      <div class="flex flex-wrap gap-1.5">
        <RefreshButton :loading="loading" :updated-at="updatedAt" @refresh="load" />
        <Button v-if="completable && !act" @click="complete"><Icon name="CheckCheck" :size="14" />{{ t('requests.page.complete') }}</Button>
        <template v-if="act">
          <Button variant="outline" @click="open('reject')"><Icon name="X" :size="14" />{{ t('approvals.reject') }}</Button>
          <Button @click="open('approve')"><Icon name="Check" :size="14" />{{ t('approvals.approve') }}</Button>
        </template>
        <DropdownMenu :items="moreItems" @select="onMore"><template #trigger><Button variant="outline" size="icon" :aria-label="t('requests.page.more.label')"><Icon name="EllipsisVertical" :size="15" /></Button></template></DropdownMenu>
      </div>
    </div>
    <div v-if="banner" :class="['flex items-start gap-2.5 rounded-lg border px-3 py-2.5 text-sm', banner.tone === 'ok' ? 'border-c1/30 bg-c1/10' : banner.tone === 'bad' ? 'border-destructive/30 bg-destructive/5' : 'bg-muted/50']"><Icon :name="banner.icon" :size="16" :class="['mt-0.5 shrink-0', banner.tone === 'ok' ? 'text-c1' : banner.tone === 'bad' ? 'text-destructive' : 'text-muted-foreground']" /><p>{{ banner.text }} <button v-if="banner.next" type="button" class="font-medium text-primary underline-offset-4 hover:underline" @click="router.push(orgPath(slug, `/approvals/${banner.next}`))">{{ t('requests.page.banner.openNext') }}</button><button v-else-if="req.rows?.run" type="button" class="font-medium text-primary underline-offset-4 hover:underline" @click="router.push(orgPath(slug, `/reports/runs/${req.rows.run}`))">{{ t('requests.page.banner.open') }}</button></p></div>
    <p v-else-if="act && !act.self" class="flex items-center gap-2 rounded-lg border border-c3/30 bg-c3/10 px-3 py-2 text-sm"><Icon name="Forward" :size="15" />{{ t('requests.page.delegated', { name: act.for.name, until: act.until }) }}</p>
    <p v-if="completable" class="flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm"><Icon name="TriangleAlert" :size="15" class="mt-0.5 shrink-0 text-warning" /><span>{{ t('requests.page.shortNote') }}</span></p>
    <div class="max-w-full overflow-x-auto"><Tabs v-model="tab" :items="tabs" /></div>
    <TabPanel :name="tab" :class="['grid grid-cols-1 gap-3 transition-opacity lg:grid-cols-[minmax(0,1fr)_20rem] [&>*]:min-w-0', loading && 'pointer-events-none opacity-60']">
      <template v-if="tab === 'overview'">
        <div class="grid content-start gap-3 [&>*]:min-w-0">
          <Card class="kpi"><div class="p-4"><h3 class="text-sm font-semibold">{{ t('requests.page.steps') }}</h3><div class="mt-3"><ApprovalSteps :request="model" /></div></div></Card>
          <RequestRows v-if="req.rows" :key="req.uuid" :rows="req.rows" :load="(n) => approvalsApi.rows(req!.uuid, n)" card />
        </div>
        <div class="grid content-start gap-3">
          <Card class="kpi" style="animation-delay: 60ms">
            <div class="p-4">
              <h3 class="text-sm font-semibold">{{ t('requests.page.request') }}</h3>
              <dl class="mt-2 grid grid-cols-[6.5rem_minmax(0,1fr)] gap-x-3 gap-y-2.5 text-sm">
                <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="UserPlus" :size="13" />{{ t('requests.page.by') }}</dt>
                <dd class="flex items-center gap-1.5"><span class="grid h-5 w-5 place-items-center rounded-full bg-primary/10 text-[9px] font-semibold uppercase text-primary">{{ req.requester.initials ?? initials(req.requester.name) }}</span>{{ req.requester.name }}</dd>
                <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="MapPin" :size="13" />{{ t('requests.page.location') }}</dt>
                <dd><RecordLink v-if="req.location" module="Locations" :value="{ id: req.location.uuid, label: req.location.name }" :to="orgPath(slug, `/locations/${req.location.uuid}`)" /><span v-else>–</span></dd>
                <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="ClipboardList" :size="13" />{{ t('requests.page.about') }}</dt>
                <dd><button v-if="subjectRoute" type="button" class="text-left text-primary underline-offset-4 hover:underline" @click="router.push(subjectRoute)">{{ req.subject.label }}</button><span v-else>{{ req.subject.label }}</span></dd>
                <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="AlignLeft" :size="13" />{{ t('requests.page.note') }}</dt>
                <dd>{{ req.note || '–' }}</dd>
              </dl>
              <ModuleSlot name="approvals.subject" :request="req" :subject="req.subject" />
            </div>
          </Card>
          <RequestChanges v-if="req.changes?.length" :changes="req.changes" :creates="req.creates" card />
          <Card class="kpi" style="animation-delay: 120ms"><div class="p-4"><h3 class="text-sm font-semibold">{{ t('requests.page.whenApproved') }}</h3><p class="mt-1 text-sm text-muted-foreground">{{ req.type.effect }}</p></div></Card>
        </div>
      </template>
      <Card v-else-if="tab === 'notifications'" class="kpi lg:col-span-2">
        <div class="p-4">
          <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="text-sm font-semibold">{{ t('requests.page.told') }}</h3><p v-if="reminder" class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="AlarmClock" :size="13" />{{ reminder }}</p></div>
          <ol v-if="log?.groups.length" class="mt-3 divide-y rounded-lg border">
            <li v-for="(g, gi) in log.groups" :key="gi" class="flex flex-wrap items-center gap-x-3 gap-y-1.5 p-3">
              <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground"><Icon :name="eventIcon(g.event)" :size="14" /></span>
              <div class="min-w-0 flex-1"><p class="text-sm"><span class="font-medium">{{ g.to.name }}</span> <span class="text-muted-foreground">· {{ eventLabel(g.event) }}<template v-if="g.step"> · {{ g.step }}</template></span></p><p class="text-xs text-muted-foreground">{{ ago(g.at) }}</p></div>
              <div class="w-full pl-11 sm:w-auto sm:pl-0"><DeliveryChips :items="g.items" /></div>
            </li>
          </ol>
          <p v-else class="mt-4 text-sm text-muted-foreground">{{ t('requests.page.nothingSent') }}</p>
          <p class="mt-2 text-xs text-muted-foreground">{{ t('requests.page.toldNote') }}</p>
        </div>
      </Card>
      <Card v-else class="kpi lg:col-span-2"><div class="p-4"><ol class="grid gap-3"><li v-for="(h, i) in hist" :key="i" class="flex gap-3"><span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground"><Icon :name="h.icon" :size="13" /></span><div class="text-sm"><p>{{ h.text }}</p><p class="text-xs text-muted-foreground">{{ ago(h.at) }}</p></div></li></ol></div></Card>
    </TabPanel>
  </div>
</template>
