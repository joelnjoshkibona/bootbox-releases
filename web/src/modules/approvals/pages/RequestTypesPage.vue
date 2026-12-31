<script setup lang="ts">
import { CHANNELS } from '@/components/app/approvals'
import { useTabQuery } from '@/components/app/module-page'
import { Skeleton } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Switch } from '@/components/ui/switch'
import { Tabs } from '@/components/ui/tabs'
import { openModal } from '@/app/composables/useModal'
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { approvalsApi, type Workflow, type WorkflowAction, type WorkflowStep } from '@/modules/approvals/pages/approvals'
import WorkflowEditorSheet from '@/modules/approvals/pages/WorkflowEditorSheet.vue'
import { NotSavedYet } from '@/app/lib/held'

/*
 * /:org/approval-workflows (prototype RequestTypesPage): everything a user can do to a record, by module, one row each
 * with a switch: on, it waits for sign-off (its steps as chips with who approves and how they are told, and its open
 * requests); off, it runs at once. Tabs in ?tab=, the top bar's search finds an action. The first time one is switched on
 * the server makes its workflow, with the owner as its one step; choosing the row edits the steps in the side sheet. A
 * workflow whose step can't be met is flagged and can't be switched on.
 */
const { t, te } = useI18n()
const auth = useAuthStore()
const route = useRoute()

const actions = ref<WorkflowAction[] | null>(null)
const failed = ref(false)
const busy = ref<string | null>(null)
async function load() {
  failed.value = false
  try {
    actions.value = await approvalsApi.actions()
  } catch {
    failed.value = true
  }
}
onMounted(load)

const canManage = () => !auth.viewAs && auth.can('RequestTypes.edit')
const isOn = (a: WorkflowAction) => !!a.workflow?.active
const moduleOf = (a: WorkflowAction) => (te(`workflows.modules.${a.module}`) ? t(`workflows.modules.${a.module}`) : a.module_title)
// the platform's own in the user's language; a product's action as its module says it
const KNOWN: Record<string, string> = { 'Users.changeMainRole': 'mainRole', 'Users.removeFromLocation': 'fromLocation', 'Users.removeFromOrganization': 'fromOrganization', 'Users.forceResetPassword': 'resetLink' }
const labelOf = (a: WorkflowAction) => (a.kind !== 'action' ? t(`workflows.kinds.${a.kind}`) : KNOWN[a.code] ? t(`workflows.known.${KNOWN[a.code]}`) : a.label)
const effectOf = (a: WorkflowAction) => (a.kind !== 'action' ? t(`workflows.kinds.${a.kind}Effect`) : KNOWN[a.code] ? t(`workflows.known.${KNOWN[a.code]}Effect`) : a.effect)

const all = computed(() => actions.value ?? [])
const tabs = computed(() => [
  { value: 'all', label: t('workflows.tabs.all'), count: all.value.length },
  { value: 'on', label: t('workflows.tabs.on'), count: all.value.filter(isOn).length },
  { value: 'off', label: t('workflows.tabs.off'), count: all.value.filter((a) => !isOn(a)).length },
])
const tab = useTabQuery(() => tabs.value.map((x) => x.value))
const groups = computed(() => {
  const q = String(route.query.search ?? '').trim().toLowerCase()
  const shown = all.value.filter((a) => (tab.value === 'all' || isOn(a) === (tab.value === 'on')) && (!q || `${labelOf(a)} ${a.label} ${a.code} ${moduleOf(a)} ${a.workflow?.name ?? ''}`.toLowerCase().includes(q)))
  return [...new Set(shown.map((a) => a.module))].map((module) => {
    const of = all.value.filter((a) => a.module === module)
    return { module, title: moduleOf(of[0]), rows: shown.filter((a) => a.module === module), on: of.filter(isOn).length, of: of.length }
  })
})

const channelsOf = (w: Workflow, s: WorkflowStep) => (s.notify ? s.notify.channels : w.notify.channels)
const iconOf = (c: string) => CHANNELS.find((x) => x.key === c)?.icon ?? 'Bell'
const approversText = (s: WorkflowStep) => (s.required > 1 ? t('workflows.chip.nOf', { n: s.required }) : t('workflows.chip.anyOf')) + s.approvers.map((a) => a.label).join(', ')

