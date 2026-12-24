<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import Btn from '@/components/ui/Btn.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import Label from '@/components/ui/Label.vue'
import Sheet from '@/components/ui/Sheet.vue'

/**
 * Approve or reject with a words (the website's ApproveDialog): a rejection needs a reason, an approval comment is
 * optional. Emits `confirm` with the trimmed text; the page does the request and closes the sheet.
 */
const props = defineProps<{ open: boolean; mode: 'approve' | 'reject'; number: string; sub?: string; busy?: boolean; acting?: string }>()
const emit = defineEmits<{ close: []; confirm: [comment: string] }>()
const { t } = useI18n()
const comment = ref('')
const tried = ref(false)
watch(() => props.open, (o) => {
  if (o) {
    comment.value = ''
    tried.value = false
  }
})
const approve = computed(() => props.mode === 'approve')
function confirm() {
  tried.value = true
  if (!approve.value && !comment.value.trim()) return
  emit('confirm', comment.value.trim())
}
</script>

<template>
  <Sheet :open="open" :title="t(approve ? 'approvals.dialog.approveTitle' : 'approvals.dialog.rejectTitle', { no: number })" :sub="sub" @close="emit('close')">
    <div class="px-5 pb-4">
      <p v-if="acting" class="mb-4 rounded-lg border border-primary/30 bg-primary/10 px-3 py-2 text-sm">{{ acting }}</p>
      <Label>{{ approve ? t('approvals.dialog.comment') : t('approvals.dialog.reason') }}</Label>
      <textarea v-model="comment" rows="3" :placeholder="approve ? t('approvals.dialog.commentPlaceholder') : t('approvals.dialog.reasonPlaceholder')" :aria-label="approve ? t('approvals.dialog.comment') : t('approvals.dialog.reason')" class="w-full rounded-md border bg-background px-3 py-2 text-sm outline-none focus:border-primary"></textarea>
      <p v-if="!approve" class="mt-1.5 text-xs text-muted-foreground">{{ t('approvals.dialog.reasonHint') }}</p>
      <ErrorLine :show="tried && !approve && !comment.trim()">{{ t('phone.waiting.reasonErr') }}</ErrorLine>
    </div>
    <template #footer>
      <div class="grid grid-cols-[1fr_2fr] gap-2">
        <Btn v="outline" @click="emit('close')">{{ t('approvals.cancel') }}</Btn>
        <Btn :v="approve ? 'primary' : 'destructive'" :disabled="busy" @click="confirm">{{ approve ? t('approvals.approve') : t('approvals.reject') }}</Btn>
      </div>
    </template>
  </Sheet>
</template>
