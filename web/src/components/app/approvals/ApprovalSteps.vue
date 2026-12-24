<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { openModal, type ModalHandle } from '@/app/composables/useModal'
import { computed } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import ApproveDialog from '@/components/app/approvals/ApproveDialog.vue'
import { agoLong, initials, type ApprovalDecision, type ApprovalRequest, type StepState } from '@/components/app/approvals/types'

/**
 * Approval step timeline (prototype ApprovalSteps). Full: one row per step with its state circle, rule, who can
 * approve and why (role at which location), escalation / short-step chips and the decisions so far.
 * Compact: list-row dots, 20×6px each. The page's Approve / Reject buttons call `decide(mode)` (exposed);
 * the dialog then emits `approve(comment)` or `reject(reason)`.
 */
const props = withDefaults(defineProps<{ request: ApprovalRequest; compact?: boolean }>(), { compact: false })
const emit = defineEmits<{ approve: [comment: string]; reject: [reason: string] }>()

const { t } = useI18n()
const steps = computed(() => props.request.steps)

function decide(mode: 'approve' | 'reject') {
  if (!props.request.actingFor) return
  const m: ModalHandle = openModal(ApproveDialog, {
    mode,
    request: props.request,
    onConfirm: (comment: string) => {
      m.close()
      if (mode === 'approve') emit('approve', comment)
      else emit('reject', comment)
    },
  })
}
defineExpose({ decide })

const dot = (s: StepState) => (s === 'done' ? 'bg-c1' : s === 'current' ? 'bg-warning' : s === 'rejected' ? 'bg-destructive' : 'bg-muted-foreground/25')
const circle = (s: StepState) => (s === 'done' ? 'border-c1 text-c1' : s === 'current' ? 'border-warning text-warning' : s === 'rejected' ? 'border-destructive text-destructive' : 'border-border text-muted-foreground')
const icon = (s: StepState) => (s === 'done' ? 'Check' : s === 'current' ? 'Hourglass' : s === 'rejected' ? 'X' : 'Circle')
const ago = (d: ApprovalDecision) => {
  const p = agoLong(d.at)
  return p.key === 'justNow' ? t('approvals.ago.justNow') : t(`approvals.ago.${p.key}`, { n: p.n })
}
</script>

<template>
  <div v-if="compact" class="flex items-center gap-1" role="img" :aria-label="t('approvals.steps.position', { n: Math.min(request.currentStep + 1, steps.length), total: steps.length })">
    <span v-for="(s, i) in steps" :key="i" :title="s.name" :class="['h-1.5 w-5 rounded-full', dot(s.state)]"></span>
  </div>
  <template v-else>
    <ol class="relative grid gap-5 before:absolute before:bottom-3 before:left-[15px] before:top-3 before:w-px before:bg-border">
      <li v-for="(s, i) in steps" :key="i" class="relative flex gap-3">
        <span :class="['relative z-[1] grid h-8 w-8 shrink-0 place-items-center rounded-full border-2 bg-card', circle(s.state)]"><Icon :name="icon(s.state)" :size="14" /></span>
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <p class="font-medium">{{ t('approvals.steps.title', { n: i + 1, name: s.name }) }}</p>
            <span v-if="s.state === 'current'" class="rounded-full bg-warning/15 px-2 py-0.5 text-[11px] font-medium text-warning">{{ t('approvals.steps.waiting', { got: s.got, need: s.need }) }}</span>
            <span v-else-if="s.state === 'done'" class="rounded-full bg-c1/15 px-2 py-0.5 text-[11px] font-medium">{{ t('approvals.steps.done') }}</span>
          </div>
          <p class="text-xs text-muted-foreground">{{ s.rule }}</p>
          <div v-if="s.state === 'current' || s.state === 'waiting'" class="mt-2 flex flex-wrap items-center gap-1.5">
            <span class="text-xs text-muted-foreground">{{ s.state === 'current' ? t('approvals.steps.canApprove') : t('approvals.steps.willGoTo') }}</span>
            <span v-for="pp in s.users" :key="pp.id" class="inline-flex items-center gap-1.5 rounded-full border bg-background py-0.5 pl-0.5 pr-2 text-xs" :title="pp.why"><span class="grid h-5 w-5 place-items-center rounded-full bg-primary/10 text-[9px] font-semibold uppercase text-primary">{{ initials(pp.name) }}</span>{{ pp.name }}<span v-if="pp.why" class="hidden text-muted-foreground sm:inline">· {{ pp.why }}</span></span>
            <span v-if="s.escalated" class="inline-flex items-center gap-1 rounded-full bg-warning/15 px-2 py-0.5 text-[11px] font-medium text-warning"><Icon name="ArrowUp" :size="11" />{{ t('approvals.steps.escalated') }}</span>
            <span v-if="s.short" class="inline-flex items-center gap-1 rounded-full bg-destructive/10 px-2 py-0.5 text-[11px] font-medium text-destructive"><Icon name="UserRoundX" :size="11" />{{ t('approvals.steps.short', { need: s.need, required: s.required ?? s.need }) }}</span>
          </div>
          <ul v-if="s.decisions.length" class="mt-2 grid gap-2">
            <li v-for="(a, ai) in s.decisions" :key="ai" :class="['rounded-lg border p-2.5 text-sm', a.decision === 'rejected' ? 'border-destructive/30 bg-destructive/5' : 'bg-muted/30']">
              <p>
                <I18nT :keypath="a.decision === 'rejected' ? 'approvals.decision.rejected' : 'approvals.decision.approved'" scope="global"><template #name><span class="font-medium">{{ a.by }}</span></template></I18nT>
                <template v-if="a.actedBy"> <span class="text-muted-foreground">{{ t('approvals.decision.delegated', { name: a.actedBy }) }}</span></template>
                <span class="text-xs text-muted-foreground"> · {{ ago(a) }}</span>
              </p>
              <p v-if="a.comment" class="mt-0.5 text-muted-foreground">“{{ a.comment }}”</p>
            </li>
          </ul>
        </div>
      </li>
    </ol>
  </template>
</template>
