<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { computed, ref, watch } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import { useApprovalGate } from '@/components/app/approvals/useApprovalGate'
import { approvalGateClient } from '@/components/app/record-actions/approvalGateClient'
import { ApiError } from '@/app/lib/api'
import { checkDelete, deleteRecord, isConfirmed, type DeleteCheck, type DeleteDependency } from '@/components/app/delete-dialog/deleteCheck'
import { NotSavedYet } from '@/app/lib/held'

/**
 * Delete gate (prototype DeleteDialog). With `module` + `uuid` it runs the backend's delete check on open
 * (GET /{module}/{uuid}/delete/check), lists what depends on the record, and once the user types YES calls
 * DELETE /{module}/{uuid}/delete, then emits `deleted` and closes. Without them it shows `deps`/`blocking` as given
 * and emits `confirm` for the caller to delete. While the delete waits for approval (the check says so) it asks for one
 * instead: no YES to type, since nothing is deleted yet; "This needs approval" opens with the route and a note.
 */
const props = withDefaults(
  defineProps<{ open?: boolean; name: string; title?: string; module?: string; uuid?: string; deps?: DeleteDependency[]; blocking?: boolean }>(),
  { open: false, deps: () => [], blocking: false },
)
const emit = defineEmits<{ 'update:open': [value: boolean]; confirm: []; deleted: [] }>()

const { t } = useI18n()
const { gate } = useApprovalGate(approvalGateClient())
const yes = ref('')
const checking = ref(false)
const deleting = ref(false)
const checkError = ref('')
const deleteError = ref('')
const error = computed(() => checkError.value || deleteError.value)
const found = ref<DeleteCheck | null>(null)
const asks = computed(() => found.value?.approval ?? null)
const remote = computed(() => !!(props.module && props.uuid))
const deps = computed(() => found.value?.deps ?? props.deps)
const blocking = computed(() => found.value?.blocking ?? props.blocking)
const canDelete = computed(() => !checking.value && !deleting.value && !blocking.value && !checkError.value && isConfirmed(yes.value))
let ctrl: AbortController | null = null

async function runCheck() {
  if (!remote.value) return
  ctrl?.abort()
  ctrl = new AbortController()
  checking.value = true
  checkError.value = ''
  found.value = null
  try {
    found.value = await checkDelete(props.module!, props.uuid!, ctrl.signal)
  } catch (e) {
    if ((e as Error)?.name !== 'AbortError') checkError.value = t('deleteDialog.checkFailed')
  } finally {
    checking.value = false
  }
}

watch(
  () => props.open,
  (v) => {
    if (v) {
      yes.value = ''
      deleting.value = false
      deleteError.value = ''
      void runCheck()
    } else ctrl?.abort()
  },
  { immediate: true },
)

async function onDelete() {
  if (!canDelete.value) return
  if (!remote.value) return emit('confirm')
  deleting.value = true
  deleteError.value = ''
  try {
    await deleteRecord(props.module!, props.uuid!)
    emit('deleted')
    emit('update:open', false)
  } catch (e) {
    // switched on since the dialog opened: check again, which turns it into a request
    if (e instanceof ApiError && e.status === 409) await runCheck()
    else if (!(e instanceof NotSavedYet)) deleteError.value = t('deleteDialog.deleteFailed')
  } finally {
    deleting.value = false
  }
}

/** Asks for the delete: closes, then the approval dialog opens on the page. */
async function onAsk() {
  if (!asks.value) return
  const module = asks.value
  emit('update:open', false)
  await gate(`${module}.delete`, { type: module, id: props.uuid!, label: props.name }, async () => {
    await deleteRecord(props.module!, props.uuid!) // switched off meanwhile
    emit('deleted')
  })
}
</script>

<template>
  <AppDialog kind="confirm" :open="open" :title="asks ? t('deleteDialog.requestTitle', { name }) : title || t('deleteDialog.title', { name })" :description="asks ? t('deleteDialog.needsApproval') : t('deleteDialog.cantUndo')" @update:open="emit('update:open', $event)">
    <div v-if="checking" class="flex items-center gap-2 text-sm text-muted-foreground" role="status"><Icon name="LoaderCircle" :size="15" class="animate-spin" />{{ t('deleteDialog.checking') }}</div>
    <template v-else>
      <div v-if="deps.length" :class="['rounded-lg border p-3 text-sm', blocking ? 'border-destructive/40 bg-destructive/5' : 'bg-muted/40']">
        <p class="font-medium">{{ blocking ? t('deleteDialog.blocking') : t('deleteDialog.affected') }}</p>
        <ul class="mt-1.5 grid gap-1"><li v-for="d in deps" :key="d.label" class="flex items-center gap-2"><Icon :name="d.icon || 'Link'" :size="14" class="text-muted-foreground" />{{ d.label }}</li></ul>
      </div>
      <div v-if="!blocking && !asks" class="grid gap-1.5">
        <label for="del-yes" class="text-sm"><I18nT keypath="deleteDialog.typeToConfirm" scope="global"><template #word><span class="font-mono font-semibold">YES</span></template></I18nT></label>
        <Input id="del-yes" v-model="yes" autocomplete="off" autocapitalize="characters" spellcheck="false" @keydown.enter="onDelete" />
      </div>
    </template>
    <p v-if="error" class="flex items-center gap-2 text-xs text-destructive" role="alert">{{ error }}<button v-if="checkError && remote" type="button" class="font-medium underline-offset-4 hover:underline" @click="runCheck">{{ t('deleteDialog.retry') }}</button></p>
    <template #footer>
      <Button v-if="!blocking && asks" :disabled="checking" @click="onAsk"><Icon name="Stamp" :size="14" />{{ t('deleteDialog.request') }}</Button>
      <Button v-else-if="!blocking" variant="destructive" :disabled="!canDelete" @click="onDelete"><Icon :name="deleting ? 'LoaderCircle' : 'Trash2'" :size="14" :class="deleting && 'animate-spin'" />{{ t('deleteDialog.delete') }}</Button>
    </template>
  </AppDialog>
</template>
