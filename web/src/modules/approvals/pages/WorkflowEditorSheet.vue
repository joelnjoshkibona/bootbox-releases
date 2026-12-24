<script setup lang="ts">
import { CHANNELS, toggleChannel, type Channel } from '@/components/app/approvals'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Select, type SelectOption } from '@/components/ui/select'
import { Sheet } from '@/components/ui/sheet'
import { Switch } from '@/components/ui/switch'
import { ApiError, api } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { payload } from '@/app/lib/payload'
import { locationsApi } from '@/modules/locations/pages/lib'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { approvalsApi, type ApproverGroup, type NotifyEvent, type StepPreview, type Workflow, type WorkflowAction, type WorkflowStep } from '@/modules/approvals/pages/approvals'

/*
 * The workflow editor (prototype RequestTypesPage sheet): name, the action it is for,
 * where it applies, how users are told (default channels, the four events, reminders; quiet hours from Settings), and
 * the steps in order: name, who can approve (custom roles at the location or above, main roles, a permission, a
 * user), any or all, how many approvals, a per-step channel override that can be required, who it would go to at
 * the preview location, and the capacity check that blocks saving a step that can't be met.
 */
const props = withDefaults(defineProps<{ open?: boolean; workflow: Workflow; action?: WorkflowAction; canManage?: boolean }>(), { open: false, canManage: false, action: undefined })
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [w: Workflow] }>()
const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const EVENTS: { key: NotifyEvent; icon: string }[] = [
  { key: 'waiting', icon: 'Hourglass' },
  { key: 'remind', icon: 'AlarmClock' },
  { key: 'escalate', icon: 'ArrowUp' },
  { key: 'decision', icon: 'CircleCheck' },
]
const W = reactive<Workflow>(JSON.parse(JSON.stringify(props.workflow)))
let seq = 0
const keys = reactive(new Map<WorkflowStep, number>())
const keyOf = (s: WorkflowStep) => keys.get(s) ?? (keys.set(s, ++seq), seq)
function addStep() {
  W.steps.push({ name: t('workflows.editor.stepN', { n: W.steps.length + 1 }), approvers: [{ kind: 'main', id: 'owner', label: t('workflows.editor.ownerMain') }], combinator: 'or', required: 1, notify: null })
}
const move = (i: number, d: number) => {
  const [x] = W.steps.splice(i, 1)
  W.steps.splice(i + d, 0, x)
}

const groups = ref<ApproverGroup[]>([])
const locs = ref<SelectOption[]>([])
const previewAt = ref('')
const quiet = ref<{ on: boolean; from: string; to: string } | null>(null)
onMounted(async () => {
  const [g, tree, s] = await Promise.all([
    approvalsApi.approverOptions().catch(() => []),
    locationsApi.tree('', { params: { page: 1, per_page: 200 } }, new AbortController().signal).catch(() => null),
    api('/organization/settings').then((r) => payload<{ quiet_hours?: { on: boolean; from: string; to: string } }>(r)).catch(() => null),
  ])
  groups.value = g
  const rows = tree?.data ?? []
  locs.value = rows.filter((l) => l.parent_id != null).map((l) => ({ value: l.uuid, label: l.name }))
  previewAt.value = String(locs.value[0]?.value ?? '')
  quiet.value = s?.quiet_hours ?? { on: true, from: '20:00', to: '07:00' }
})
const addOpts = computed<SelectOption[]>(() => groups.value.flatMap((g) => [{ group: g.group }, ...g.options.map((o) => ({ value: `${o.kind}:${o.id}`, label: o.label }))]))
function addApprover(s: WorkflowStep, v: string | number) {
  const [kind, ...rest] = String(v).split(':')
  const id = rest.join(':')
  const o = groups.value.flatMap((g) => g.options).find((x) => x.kind === kind && x.id === id)
  if (o && !s.approvers.some((a) => a.kind === o.kind && a.id === o.id)) s.approvers.push({ ...o })
}

/* live preview and capacity, debounced */
const previews = ref<StepPreview[]>([])
let timer: ReturnType<typeof setTimeout> | undefined
let ctl: AbortController | null = null
watch(
  () => [JSON.stringify(W.steps.map((s) => [s.approvers, s.combinator, s.required])), previewAt.value],
  () => {
    clearTimeout(timer)
    timer = setTimeout(async () => {
      ctl?.abort()
      ctl = new AbortController()
      try {
        previews.value = await approvalsApi.preview(W.steps, previewAt.value || null, ctl.signal)
      } catch {
        /* keep the last preview */
      }
    }, 250)
  },
  { immediate: true },
)
onBeforeUnmount(() => {
  clearTimeout(timer)
  ctl?.abort()
})
const pv = (i: number) => previews.value[i]
const capOk = (i: number) => pv(i)?.capacity.ok ?? W.steps[i]?.capacity?.ok ?? true

