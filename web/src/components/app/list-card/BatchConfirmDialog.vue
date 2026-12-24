<script setup lang="ts">
import { CONFIRM_WORD } from '@/components/app/delete-dialog/deleteCheck'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { computed, ref } from 'vue'
import { I18nT } from 'vue-i18n'

/* asks before a batch action that deletes or cannot be undone, with the count; a delete needs YES typed. */
const props = defineProps<{ open?: boolean; title: string; text: string; action: string; danger?: boolean; typeYes?: boolean; onConfirm: () => void }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const yes = ref('')
const ready = computed(() => !props.typeYes || yes.value === CONFIRM_WORD)
function go() {
  if (!ready.value) return
  props.onConfirm()
  emit('update:open', false)
}
</script>

<template>
  <AppDialog kind="confirm" :open="open" :title="title" :description="text" @update:open="emit('update:open', $event)">
    <div v-if="typeYes" class="grid gap-1.5">
      <label for="batch-yes" class="text-sm"><I18nT keypath="deleteDialog.typeToConfirm" scope="global"><template #word><span class="font-mono font-semibold">YES</span></template></I18nT></label>
      <Input id="batch-yes" v-model="yes" autocomplete="off" autocapitalize="characters" spellcheck="false" data-testid="batch-yes" @keydown.enter="go" />
    </div>
    <template #footer>
      <Button :variant="danger ? 'destructive' : 'default'" :disabled="!ready" data-testid="batch-confirm" @click="go">{{ action }}</Button>
    </template>
  </AppDialog>
</template>