function edit(a: WorkflowAction) {
  if (!a.workflow) return
  openModal(WorkflowEditorSheet, {
    workflow: a.workflow,
    action: { ...a, label: `${moduleOf(a)}: ${labelOf(a)}` },
    canManage: canManage(),
    onSaved: () => {
      toast(t('workflows.saved'), t('workflows.savedBody'), 'Workflow')
      void load()
    },
  })
}
async function toggle(a: WorkflowAction, on: boolean) {
  if (on && a.workflow?.can_be_met === false) {
    toast(t('workflows.fixFirst'), t('workflows.fixFirstBody'), 'TriangleAlert')
    return
  }
  busy.value = a.code
  try {
    a.workflow = await approvalsApi.setActionActive(a.code, on)
    const name = `${moduleOf(a)}: ${labelOf(a)}`
    if (on) toast(t('workflows.on'), t('workflows.onBody', { name, steps: a.workflow.steps.map((s) => s.name).join(', ') }), 'Workflow')
    else toast(t('workflows.off'), a.workflow.open_count ? t('workflows.offOpen', { name, n: a.workflow.open_count }, a.workflow.open_count) : t('workflows.offBody', { name }), 'Workflow')
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('workflows.failed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    busy.value = null
  }
}
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div><h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('workflows.title') }}</h2><p class="text-sm text-muted-foreground">{{ t('workflows.subtitle') }}</p></div>
    <div v-if="failed" class="grid justify-items-center gap-2 rounded-xl border border-dashed p-10 text-center" role="alert">
      <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('workflows.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="load">{{ t('requests.retry') }}</Button>
    </div>
    <Skeleton v-else-if="actions === null" />
    <template v-else>
      <div class="-mx-1 overflow-x-auto px-1"><Tabs v-model="tab" :items="tabs" /></div>
      <section v-for="(g, gi) in groups" :key="g.module" class="kpi overflow-hidden rounded-xl border bg-card shadow-sm" :style="{ animationDelay: gi * 50 + 'ms' }" :aria-label="g.title">
        <h3 class="flex items-center justify-between gap-3 border-b bg-muted/30 px-4 py-2.5 text-sm font-semibold">{{ g.title }}<span class="tnum text-xs font-normal text-muted-foreground">{{ t('workflows.groupCount', { n: g.on, of: g.of }) }}</span></h3>
        <ul class="divide-y">
          <li v-for="a in g.rows" :key="a.code" class="relative flex items-start gap-3 px-4 py-3" :data-action="a.code">
            <span :class="['grid h-9 w-9 shrink-0 place-items-center rounded-lg', isOn(a) ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground']"><Icon :name="a.icon ?? 'Stamp'" :size="17" /></span>
            <div class="min-w-0 flex-1">
              <button v-if="a.workflow" type="button" class="block text-left text-sm font-medium after:absolute after:inset-0 after:content-['']" :aria-label="t('workflows.editSteps', { name: `${g.title}: ${labelOf(a)}` })" @click="edit(a)">{{ labelOf(a) }}</button>
              <p v-else class="text-sm font-medium">{{ labelOf(a) }}</p>
              <p class="text-xs text-muted-foreground">{{ isOn(a) ? t('workflows.whenApproved', { effect: effectOf(a) }) : t('workflows.runsAtOnce') }} <span class="font-mono text-[11px]">{{ isOn(a) ? a.code : a.permission }}</span></p>
              <template v-if="isOn(a) && a.workflow">
                <ol class="mt-2 flex flex-wrap items-center gap-1.5 text-xs">
                  <template v-for="(s, si) in a.workflow.steps" :key="s.uuid ?? si">
                    <li class="rounded-md border bg-muted/40 px-2 py-1">
                      <span class="font-medium">{{ si + 1 }}. {{ s.name }}</span><span class="text-muted-foreground"> · {{ approversText(s) }}</span>
                      <span class="ml-1.5 inline-flex translate-y-0.5 items-center gap-0.5 text-muted-foreground" role="img" :aria-label="t('workflows.notifiesOn', { list: channelsOf(a.workflow, s).map((c) => t(`approvals.channels.${c}`)).join(', ') })"><Icon v-for="c in channelsOf(a.workflow, s)" :key="c" :name="iconOf(c)" :size="11" /><Icon v-if="s.notify?.required" name="Asterisk" :size="10" class="text-warning" /></span>
                    </li>
                    <Icon v-if="si < a.workflow.steps.length - 1" name="ChevronRight" :size="13" class="text-muted-foreground" />
                  </template>
                </ol>
                <p v-if="a.workflow.scope === 'location'" class="mt-1.5 text-xs text-muted-foreground">{{ t('workflows.scope.location') }}</p>
                <p v-if="a.workflow.can_be_met === false" class="mt-2 flex items-start gap-2 rounded-md bg-destructive/5 px-2.5 py-1.5 text-xs text-destructive"><Icon name="TriangleAlert" :size="13" class="mt-px shrink-0" />{{ t('workflows.cantBeMetNote') }}</p>
              </template>
            </div>
            <div class="relative z-10 flex shrink-0 items-center gap-2">
              <span v-if="a.workflow?.open_count" class="rounded-full bg-warning/15 px-2 py-0.5 text-[11px] font-medium text-warning">{{ t('workflows.open', { n: a.workflow.open_count }) }}</span>
              <Switch :model-value="isOn(a)" :disabled="!canManage() || busy === a.code" :aria-label="t('workflows.switch', { name: `${g.title}: ${labelOf(a)}` })" @update:model-value="toggle(a, $event)" />
            </div>
          </li>
        </ul>
      </section>
      <p v-if="!groups.length" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">{{ tab === 'on' && !route.query.search ? t('workflows.noneOn') : t('workflows.empty') }}</p>
      <p class="flex items-start gap-1.5 text-xs text-muted-foreground"><Icon name="Info" :size="13" class="mt-px shrink-0" />{{ t('workflows.never') }}</p>
    </template>
  </div>
</template>