const valid = computed(() => !!W.name.trim() && W.steps.length > 0 && W.steps.every((s, i) => s.name.trim() && s.approvers.length && s.required >= 1 && capOk(i)))
const saving = ref(false)
const error = ref('')
async function save() {
  if (!valid.value || !props.canManage) return
  saving.value = true
  error.value = ''
  try {
    const w = await approvalsApi.saveWorkflow(W)
    emit('saved', w)
    emit('update:open', false)
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : t('workflows.failed')
  } finally {
    saving.value = false
  }
}
const toSettings = () => {
  emit('update:open', false)
  void router.push(orgPath(String(route.params.org), '/settings'))
}
const chipCls = (on: boolean, h = 'h-8 px-3') => ['inline-flex items-center gap-1.5 rounded-full border text-xs font-medium transition-colors disabled:cursor-default', h, on ? 'border-primary bg-primary/10 text-foreground' : 'text-muted-foreground hover:bg-accent']
const iconOf = (c: Channel) => CHANNELS.find((x) => x.key === c)?.icon ?? 'Bell'
const segCls = (on: boolean, px = 'px-3') => ['h-7 rounded text-xs font-medium', px, on ? 'bg-background shadow' : 'text-muted-foreground']
</script>

<template>
  <Sheet :open="open" :title="W.name || t('workflows.title')" :description="t('workflows.editor.help')" @update:open="emit('update:open', $event)">
    <div class="border-b p-4 pr-12"><h2 class="font-semibold">{{ W.name || t('workflows.title') }}</h2><p class="text-sm text-muted-foreground">{{ t('workflows.editor.help') }}</p></div>
    <div class="flex-1 overflow-y-auto overscroll-contain p-4">
      <div class="grid grid-cols-[minmax(0,1fr)] gap-4">
        <div class="grid gap-1.5"><label for="rt-n" class="text-sm font-medium after:ml-0.5 after:text-destructive after:content-['*']">{{ t('workflows.editor.name') }}</label><Input id="rt-n" v-model="W.name" :placeholder="t('workflows.editor.namePlaceholder')" /></div>
        <div class="grid gap-1.5"><span class="text-sm font-medium">{{ t('workflows.editor.action') }}</span><p class="flex items-center gap-2 rounded-md border bg-muted/40 px-3 py-2 text-sm"><Icon :name="action?.icon ?? W.icon ?? 'Stamp'" :size="15" class="shrink-0 text-muted-foreground" /><span class="min-w-0">{{ action?.label ?? W.name }} <span class="font-mono text-[11px] text-muted-foreground">{{ W.code }}</span></span></p></div>
        <div class="grid gap-1.5">
          <span class="text-sm font-medium">{{ t('workflows.editor.appliesTo') }}</span>
          <div class="inline-flex w-fit rounded-md border bg-muted/40 p-0.5" role="radiogroup" :aria-label="t('workflows.editor.appliesTo')">
            <button v-for="o in (['all', 'location'] as const)" :key="o" type="button" role="radio" :aria-checked="W.scope === o" :class="segCls(W.scope === o)" @click="W.scope = o">{{ t(`workflows.editor.scope.${o}`) }}</button>
          </div>
        </div>
        <div class="grid gap-3 rounded-lg border p-3">
          <div><h3 class="text-sm font-semibold">{{ t('workflows.editor.notifications') }}</h3><p class="text-xs text-muted-foreground">{{ t('workflows.editor.notificationsHelp') }}</p></div>
          <div class="flex flex-wrap gap-1.5" role="group" :aria-label="t('workflows.editor.defaultChannels')">
            <button v-for="c in CHANNELS" :key="c.key" type="button" :disabled="c.key === 'in_app'" :aria-pressed="W.notify.channels.includes(c.key)" :class="chipCls(W.notify.channels.includes(c.key))" @click="W.notify.channels = toggleChannel(W.notify.channels, c.key)"><Icon :name="W.notify.channels.includes(c.key) ? 'Check' : c.icon" :size="13" />{{ t(`approvals.channels.${c.key}`) }}<Icon v-if="c.key === 'in_app'" name="Lock" :size="11" class="text-muted-foreground" /></button>
          </div>
          <ul class="divide-y rounded-md border">
            <li v-for="e in EVENTS" :key="e.key" class="grid gap-2 px-3 py-2">
              <label class="flex items-center gap-3"><Icon :name="e.icon" :size="15" class="text-muted-foreground" /><span class="min-w-0 flex-1"><span class="block text-sm">{{ t(`workflows.editor.events.${e.key}`) }}</span><span class="block text-[11px] text-muted-foreground">{{ t(`workflows.editor.eventsTo.${e.key}`) }}</span></span><Switch v-model="W.notify.events[e.key]" :aria-label="t(`workflows.editor.events.${e.key}`)" /></label>
              <div v-if="e.key === 'remind' && W.notify.events.remind" class="flex flex-wrap items-center gap-2 pl-7 text-xs text-muted-foreground">
                {{ t('workflows.editor.every') }}<Select size="sm" class="w-28" :aria-label="t('workflows.editor.remindEvery')" :model-value="String(W.notify.remind_hours)" :options="[4, 8, 12, 24, 48].map((h) => ({ value: String(h), label: t('workflows.editor.hours', { n: h }) }))" @update:model-value="W.notify.remind_hours = Number($event)" />
                {{ t('workflows.editor.upTo') }}<Select size="sm" class="w-24" :aria-label="t('workflows.editor.remindMax')" :model-value="String(W.notify.remind_max)" :options="[1, 2, 3, 5].map((n) => ({ value: String(n), label: t('workflows.editor.times', { n }, n) }))" @update:model-value="W.notify.remind_max = Number($event)" />
              </div>
            </li>
          </ul>
          <p class="flex items-start gap-1.5 text-xs text-muted-foreground"><Icon name="Moon" :size="13" class="mt-px shrink-0" /><span>{{ t('workflows.editor.quiet', { window: quiet?.on ? `${quiet.from}–${quiet.to} EAT` : t('workflows.editor.quietOff') }) }} <button type="button" class="text-primary underline-offset-4 hover:underline" @click="toSettings">{{ t('workflows.editor.changeInSettings') }}</button></span></p>
        </div>
        <div class="flex items-center justify-between gap-3">
          <h3 class="text-sm font-semibold">{{ t('workflows.editor.steps') }}</h3>
          <div class="flex items-center gap-2 text-xs text-muted-foreground"><span class="hidden sm:inline">{{ t('workflows.editor.previewAt') }}</span><Select v-model="previewAt" :aria-label="t('workflows.editor.previewAt')" size="sm" class="w-40" :options="locs" align="end" /></div>
        </div>
        <div v-for="(s, i) in W.steps" :key="keyOf(s)" class="grid gap-3 rounded-lg border p-3">
          <div class="flex items-center gap-2">
            <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-primary text-[11px] font-semibold text-primary-foreground">{{ i + 1 }}</span>
            <Input v-model="s.name" class="h-8" :aria-label="t('workflows.editor.stepName', { n: i + 1 })" />
            <Button variant="ghost" size="icon-sm" :disabled="i === 0" :aria-label="t('workflows.editor.up', { n: i + 1 })" @click="move(i, -1)"><Icon name="ArrowUp" :size="14" /></Button>
            <Button variant="ghost" size="icon-sm" :disabled="i === W.steps.length - 1" :aria-label="t('workflows.editor.down', { n: i + 1 })" @click="move(i, 1)"><Icon name="ArrowDown" :size="14" /></Button>
            <Button variant="ghost" size="icon-sm" class="text-destructive" :aria-label="t('workflows.editor.remove', { n: i + 1 })" @click="W.steps.splice(i, 1)"><Icon name="Trash2" :size="14" /></Button>
          </div>
          <div class="grid gap-1.5">
            <span class="text-xs font-medium text-muted-foreground">{{ t('workflows.editor.whoApproves') }}</span>
            <div class="flex flex-wrap gap-1.5">
              <span v-for="(a, ai) in s.approvers" :key="a.kind + a.id" class="inline-flex items-center gap-1 rounded-full border bg-background py-0.5 pl-2.5 pr-1 text-xs">{{ a.label }}<button type="button" class="grid h-5 w-5 place-items-center rounded-full text-muted-foreground hover:bg-accent" :aria-label="t('workflows.editor.removeApprover', { name: a.label })" @click="s.approvers.splice(ai, 1)"><Icon name="X" :size="11" /></button></span>
              <Select size="sm" class="w-40" :aria-label="t('workflows.editor.addApprover')" model-value="" :placeholder="t('workflows.editor.addApprover')" :options="addOpts" @update:model-value="addApprover(s, $event)" />
            </div>
          </div>
          <div class="flex flex-wrap items-center gap-3 text-sm">
            <div class="inline-flex rounded-md border bg-muted/40 p-0.5" role="radiogroup" :aria-label="t('workflows.editor.match', { n: i + 1 })">
              <button v-for="o in (['or', 'and'] as const)" :key="o" type="button" role="radio" :aria-checked="s.combinator === o" :class="segCls(s.combinator === o, 'px-2.5')" @click="s.combinator = o">{{ t(`workflows.editor.combinator.${o}`) }}</button>
            </div>
            <span class="flex items-center gap-1.5 text-xs text-muted-foreground">{{ t('workflows.editor.needed') }}<span class="inline-flex items-center rounded-md border"><button type="button" class="grid h-7 w-7 place-items-center" :aria-label="t('workflows.editor.fewer')" :disabled="s.required <= 1" @click="s.required--"><Icon name="Minus" :size="12" /></button><span class="w-6 text-center text-sm font-medium tnum text-foreground">{{ s.required }}</span><button type="button" class="grid h-7 w-7 place-items-center" :aria-label="t('workflows.editor.more')" @click="s.required++"><Icon name="Plus" :size="12" /></button></span></span>
          </div>
          <div class="grid gap-2 rounded-md border border-dashed p-2.5">
            <div class="flex flex-wrap items-center gap-2 text-xs">
              <Icon name="BellRing" :size="13" class="text-muted-foreground" /><span class="font-medium">{{ t('workflows.editor.notifyOn') }}</span>
              <span v-if="!s.notify" class="text-muted-foreground">{{ t('workflows.editor.default', { list: W.notify.channels.map((c) => t(`approvals.channels.${c}`)).join(', ') }) }}</span>
              <span class="flex-1"></span>
              <Button variant="ghost" size="sm" class="h-7 text-xs" @click="s.notify = s.notify ? null : { channels: [...W.notify.channels], required: false }">{{ s.notify ? t('workflows.editor.useDefault') : t('workflows.editor.override') }}</Button>
            </div>
            <template v-if="s.notify">
              <div class="flex flex-wrap gap-1.5" role="group" :aria-label="t('workflows.editor.stepChannels', { n: i + 1 })">
                <button v-for="c in CHANNELS" :key="c.key" type="button" :disabled="c.key === 'in_app'" :aria-pressed="s.notify.channels.includes(c.key)" :class="chipCls(s.notify.channels.includes(c.key), 'h-7 px-2.5')" @click="s.notify.channels = toggleChannel(s.notify.channels, c.key)"><Icon :name="s.notify.channels.includes(c.key) ? 'Check' : iconOf(c.key)" :size="12" />{{ t(`approvals.channels.${c.key}`) }}</button>
              </div>
              <label class="flex items-center gap-2 text-xs"><Switch v-model="s.notify.required" :aria-label="t('workflows.editor.requiredAria', { n: i + 1 })" /><span>{{ t('approvals.channels.required') }}</span></label>
            </template>
          </div>
          <p class="rounded-md bg-muted/40 px-2.5 py-1.5 text-xs text-muted-foreground"><span class="font-medium text-foreground">{{ t('workflows.editor.wouldGoTo') }}</span> {{ pv(i)?.users.map((p) => p.name).join(', ') || t('workflows.editor.nobody') }}<span v-if="pv(i)?.escalated" class="text-warning"> · {{ t('workflows.editor.escalated') }}</span></p>
          <p v-if="!capOk(i)" class="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/5 px-2.5 py-1.5 text-xs text-destructive" role="alert"><Icon name="TriangleAlert" :size="13" class="mt-px shrink-0" /><span>{{ t('workflows.editor.capacity', { n: pv(i)?.capacity.n ?? s.capacity?.n ?? 0, min: pv(i)?.capacity.min ?? s.capacity?.min ?? 1 }, pv(i)?.capacity.n ?? 0) }}<template v-if="s.required > 1"> {{ t('workflows.editor.capacityWhy', { n: s.required }) }}</template>{{ t('workflows.editor.capacityFix') }}</span></p>
        </div>
        <Button variant="outline" @click="addStep"><Icon name="Plus" :size="14" />{{ t('workflows.editor.addStep') }}</Button>
        <p v-if="error" class="text-sm text-destructive" role="alert">{{ error }}</p>
      </div>
    </div>
    <div class="flex flex-col-reverse gap-2 border-t p-4 sm:flex-row sm:justify-end">
      <Button variant="outline" @click="emit('update:open', false)">{{ t('common.cancel') }}</Button>
      <Button :disabled="!valid || !canManage || saving" @click="save"><Icon :name="saving ? 'LoaderCircle' : 'Check'" :size="14" :class="saving && 'animate-spin'" />{{ t('workflows.editor.save') }}</Button>
    </div>
  </Sheet>
</template>
