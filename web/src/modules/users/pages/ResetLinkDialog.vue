<script setup lang="ts">
import { when } from '@/app/lib/dates'
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { useApprovalGate } from '@/components/app/approvals'
import { approvalGateClient } from '@/components/app/record-actions/approvalGateClient'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { computed, ref, watch } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import { usersClient } from '@/modules/users/pages/client'
import type { UserRow } from '@/modules/users/pages/types'

/*
 * Sends a user a link to set a new password (prototype UserPage's Send a reset link): says what happens first (signed out
 * on every device, can't sign in until the new password is set, the email and how long the link works, and that a link
 * sent before stops working). While it waits for approval it asks for one instead: nothing changes until then.
 */
const props = defineProps<{ open?: boolean; user: UserRow }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; sent: [] }>()
const { t } = useI18n()
const auth = useAuthStore()
const { gate } = useApprovalGate(approvalGateClient())
const RESET = 'Users.forceResetPassword'
const busy = ref(false)
const error = ref('')
/** switched on since this page loaded: the server said so */
const held = ref(false)
const asks = computed(() => held.value || auth.waits(RESET))
const first = computed(() => props.user.name.split(' ')[0])
watch(
  () => props.open,
  (v) => {
    if (!v) return
    error.value = ''
    held.value = false
  },
)

async function send() {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    await usersClient().sendResetLink!(props.user.uuid)
    emit('update:open', false)
    emit('sent')
  } catch (e) {
    if (e instanceof ApiError && e.status === 409) held.value = true
    else error.value = e instanceof ApiError && e.message ? e.message : t('users.resetLink.failed')
  } finally {
    busy.value = false
  }
}
async function ask() {
  emit('update:open', false)
  await gate(RESET, { type: 'Users', id: props.user.uuid, label: props.user.name }, async () => {
    await usersClient().sendResetLink!(props.user.uuid) // switched off meanwhile
    emit('sent')
  })
}
</script>

<template>
  <AppDialog kind="confirm" :open="open" :title="asks ? t('users.resetLink.requestTitle', { name: first }) : t('users.resetLink.title', { name: first })" :description="asks ? t('users.resetLink.needsApproval', { name: first }) : undefined" @update:open="emit('update:open', $event)">
    <ul v-if="!asks" class="grid gap-2.5 text-sm" data-testid="reset-what">
      <li class="flex gap-2.5"><Icon name="LogOut" :size="15" class="mt-0.5 shrink-0 text-muted-foreground" /><span>{{ t('users.resetLink.signedOut', { name: first }) }}</span></li>
      <li class="flex gap-2.5">
        <Icon name="Mail" :size="15" class="mt-0.5 shrink-0 text-muted-foreground" />
        <I18nT keypath="users.resetLink.email" tag="span" scope="global"><template #email><span class="font-medium">{{ user.email }}</span></template></I18nT>
      </li>
      <li v-if="user.reset_link_sent_at" class="flex gap-2.5"><Icon name="Link2Off" :size="15" class="mt-0.5 shrink-0 text-muted-foreground" /><span>{{ t('users.resetLink.before', { when: when(user.reset_link_sent_at) }) }}</span></li>
    </ul>
    <p v-if="error" class="flex items-start gap-2 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="15" class="mt-0.5" />{{ error }}</p>
    <template #footer>
      <Button v-if="asks" @click="ask"><Icon name="Stamp" :size="14" />{{ t('users.resetLink.request') }}</Button>
      <Button v-else :disabled="busy" data-testid="reset-send" @click="send"><Icon :name="busy ? 'LoaderCircle' : 'Send'" :size="14" :class="busy && 'animate-spin'" />{{ t('users.resetLink.send') }}</Button>
    </template>
  </AppDialog>
</template>
