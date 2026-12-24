<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { ApiError } from '@/app/lib/api'
import { accountSecurityApi } from '@/app/lib/accountSecurityApi'
import { useAuthStore } from '@/app/stores/auth'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * How the user signs in, on Profile, each with its own Change. A new email or phone gets a code, and changes only when
 * that code comes back; a new username needs the password. Either way the old address is told.
 */
type Field = 'username' | 'email' | 'phone'

const { t } = useI18n()
const auth = useAuthStore()

const rows = computed(() => [
  { key: 'username' as const, icon: 'AtSign', value: auth.user?.username },
  { key: 'email' as const, icon: 'Mail', value: auth.user?.email },
  { key: 'phone' as const, icon: 'Phone', value: auth.user?.phone },
])

const open = ref<Field | null>(null)
const form = reactive({ value: '', password: '', code: '' })
const sentTo = ref('')
const errors = ref<Record<string, string>>({})
const busy = ref(false)

function change(field: Field) {
  open.value = open.value === field ? null : field
  Object.assign(form, { value: '', password: '', code: '' })
  sentTo.value = ''
  errors.value = {}
}

async function run(work: () => Promise<void>) {
  errors.value = {}
  busy.value = true
  try {
    await work()
  } catch (e) {
    errors.value = e instanceof ApiError && Object.keys(e.errors).length
      ? Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0] ?? '']))
      : { form: e instanceof ApiError ? e.message : t('auth.profile.failed') }
  } finally {
    busy.value = false
  }
}

async function done(field: Field) {
  await auth.loadProfile()
  open.value = null
  toast(t(`auth.details.changed.${field}`), '', 'CircleCheck')
}

const submit = () => run(async () => {
  const field = open.value
  if (!field) return
  if (field === 'username') {
    await accountSecurityApi.changeUsername(form.value.trim(), form.password)
    await done(field)
  } else if (!sentTo.value) {
    sentTo.value = (await accountSecurityApi.startContact(field, form.value.trim(), form.password)).sent_to
  } else {
    await accountSecurityApi.confirmContact(form.code.trim())
    await done(field)
  }
})

const ready = computed(() => (sentTo.value ? form.code.trim().length === 6 : !!form.value.trim() && !!form.password))
</script>

<template>
  <div class="grid gap-1.5" data-testid="sign-in-details">
    <p class="text-sm font-medium">{{ t('auth.profile.signIn') }}</p>
    <ul class="grid divide-y rounded-md border bg-muted/40 text-sm">
      <li v-for="r in rows" :key="r.key" class="grid gap-3 p-3">
        <div class="flex items-center gap-2">
          <Icon :name="r.icon" :size="14" class="shrink-0 text-muted-foreground" />
          <span class="w-24 shrink-0 text-muted-foreground">{{ t(`auth.profile.${r.key}`) }}</span>
          <span class="min-w-0 flex-1 truncate">{{ r.value || t('auth.profile.none') }}</span>
          <Button type="button" variant="ghost" size="sm" :aria-expanded="open === r.key" @click="change(r.key)">{{ open === r.key ? t('auth.details.cancel') : t('auth.details.change') }}</Button>
        </div>

        <form v-if="open === r.key" class="grid gap-3 rounded-md border bg-background p-3" :data-testid="`change-${r.key}`" @submit.prevent="submit">
          <template v-if="!sentTo">
            <div class="grid gap-1.5">
              <label :for="`details-${r.key}`" class="text-sm font-medium">{{ t(`auth.details.new.${r.key}`) }}</label>
              <Input :id="`details-${r.key}`" v-model="form.value" :type="r.key === 'email' ? 'email' : r.key === 'phone' ? 'tel' : 'text'" :autocomplete="r.key === 'email' ? 'email' : r.key === 'phone' ? 'tel' : 'username'" :aria-invalid="!!errors.value || !!errors.username" />
              <p v-if="errors.value || errors.username" class="text-xs text-destructive">{{ errors.value || errors.username }}</p>
              <p v-else-if="r.key === 'phone'" class="text-xs text-muted-foreground">{{ t('auth.details.phoneHint') }}</p>
            </div>
            <Field :id="`details-${r.key}-password`" :label="t('auth.details.password')" :error="errors.password">
              <Input v-model="form.password" type="password" autocomplete="current-password" />
            </Field>
          </template>
          <div v-else class="grid gap-1.5">
            <p class="text-sm">{{ t('auth.details.codeSent', { to: sentTo }) }}</p>
            <label :for="`details-${r.key}-code`" class="text-sm font-medium">{{ t('auth.details.code') }}</label>
            <Input :id="`details-${r.key}-code`" v-model="form.code" class="w-40" inputmode="numeric" autocomplete="one-time-code" maxlength="6" :aria-invalid="!!errors.code" />
            <p v-if="errors.code" class="text-xs text-destructive">{{ errors.code }}</p>
          </div>
          <p v-if="errors.form" class="text-xs text-destructive" role="alert">{{ errors.form }}</p>
          <div>
            <Button type="submit" :disabled="busy || !ready">{{ r.key === 'username' ? t('auth.details.save') : sentTo ? t('auth.details.confirm') : t('auth.details.sendCode') }}</Button>
          </div>
        </form>
      </li>
    </ul>
    <p class="text-xs text-muted-foreground">{{ t('auth.profile.signInHint') }}</p>
  </div>
</template>
