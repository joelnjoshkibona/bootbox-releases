<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { ApiError } from '@/app/lib/api'
import { retryQueueRun } from '@/app/lib/queue'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * Retry a failed job: "It runs again with the same payload." Confirming posts the retry; the dialog stays open
 * with the reason when the server refuses (422), or with a link to the newer run when the job was already retried (409).
 */
const props = defineProps<{ open?: boolean; uuid: string; job: string; onDone?: (newUuid: string) => void; onOpen?: (uuid: string) => void }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()

const busy = ref(false)
const error = ref('')
const existing = ref<string | null>(null)
watch(
  () => props.open,
  (v) => {
    if (v) {
      busy.value = false
      error.value = ''
      existing.value = null
    }
  },
)

async function confirm() {
  if (busy.value) return
  busy.value = true
  error.value = ''
  existing.value = null
  try {
    const run = await retryQueueRun(props.uuid)
    props.onDone?.(run.uuid)
    emit('update:open', false)
  } catch (e) {
    if (e instanceof ApiError && e.status === 409) {
      existing.value = (e.data as { retried_by_uuid?: string } | null)?.retried_by_uuid ?? null
      error.value = t('queue.retryAlreadyBody')
    } else if (e instanceof ApiError && e.status === 422) error.value = e.message || t('queue.retryRefused')
    else error.value = t('queue.retryFailedBody')
  } finally {
    busy.value = false
  }
}
function openExisting() {
  if (!existing.value) return
  props.onOpen?.(existing.value)
  emit('update:open', false)
}
</script>

<template>
  <AppDialog kind="confirm" :open="open" :title="t('queue.confirm.title')" :description="t('queue.confirm.body')" @update:open="emit('update:open', $event)">
    <p class="truncate rounded-md bg-muted/50 px-3 py-2 text-sm font-medium" data-testid="retry-job-name">{{ job }}</p>
    <div v-if="error" class="grid gap-1.5 text-sm" role="alert" data-testid="retry-error">
      <p class="flex items-start gap-2 text-destructive"><Icon name="CircleAlert" :size="15" class="mt-0.5" />{{ error }}</p>
      <button v-if="existing" type="button" class="justify-self-start text-sm font-medium text-primary underline-offset-4 hover:underline" @click="openExisting">{{ t('queue.retryOpenNew') }}</button>
    </div>
    <template #footer>
      <Button v-if="!existing" :disabled="busy" data-testid="retry-confirm" @click="confirm">
        <Icon :name="busy ? 'LoaderCircle' : 'RotateCw'" :size="14" :class="busy && 'animate-spin'" />{{ t('queue.confirm.confirm') }}
      </Button>
    </template>
  </AppDialog>
</template>
