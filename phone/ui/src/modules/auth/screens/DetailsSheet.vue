<script setup lang="ts">
import { backend } from '@/app/backend'
import { INPUT } from '@/app/lib/systemInput'
import { useAuthStore } from '@/app/stores/auth'
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import OtpBoxes from '@/components/ui/OtpBoxes.vue'
import Sheet from '@/components/ui/Sheet.vue'
import { computed, reactive, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { detailsChanges, detailsErrors, serverError, type Details } from '../pages/account'

/**
 * Profile › Your details (prototype AccountSheets, details): name, username, email and phone in one sheet. A new name
 * saves at once (PUT /profile/update); a new username asks for the password (PUT /profile/username); a new email or
 * phone asks for the password, then a 6-digit code sent to it (POST /profile/contact), and nothing changes until the
 * code is typed (POST /profile/contact/confirm). The server tells the old address.
 */
const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()
const { t } = useI18n()
const auth = useAuthStore()
const id = useId()

const was = (): Details => ({ name: auth.user?.name ?? '', username: auth.user?.username ?? '', email: auth.user?.email ?? '', phone: auth.user?.phone ?? '' })
const form = reactive<Details>(was())
const before = ref<Details>(was())
const password = ref('')
const step = ref<'form' | 'code'>('form')
const code = ref('')
const sent = ref({ to: '', minutes: 5 })
const tried = ref(false)
const busy = ref(false)
const server = ref<Record<string, string>>({})

watch(() => props.open, (o) => {
  if (!o) return
  before.value = was()
  Object.assign(form, before.value)
  password.value = ''
  step.value = 'form'
  code.value = ''
  tried.value = false
  server.value = {}
})

const changes = computed(() => detailsChanges(before.value, form))
const errors = computed(() => {
  const own = tried.value ? detailsErrors(form, changes.value, password.value) : {}
  return Object.fromEntries(Object.entries({ ...Object.fromEntries(Object.entries(own).map(([k, v]) => [k, t(`account.details.${v}`)])), ...server.value }).filter(([, v]) => v)) as Record<string, string>
})

async function refresh() {
  await auth.loadProfile().catch(() => undefined)
}
/** a field's server message goes under the field it is about ('value' is the email or phone being changed) */
function fail(e: unknown) {
  const f = serverError(e, ['name', 'username', 'value', 'password', 'code'], t('account.details.failed'))
  server.value = { [f.field === 'value' ? (changes.value.contact ?? 'form') : f.field]: f.message }
}

async function sendCode() {
  const field = changes.value.contact!
  const r = await backend().account!.startContact(field, form[field].trim(), password.value)
  sent.value = { to: r.sent_to, minutes: r.expires_in_minutes }
}

async function save() {
  tried.value = true
  server.value = {}
  if (busy.value || !changes.value.any || Object.keys(detailsErrors(form, changes.value, password.value)).length) return
  busy.value = true
  const c = changes.value
  try {
    const account = backend().account!
    if (c.name) {
      await account.saveName(form.name.trim())
      before.value = { ...before.value, name: form.name.trim() }
    }
    if (c.username) {
      await account.changeUsername(form.username.trim(), password.value)
      before.value = { ...before.value, username: form.username.trim() }
    }
    if (c.contact) {
      if (c.name || c.username) await refresh()
      await sendCode()
      code.value = ''
      step.value = 'code'
      return
    }
    await refresh()
    toast(c.username ? t('account.details.savedUsername') : t('account.details.saved'), '', 'CircleCheck')
    emit('close')
  } catch (e) {
    fail(e)
    if (c.name || c.username) await refresh()
  } finally {
    busy.value = false
  }
}

async function resend() {
  server.value = {}
  try {
    await sendCode()
    code.value = ''
    toast(t('account.details.resent'), '', 'Send')
  } catch (e) {
    fail(e)
  }
}

async function confirm() {
  if (busy.value || code.value.length !== 6) return
  busy.value = true
  server.value = {}
  const field = changes.value.contact
  try {
    await backend().account!.confirmContact(code.value)
    await refresh()
    toast(field === 'phone' ? t('account.details.phoneChanged') : t('account.details.emailChanged'), '', 'CircleCheck')
    emit('close')
  } catch (e) {
    fail(e)
  } finally {
    busy.value = false
  }
}

const FIELDS = [
  { key: 'name', type: 'text', auto: 'name', mode: 'text' },
  { key: 'username', type: 'text', auto: 'username', mode: 'text' },
  { key: 'email', type: 'email', auto: 'email', mode: 'email' },
  { key: 'phone', type: 'tel', auto: 'tel', mode: 'tel' },
] as const
</script>

<template>
  <Sheet :open="open" :title="step === 'code' ? t('account.details.codeTitle') : t('account.details.title')" :sub="step === 'code' ? t('account.details.codeSub', { to: sent.to }) : t('account.details.sub')" @close="emit('close')">
    <form v-if="step === 'form'" class="grid gap-3 px-4 pb-4" data-testid="details-form" @submit.prevent="save">
      <div v-for="f in FIELDS" :key="f.key" class="grid gap-1.5">
        <label :for="`${id}-${f.key}`" class="text-sm font-medium">{{ t(`account.details.${f.key}`) }}</label>
        <input :id="`${id}-${f.key}`" v-model="form[f.key]" :type="f.type" :inputmode="f.mode" :autocomplete="f.auto" autocapitalize="off" :placeholder="f.key === 'phone' ? t('account.details.phonePh') : undefined" :aria-invalid="!!errors[f.key]" :aria-describedby="`${id}-${f.key}-hint`" :class="INPUT" />
        <span v-if="errors[f.key]" :id="`${id}-${f.key}-hint`" class="text-xs text-destructive">{{ errors[f.key] }}</span>
        <span v-else-if="f.key === 'phone' && changes.phone" :id="`${id}-${f.key}-hint`" class="text-xs text-muted-foreground">{{ t('account.details.phoneHint') }}</span>
      </div>
      <p class="flex items-start gap-1.5 text-xs text-muted-foreground"><Icon name="Info" :size="14" class="mt-px shrink-0" />{{ t('account.details.note') }}</p>
      <div v-if="changes.needsPassword" class="grid gap-1.5">
        <label :for="`${id}-password`" class="text-sm font-medium">{{ t('account.details.password') }}</label>
        <input :id="`${id}-password`" v-model="password" type="password" autocomplete="current-password" :aria-invalid="!!errors.password" :aria-describedby="`${id}-password-hint`" :class="INPUT" />
        <span v-if="errors.password" :id="`${id}-password-hint`" class="text-xs text-destructive">{{ errors.password }}</span>
      </div>
      <ErrorLine :show="!!errors.form">{{ errors.form }}</ErrorLine>
      <button type="submit" class="hidden" tabindex="-1" aria-hidden="true" />
    </form>
    <div v-else class="px-4 pb-4" data-testid="details-code">
      <p class="mb-4 text-sm text-muted-foreground">{{ t('account.details.codeText', { to: sent.to, n: sent.minutes }) }}</p>
      <OtpBoxes v-model="code" :label="t('account.details.code')" @done="confirm" />
      <ErrorLine :show="!!(errors.code || errors.form || errors.email || errors.phone)" class="mt-2 text-center">{{ errors.code || errors.form || errors.email || errors.phone }}</ErrorLine>
      <button type="button" class="press mt-3 w-full text-center text-sm font-medium text-primary" @click="resend">{{ t('account.details.resend') }}</button>
    </div>
    <template #footer>
      <Btn v-if="step === 'form'" full :disabled="!changes.any || busy" @click="save">{{ busy ? t('account.details.saving') : changes.contact ? t('account.details.sendCode') : t('account.details.save') }}</Btn>
      <div v-else class="grid grid-cols-2 gap-2">
        <Btn v="outline" @click="step = 'form'">{{ t('account.details.back') }}</Btn>
        <Btn :disabled="code.length !== 6 || busy" @click="confirm">{{ t('account.details.confirm') }}</Btn>
      </div>
    </template>
  </Sheet>
</template>
