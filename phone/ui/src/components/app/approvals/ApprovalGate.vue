<script setup lang="ts">
import { ApiError } from '@/app/lib/api'
import type { Change, CoveredRows } from '@/app/lib/held'
import RequestChanges from '@/components/app/approvals/RequestChanges.vue'
import RequestRows from '@/components/app/approvals/RequestRows.vue'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Textarea } from '@/components/ui/textarea'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ApprovalRequest, ApprovalSubject, GatePreview } from '@/components/app/approvals/types'

/**
 * "This needs approval" (prototype NewRequestDialog with a subject). Opened by useApprovalGate when an active
 * workflow applies to `action` (a permission name such as Responses.export). Shows the subject, the route preview and
 * a note; Send for approval calls `send` and emits `requested` with the created request. The action itself runs on
 * the server once the request is approved.
 */
const props = defineProps<{
  open?: boolean
  action: string
  subject: ApprovalSubject
  preview: GatePreview
  /** A create's or an edit's values (saveOrAsk). */
  changes?: Change[]
  creates?: boolean
  /** A batch's or a file's records. */
  rows?: CoveredRows
  /** Said first in the toast once it is sent: a create from a picker says the field stays as it was. */
  sentLine?: string
  send: (input: { action: string; subject: ApprovalSubject; note: string }) => Promise<ApprovalRequest | null>
}>()
const emit = defineEmits<{ 'update:open': [value: boolean]; requested: [request: ApprovalRequest] }>()

const { t } = useI18n()
const note = ref('')
const sending = ref(false)
const error = ref('')
watch(
  () => props.open,
  (v) => {
    if (v) {
      note.value = ''
      error.value = ''
    }
  },
)

async function submit() {
  if (sending.value) return
  sending.value = true
  error.value = ''
  try {
    const req = await props.send({ action: props.action, subject: props.subject, note: note.value.trim() })
    emit('update:open', false)
    if (!req) return // it did not wait any more and was done at once: whoever asked says so
    const body = t('approvals.gate.sentBody', { no: req.number, users: props.preview.steps[0]?.users.join(', ') ?? '' })
    toast(t('approvals.gate.sentTitle'), props.sentLine ? `${props.sentLine} ${body}` : body, 'Send')
    emit('requested', req)
  } catch (e) {
    error.value = e instanceof ApiError && e.message ? e.message : t('approvals.gate.sendFailed')
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <AppDialog :open="open" :title="t('approvals.gate.title')" :description="t('approvals.gate.description')" @update:open="emit('update:open', $event)">
    <div class="grid grid-cols-[minmax(0,1fr)] gap-3">
      <div class="flex items-start gap-3 rounded-lg border p-3"><span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon :name="preview.icon || 'Stamp'" :size="16" /></span><div class="min-w-0 text-sm"><p class="font-medium">{{ preview.typeName }}</p><p class="text-muted-foreground">{{ subject.label }}</p><p v-if="subject.meta" class="text-xs text-muted-foreground">{{ subject.meta }}</p></div></div>
      <div class="grid gap-1.5"><label for="gate-note" class="text-sm font-medium">{{ t('approvals.gate.note') }}</label><Textarea id="gate-note" v-model="note" :rows="3" :placeholder="t('approvals.gate.notePlaceholder')" /></div>
      <div v-if="preview.steps.length" class="rounded-lg border bg-muted/30 p-3 text-sm">
        <p class="font-medium">{{ t('approvals.gate.route') }}</p>
        <p v-if="preview.location" class="text-xs text-muted-foreground">{{ t('approvals.gate.location', { name: preview.location }) }}</p>
        <ol class="mt-2 grid gap-1.5">
          <li v-for="(p, i) in preview.steps" :key="i" class="flex gap-2"><span class="tnum grid h-5 w-5 shrink-0 place-items-center rounded-full bg-background text-[11px] font-semibold ring-1 ring-border">{{ i + 1 }}</span><span class="min-w-0"><span class="font-medium">{{ p.name }}</span> → {{ p.users.join(', ') }}<span v-if="p.escalated" class="text-warning"> {{ t('approvals.gate.escalated') }}</span><span v-if="p.short" class="text-warning"> {{ t('approvals.gate.short') }}</span></span></li>
        </ol>
        <p v-if="preview.effect" class="mt-2 text-xs text-muted-foreground">{{ t('approvals.gate.whenApproved', { effect: preview.effect }) }}</p>
      </div>
      <RequestChanges v-if="changes?.length" :changes="changes" :creates="creates" />
      <RequestRows v-if="rows" :rows="rows" />
      <p v-if="error" class="text-xs text-destructive" role="alert">{{ error }}</p>
    </div>
    <template #footer>
      <Button variant="outline" @click="emit('update:open', false)">{{ t('approvals.cancel') }}</Button>
      <Button :disabled="sending" @click="submit"><Icon :name="sending ? 'LoaderCircle' : 'Send'" :size="14" :class="sending && 'animate-spin'" />{{ t('approvals.gate.send') }}</Button>
    </template>
  </AppDialog>
</template>
