<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { AppDialog } from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { keepDraftOnClose, type DraftSummary, type FormDraft } from '@/components/app/drafts'
import { onAsked } from '@/app/lib/held'
import { useAuthStore } from '@/app/stores/auth'
import { AskingFooter } from '@/components/app/forms/AskingFooter'
import { openFormState, serializeForm, type FormContext } from '@/app/forms'
import { onChange } from '@/app/dialogs/changes'
import { isTopModal, useModalId } from '@/app/composables/modalScope'

/*
 * Where a form is drawn: a form is written once, and its host is a dialog (AppDialog, kind form) or, after Open full
 * page, a page with the same body and its status and actions in a sticky save bar. Given the form's `draft`, every
 * close keeps it at once (keepDraftOnClose): the toast says "Kept as a draft", a failed save keeps the form open, and
 * Open full page takes the draft along quietly.
 *
 *   <FormHost :open="open" :page="page" :context="context" :draft="draft" :title="…" @update:open="…">
 *     …fields… <template #status><DraftStatus :draft="draft" /></template> <template #footer><Button type="submit">…</template>
 *   </FormHost>
 */
const props = withDefaults(
  defineProps<{
    open?: boolean
    title: string
    description?: string
    size?: 'sm' | 'md' | 'lg' | '3xl' | 'xl'
    page?: boolean
    context?: FormContext
    draft?: FormDraft
    /** The word on Close when the form is done and only shows its result (a key made, a link to copy): "Done". */
    closeLabel?: string
    /** A form without a draft may still ask before it closes. */
    beforeClose?: (reason: 'close' | 'full-page') => boolean | Promise<boolean>
  }>(),
  { open: false, description: undefined, size: undefined, page: false, context: undefined, draft: undefined, closeLabel: undefined, beforeClose: undefined },
)
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const keep = props.draft ? keepDraftOnClose(props.draft) : null
async function askFirst(reason: 'close' | 'full-page' = 'close'): Promise<boolean> {
  if (keep) return keep.beforeClose(reason)
  return props.beforeClose ? props.beforeClose(reason) : true
}

/* a form opened with a draft to resume (Open full page took it along, or a link names it): resumed once it is armed */
if (props.draft && props.context?.draft) {
  const draft = props.draft
  const key = props.context.draft
  let resumed = false
  watch(
    () => draft.armed.value,
    (armed) => {
      if (!armed || resumed) return
      resumed = true
      void draft.resume({ record_key: key } as DraftSummary)
    },
    { immediate: true },
  )
}

/* the open form in the link: its host's close is the one a link without form= uses */
const dialog = ref<InstanceType<typeof AppDialog> | null>(null)
const entry = computed(() => (props.context && openFormState.current?.context === props.context ? openFormState.current : null))
onMounted(() => {
  if (entry.value) entry.value.requestClose = () => void dialog.value?.requestClose()
})
onBeforeUnmount(() => {
  if (entry.value) entry.value.requestClose = undefined
})

/** Open full page: the form at /:org/form with the same settings and its draft. */
const fullPage = computed(() =>
  entry.value
    ? () => {
        const query = { ...serializeForm(entry.value), ...(props.draft?.key.value ? { draft: props.draft.key.value } : {}) }
        void router.push({ name: 'form-page', params: { org: route.params.org }, query })
      }
    : undefined,
)

/* while saving waits for approval (the profile says so; the server decides) the main button says "Request to …", and the
   form closes once its request is sent: useFormDraft has dropped its draft */
const auth = useAuthStore()
const recordId = () => (props.draft?.isEdit ? props.draft.key.value : null)
const askWord = computed(() => {
  const d = props.draft
  if (!d || !auth.waits(`${d.module}.${d.isEdit ? 'edit' : 'create'}`)) return null
  return t(d.isEdit ? 'forms.requestSave' : 'forms.requestCreate')
})
if (props.draft)
  onAsked(props.draft.module, recordId, () => {
    emit('update:open', false)
    if (props.page) router.back()
  })

/* the record it edits changed elsewhere (another tab, a dialog on top): its values are never overwritten, a note says so
   and Save still checks the version (a stale one is refused) */
const changedElsewhere = ref(false)
const modalId = useModalId()
if (props.draft?.isEdit) {
  const d = props.draft
  onChange(d.module, (c) => {
    if (c.change === 'updated' && c.id !== null && String(c.id) === String(d.key.value) && (c.elsewhere || !isTopModal(modalId))) changedElsewhere.value = true
  })
}

/* as a page: Close (and Back) keep the draft, then return */
async function leavePage() {
  if ((await askFirst()) === false) return
  emit('update:open', false)
  router.back()
}
</script>

<template>
  <div v-if="page" class="mx-auto grid max-w-[760px] grid-cols-[minmax(0,1fr)] gap-4 pb-28" data-testid="form-page">
    <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ title }}</h2>
    <p v-if="description" class="-mt-2 text-sm text-muted-foreground">{{ description }}</p>
    <Card class="grid gap-4 p-4 sm:p-6"><p v-if="changedElsewhere" class="flex items-start gap-2 rounded-md bg-warning/10 px-3 py-2 text-sm" role="status" data-testid="form-changed-elsewhere"><Icon name="TriangleAlert" :size="15" class="mt-0.5 shrink-0 text-warning" />{{ t('forms.changedElsewhere') }}</p><slot /></Card>
    <div v-if="keep?.failed" class="flex flex-wrap items-center gap-2 rounded-md bg-destructive/10 px-4 py-2.5 text-sm" role="alert" data-testid="draft-failed">
      <Icon name="CloudOff" :size="15" class="text-destructive" /><span class="mr-auto">{{ t('appDialog.draftFailed') }}</span>
      <Button size="sm" variant="outline" @click="leavePage">{{ t('appDialog.tryAgain') }}</Button>
      <Button size="sm" variant="ghost" @click="router.back()">{{ t('appDialog.closeWithoutSaving') }}</Button>
    </div>
    <div class="fixed inset-x-0 bottom-[var(--kb,0px)] z-30 border-t bg-background/95 px-4 py-3 backdrop-blur lg:left-[var(--sidebar-w,240px)]" style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px))" data-testid="form-savebar">
      <div class="mx-auto flex max-w-[760px] flex-wrap items-center gap-2">
        <Button variant="outline" data-testid="dialog-close" @click="leavePage">{{ closeLabel ?? t('appDialog.close') }}</Button>
        <div class="mr-auto min-w-0 text-xs text-muted-foreground" role="status"><slot name="status" /></div>
        <div class="flex flex-wrap items-center gap-2" data-dialog-actions><AskingFooter :word="askWord"><slot name="footer" /></AskingFooter></div>
      </div>
    </div>
  </div>
  <AppDialog
    v-else
    ref="dialog"
    kind="form"
    :open="open"
    :title="title"
    :description="description"
    :size="size"
    :close-label="closeLabel"
    :full-page="fullPage"
    :before-close="askFirst"
    :close-failed="keep?.failed"
    @update:open="(v) => emit('update:open', v)"
  >
    <p v-if="changedElsewhere" class="flex items-start gap-2 rounded-md bg-warning/10 px-3 py-2 text-sm" role="status" data-testid="form-changed-elsewhere"><Icon name="TriangleAlert" :size="15" class="mt-0.5 shrink-0 text-warning" />{{ t('forms.changedElsewhere') }}</p>
    <slot />
    <template v-if="$slots.status" #status><slot name="status" /></template>
    <template v-if="$slots.footer" #footer><AskingFooter :word="askWord"><slot name="footer" /></AskingFooter></template>
  </AppDialog>
</template>
