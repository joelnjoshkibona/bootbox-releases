<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { computed, ref } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'

/**
 * "Close Inspect the roof?" before a declared action with `confirm` (or `danger`, which also asks for YES) runs.
 * `run` sends it; the dialog stays open, with the reason, when it fails.
 */
const props = defineProps<{ open?: boolean; label: string; icon?: string; name: string; danger?: boolean; effect?: string; run: () => Promise<void> }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const yes = ref('')
const busy = ref(false)
const error = ref('')
const ready = computed(() => !busy.value && (!props.danger || yes.value.trim().toUpperCase() === 'YES'))

async function go() {
  if (!ready.value) return
  busy.value = true
  error.value = ''
  try {
    await props.run()
    emit('update:open', false)
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('recordActions.failed')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AppDialog kind="confirm" :open="open" :title="t('recordActions.confirmTitle', { action: label, name })" :description="[effect, danger ? t('recordActions.cantUndo') : effect ? '' : t('recordActions.confirmText')].filter(Boolean).join(' ')" @update:open="emit('update:open', $event)">
    <div v-if="danger" class="grid gap-1.5">
      <label for="action-yes" class="text-sm"><I18nT keypath="recordActions.typeYes" scope="global"><template #word><span class="font-mono font-semibold">YES</span></template></I18nT></label>
      <Input id="action-yes" v-model="yes" autocomplete="off" autocapitalize="characters" spellcheck="false" @keydown.enter="go" />
    </div>
    <p v-if="error" class="text-sm text-destructive" role="alert">{{ error }}</p>
    <template #footer>
      <Button :variant="danger ? 'destructive' : 'default'" :disabled="!ready" data-testid="action-confirm" @click="go"><Icon :name="busy ? 'LoaderCircle' : (icon ?? 'Check')" :size="14" :class="busy && 'animate-spin'" />{{ label }}</Button>
    </template>
  </AppDialog>
</template>
