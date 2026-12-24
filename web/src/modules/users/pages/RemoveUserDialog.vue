<script setup lang="ts">
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { useApprovalGate } from '@/components/app/approvals'
import { isConfirmed } from '@/components/app/delete-dialog/deleteCheck'
import { approvalGateClient } from '@/components/app/record-actions/approvalGateClient'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { computed, ref, watch } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import { usersClient } from '@/modules/users/pages/client'

/*
 * Removes a user from the organization (prototype MembersPage's action): type YES; they lose their access, their account
 * stays. While it waits for approval it asks for one instead, with no YES to type: nobody is removed yet.
 */
const props = defineProps<{ open?: boolean; uuid: string; name: string }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; removed: [] }>()
const { t } = useI18n()
const auth = useAuthStore()
const { gate } = useApprovalGate(approvalGateClient())
const REMOVE = 'Users.removeFromOrganization'
const yes = ref('')
const busy = ref(false)
const error = ref('')
/** switched on since this page loaded: the server said so */
const held = ref(false)
const asks = computed(() => held.value || auth.waits(REMOVE))
watch(
  () => props.open,
  (v) => {
    if (!v) return
    yes.value = ''
    error.value = ''
    held.value = false
  },
)

async function remove() {
  if (busy.value || !isConfirmed(yes.value)) return
  busy.value = true
  error.value = ''
  try {
    await usersClient().remove!(props.uuid)
    emit('update:open', false)
    emit('removed')
  } catch (e) {
    if (e instanceof ApiError && e.status === 409) held.value = true
    else error.value = e instanceof ApiError && e.message ? e.message : t('users.remove.failed')
  } finally {
    busy.value = false
  }
}
async function ask() {
  emit('update:open', false)
  await gate(REMOVE, { type: 'Users', id: props.uuid, label: props.name }, async () => {
    await usersClient().remove!(props.uuid) // switched off meanwhile
    emit('removed')
  })
}
</script>

<template>
  <AppDialog kind="confirm" :open="open" :title="asks ? t('users.remove.requestTitle', { name }) : t('users.remove.title', { name })" :description="asks ? t('users.remove.needsApproval') : t('users.remove.body')" @update:open="emit('update:open', $event)">
    <div v-if="!asks" class="grid gap-1.5">
      <label for="rm-yes" class="text-sm"><I18nT keypath="deleteDialog.typeToConfirm" scope="global"><template #word><span class="font-mono font-semibold">YES</span></template></I18nT></label>
      <Input id="rm-yes" v-model="yes" autocomplete="off" autocapitalize="characters" spellcheck="false" @keydown.enter="remove" />
    </div>
    <p v-if="error" class="flex items-start gap-2 text-sm text-destructive" role="alert"><Icon name="CircleAlert" :size="15" class="mt-0.5" />{{ error }}</p>
    <template #footer>
      <Button v-if="asks" @click="ask"><Icon name="Stamp" :size="14" />{{ t('users.remove.request') }}</Button>
      <Button v-else variant="destructive" :disabled="busy || !isConfirmed(yes)" @click="remove"><Icon :name="busy ? 'LoaderCircle' : 'UserMinus'" :size="14" :class="busy && 'animate-spin'" />{{ t('users.remove.confirm') }}</Button>
    </template>
  </AppDialog>
</template>
