<script setup lang="ts">
import { backend } from '@/app/backend'
import { INPUT } from '@/app/lib/systemInput'
import { useAuthStore } from '@/app/stores/auth'
import { toast } from '@/components/app/toast'
import Btn from '@/components/ui/Btn.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import Sheet from '@/components/ui/Sheet.vue'
import { computed, reactive, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { passwordRules, serverError } from '../pages/account'

/**
 * Profile › Password (prototype AccountSheets, password): the current one, the new one and the new one again, with the
 * server's rules under it (its length is the organization's, from the profile). PUT /profile/password; the server
 * signs out the user's other phones and browsers, and this phone stays signed in.
 */
const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()
const { t } = useI18n()
const auth = useAuthStore()
const id = useId()

const p = reactive({ current: '', next: '', again: '' })
const tried = ref(false)
const busy = ref(false)
const server = ref<Record<string, string>>({})
watch(() => props.open, (o) => {
  if (!o) return
  Object.assign(p, { current: '', next: '', again: '' })
  tried.value = false
  server.value = {}
})

const min = computed(() => (typeof auth.user?.password_min_length === 'number' ? auth.user.password_min_length : 8))
const own = computed(() => ({
  current: !p.current ? t('account.password.currentNeeded') : '',
  next: !passwordRules(p.next, min.value).ok ? t('account.password.notYet') : '',
  again: p.again !== p.next ? t('account.password.notSame') : '',
}))
const errors = computed(() => ({ ...(tried.value ? own.value : {}), ...server.value }) as Record<string, string>)

async function change() {
  tried.value = true
  server.value = {}
  if (busy.value || Object.values(own.value).some(Boolean)) return
  busy.value = true
  try {
    await backend().account!.changePassword(p.current, p.next)
    toast(t('account.password.changed'), '', 'KeyRound')
    emit('close')
  } catch (e) {
    const f = serverError(e, ['current_password', 'password'], t('account.password.failed'))
    server.value = { [f.field === 'current_password' ? 'current' : f.field === 'password' ? 'next' : 'form']: f.message }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Sheet :open="open" :title="t('account.password.title')" :sub="t('account.password.sub')" @close="emit('close')">
    <form class="grid gap-3 px-4 pb-4" data-testid="password-form" @submit.prevent="change">
      <div class="grid gap-1.5">
        <label :for="`${id}-current`" class="text-sm font-medium">{{ t('account.password.current') }}</label>
        <input :id="`${id}-current`" v-model="p.current" type="password" autocomplete="current-password" :aria-invalid="!!errors.current" :class="INPUT" :aria-describedby="`${id}-current-hint`" />
        <span :id="`${id}-current-hint`" v-if="errors.current" class="text-xs font-normal text-destructive">{{ errors.current }}</span>
      </div>
      <div class="grid gap-1.5">
        <label :for="`${id}-next`" class="text-sm font-medium">{{ t('account.password.next') }}</label>
        <input :id="`${id}-next`" v-model="p.next" type="password" autocomplete="new-password" :aria-invalid="!!errors.next" :class="INPUT" :aria-describedby="`${id}-next-hint`" />
        <span :id="`${id}-next-hint`" v-if="errors.next" class="text-xs font-normal text-destructive">{{ errors.next }}</span>
        <span :id="`${id}-next-hint`" v-else class="text-xs font-normal text-muted-foreground">{{ t('account.password.rules', { n: min }) }}</span>
      </div>
      <div class="grid gap-1.5">
        <label :for="`${id}-again`" class="text-sm font-medium">{{ t('account.password.again') }}</label>
        <input :id="`${id}-again`" v-model="p.again" type="password" autocomplete="new-password" :aria-invalid="!!errors.again" :class="INPUT" :aria-describedby="`${id}-again-hint`" />
        <span :id="`${id}-again-hint`" v-if="errors.again" class="text-xs font-normal text-destructive">{{ errors.again }}</span>
      </div>
      <ErrorLine :show="!!errors.form">{{ errors.form }}</ErrorLine>
      <button type="submit" class="hidden" tabindex="-1" aria-hidden="true" />
    </form>
    <template #footer><Btn full :disabled="busy" @click="change">{{ busy ? t('account.password.changing') : t('account.password.change') }}</Btn></template>
  </Sheet>
</template>
