<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Textarea } from '@/components/ui/textarea'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ApprovalRequest } from '@/components/app/approvals/types'

// Approve / reject a request (prototype ApproveDialog). A rejection needs a reason; an approval comment is optional.
// Acting under a delegation is labeled.
const props = defineProps<{ open?: boolean; mode: 'approve' | 'reject'; request: ApprovalRequest }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; confirm: [comment: string] }>()

const { t } = useI18n()
const comment = ref('')
watch(
  () => props.open,
  (v) => {
    if (v) comment.value = ''
  },
)
const approve = computed(() => props.mode === 'approve')
const blocked = computed(() => !approve.value && !comment.value.trim())
const subtitle = computed(() => [props.request.typeName, props.request.subjectLabel].filter(Boolean).join(': '))
function confirm() {
  if (blocked.value) return
  emit('confirm', comment.value.trim())
}
</script>

<template>
  <AppDialog kind="confirm" :open="open" :title="t(approve ? 'approvals.dialog.approveTitle' : 'approvals.dialog.rejectTitle', { no: request.number })" :description="subtitle || undefined" @update:open="emit('update:open', $event)">
    <p v-if="request.actingFor && !request.actingFor.self" class="flex items-center gap-2 rounded-lg border border-c3/30 bg-c3/10 px-3 py-2 text-sm"><Icon name="Forward" :size="15" />{{ t('approvals.dialog.actingFor', { name: request.actingFor.forName, until: request.actingFor.until }) }}</p>
    <div class="grid gap-1.5">
      <label for="ap-c" :class="['text-sm font-medium', !approve && `after:ml-0.5 after:text-destructive after:content-['*']`]">{{ approve ? t('approvals.dialog.comment') : t('approvals.dialog.reason') }}</label>
      <Textarea id="ap-c" v-model="comment" :rows="3" :placeholder="approve ? t('approvals.dialog.commentPlaceholder') : t('approvals.dialog.reasonPlaceholder')" />
      <p v-if="!approve" class="text-xs text-muted-foreground">{{ t('approvals.dialog.reasonHint') }}</p>
    </div>
    <template #footer>
      <Button :variant="approve ? 'default' : 'destructive'" :disabled="blocked" @click="confirm"><Icon :name="approve ? 'Check' : 'X'" :size="14" />{{ approve ? t('approvals.approve') : t('approvals.reject') }}</Button>
    </template>
  </AppDialog>
</template>
