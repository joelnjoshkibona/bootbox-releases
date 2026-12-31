<script setup lang="ts">
import { offeredRoles, useMainRoles, usersClient } from '@/modules/users/pages/client'
import { ApiSelect } from '@/components/app/api-select'
import { DraftBanner, DraftStatus } from '@/components/app/drafts'
import { FormHost, useFormContext } from '@/components/app/forms'
import { toast } from '@/components/app/toast'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import type { FormContext } from '@/app/forms'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { useFormDraft } from '@/app/composables/useDraft'
import { ApiError } from '@/app/lib/api'
import { computed, nextTick, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { InviteResult } from '@/modules/users/pages/types'
import { useAuthStore } from '@/app/stores/auth'
import { collectExtraFields, modules } from '@/app/modules'
import { filled, hiddenFields } from '@/app/extensions'

/*
 * Invite a user (prototype UsersPage dialog): one "Email or phone" field, the main role and one or more
 * locations (the first is the primary). A half-filled invitation is kept as a draft when the form closes, like any
 * form's. With no SMS sender the response
 * carries the link, which the admin copies instead of the toast.
 */
// with Invitations switched off nothing is sent: the user is added and sets a password with Forgot password
const w = (key: string) => (useAuthStore().feature('invitations') ? `users.inviteDialog.${key}` : `users.inviteDialog.add.${key}`)

const props = withDefaults(defineProps<{ open?: boolean; page?: boolean; context?: FormContext; isOwner?: boolean; onInvited?: (result: InviteResult) => void }>(), {
  open: false,
  page: false,
  context: undefined,
  isOwner: false,
  onInvited: undefined,
})
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const fc = useFormContext(() => props.context)

const { roles } = useMainRoles()
/* the fields other modules add to a user (extendModule('Users', { form })), after the locations */
const hidden = hiddenFields('Users', modules)
const declared = computed(() => collectExtraFields('Users').filter((x) => (!x.feature || useAuthStore().feature(x.feature)) && !hidden.has(x.key)))
const F = reactive({ contact: String(fc.start('contact', '')), role: String(fc.start('main_role', '')), locations: [] as (string | number)[], extra: Object.fromEntries(declared.value.map((x) => [x.key, fc.start(x.key, null)])) as Record<string, unknown> })
// An invitation starts with the role the server says (Editor unless the product chose another); with a backend that says none, Editor, else its first.
watch(
  roles,
  (all) => {
    const r = offeredRoles(all)
    if (r.length && !r.some((x) => x.key === F.role)) F.role = (r.find((x) => x.invite) ?? r.find((x) => x.key === 'editor') ?? r[0]).key
  },
  { immediate: true },
)
/* a half-typed invitation is kept as a draft. */
const draft = useFormDraft({
  module: 'Users',
  title: () => `${t(w('title'))}: ${F.contact || '…'}`,
  getPayload: () => ({ contact: F.contact, role: F.role, locations: F.locations, extra: { ...F.extra } }),
  applyPayload: (p) => Object.assign(F, p),
})
watch(
  () => props.open || props.page,
  (v) => {
    if (v) void nextTick(() => draft.arm())
  },
  { immediate: true },
)
const errors = reactive<Record<string, string>>({})
const sending = ref(false)
const failure = ref('')
const link = ref('')
const copied = ref(false)

// Users.manageRoles: only an owner can make an owner; the server enforces it, the option is disabled here.
const roleOptions = computed(() => offeredRoles(roles.value).map((r) => ({ value: r.key, label: r.label, disabled: !!r.ownerOnly && !props.isOwner })))
const canSend = computed(() => F.contact.trim() !== '' && F.locations.length > 0 && !sending.value)

async function send() {
  if (!canSend.value) return
  sending.value = true
  failure.value = ''
  for (const k of Object.keys(errors)) delete errors[k]
  try {
    const res = await usersClient().invite({ contact: F.contact.trim(), main_role: F.role, locations: F.locations.map(String), ...filled(F.extra), ...fc.body() })
    await draft.discardOnSuccess()
    props.onInvited?.(res)
    if (res.delivery === 'link' && res.invite_link) {
      link.value = res.invite_link
    } else {
      toast(t(w('sent')), t(w('sentBody')), res.delivery === 'none' ? 'UserPlus' : 'Send')
      emit('update:open', false)
    }
  } catch (e) {
    if (e instanceof ApiError && e.status === 422 && e.errors && typeof e.errors === 'object') {
      for (const [k, v] of Object.entries(e.errors as Record<string, string[] | string>)) errors[k] = Array.isArray(v) ? v[0] : String(v)
      if (!Object.keys(errors).length) failure.value = e.message
    } else failure.value = t('users.inviteDialog.failed')
  } finally {
    sending.value = false
  }
}

async function copy() {
  try {
    await navigator.clipboard.writeText(link.value)
    copied.value = true
    toast(t('users.inviteDialog.copied'), '', 'Copy')
  } catch {
    /* clipboard blocked: the link stays selectable in the field */
  }
}
</script>

<template>
  <FormHost :open="open" :page="page" :context="context" :draft="draft" :close-label="link ? t('users.inviteDialog.done') : undefined" :title="link ? t('users.inviteDialog.linkTitle') : fc.title(t(w('title')))" :description="link ? t('users.inviteDialog.linkBody', { contact: F.contact.trim() }) : t(w('description'))" @update:open="emit('update:open', $event)">
    <DraftBanner v-if="!link" :draft="draft" />
    <div v-if="link" class="grid gap-2">
      <Input :model-value="link" readonly class="text-xs" :aria-label="t('users.inviteDialog.linkLabel')" @focus="($event.target as HTMLInputElement).select()" />
    </div>
    <form v-else id="invite-form" class="grid gap-3" novalidate :aria-busy="sending" @submit.prevent="send">
      <!-- Locked while it sends: sending an email can take a few seconds, and edits made meanwhile would be lost. -->
      <fieldset :disabled="sending" class="contents">
        <Field id="iv" :label="t('users.inviteDialog.contact')" required :error="errors.contact">
          <Input v-model="F.contact" :placeholder="t('users.inviteDialog.contactPlaceholder')" />
        </Field>
        <Field :label="t('users.inviteDialog.mainRole')" required :error="errors.main_role">
          <Select v-model="F.role" :aria-label="t('users.inviteDialog.mainRole')" :options="roleOptions" />
        </Field>
        <ApiSelect v-model="F.locations" module="Locations" multiple required :label="t('users.inviteDialog.locations')" :placeholder="t('users.inviteDialog.locationsPlaceholder')" :help="t('users.inviteDialog.locationsHelp')" :error="errors.locations" />
        <component :is="x.component" v-for="x in declared" :key="x.key" v-model="F.extra[x.key]" :record="{}" :error="errors[x.key]" />
        <p class="text-xs text-muted-foreground">{{ t('users.inviteDialog.roleHelp') }}</p>
        <p v-if="failure" class="text-sm text-destructive" role="alert">{{ failure }}</p>
      </fieldset>
    </form>
    <template v-if="!link" #status><DraftStatus :draft="draft" /></template>
    <template #footer>
      <template v-if="link">
        <Button variant="outline" @click="copy"><Icon :name="copied ? 'Check' : 'Copy'" :size="14" />{{ t('users.inviteDialog.copy') }}</Button>
      </template>
      <template v-else>
        <Button type="submit" form="invite-form" :disabled="!canSend"><Icon :name="sending ? 'LoaderCircle' : 'Send'" :size="14" :class="sending && 'animate-spin'" />{{ sending ? t(w('sending')) : t(w('send')) }}</Button>
      </template>
    </template>
  </FormHost>
</template>
