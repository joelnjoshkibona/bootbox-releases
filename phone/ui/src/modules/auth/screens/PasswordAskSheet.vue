<script setup lang="ts">
import { INPUT } from '@/app/lib/systemInput'
import Btn from '@/components/ui/Btn.vue'
import Sheet from '@/components/ui/Sheet.vue'
import { ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { serverError } from '../pages/account'

/**
 * A step that asks for the password first (prototype pwask: New recovery codes, Stop using the app): its words, the
 * password, and the button that runs it. A wrong password stays here with the server's words under the field.
 */
const props = defineProps<{ open: boolean; title: string; text: string; action: string; tone?: 'primary' | 'destructive'; run: (password: string) => Promise<void> }>()
const emit = defineEmits<{ close: [] }>()
const { t } = useI18n()
const id = useId()

const password = ref('')
const error = ref('')
const busy = ref(false)
watch(() => props.open, (o) => {
  if (!o) return
  password.value = ''
  error.value = ''
})

async function go() {
  if (busy.value) return
  if (!password.value) {
    error.value = t('account.ask.needed')
    return
  }
  busy.value = true
  error.value = ''
  try {
    await props.run(password.value)
    emit('close')
  } catch (e) {
    error.value = serverError(e, ['password'], t('account.ask.failed')).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Sheet :open="open" :title="title" @close="emit('close')">
    <form class="grid gap-3 px-4 pb-4" data-testid="password-ask" @submit.prevent="go">
      <p class="text-sm text-muted-foreground">{{ text }}</p>
      <div class="grid gap-1.5">
        <label :for="id" class="text-sm font-medium">{{ t('account.ask.password') }}</label>
        <input :id="id" v-model="password" type="password" autocomplete="current-password" :aria-invalid="!!error" :aria-describedby="`${id}-hint`" :class="INPUT" />
        <span v-if="error" :id="`${id}-hint`" class="text-xs text-destructive">{{ error }}</span>
      </div>
      <button type="submit" class="hidden" tabindex="-1" aria-hidden="true" />
    </form>
    <template #footer><Btn full :v="tone === 'destructive' ? 'destructive' : 'primary'" :disabled="busy" @click="go">{{ action }}</Btn></template>
  </Sheet>
</template>
