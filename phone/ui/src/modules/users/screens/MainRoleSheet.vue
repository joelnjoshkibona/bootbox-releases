<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { ApiError, api } from '@/app/lib/api'
import { NotSavedYet } from '@/app/lib/held'
import { useAuthStore } from '@/app/stores/auth'
import { MAIN_ROLES, type MainRoleKey, type UserRow } from '@/modules/users/pages/types'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import Sheet from '@/components/ui/Sheet.vue'

/**
 * A user's main role (prototype UserPage, Main role sheet), opened from their page by someone who may manage roles
 * (Users.manageRoles): each role with what it is for. Only an owner can make an owner; an owner's role is not changed here
 * (the page does not open this for one). PUT /users/{uuid}/main-role. While it waits for approval the button says
 * "Request to save" and the save asks for it (NotSavedYet: nothing changed yet).
 */
const props = defineProps<{ open: boolean; user: UserRow | null; isOwner: boolean }>()
const emit = defineEmits<{ close: []; changed: [] }>()
const { t } = useI18n()

const auth = useAuthStore()
const role = ref<MainRoleKey>('viewer')
const busy = ref(false)
const failure = ref('')
watch(() => [props.open, props.user?.uuid], () => {
  role.value = props.user?.main_role?.key ?? 'viewer'
  failure.value = ''
})
const options = computed(() => MAIN_ROLES.filter((r) => r !== 'owner' || props.isOwner))

async function save() {
  const u = props.user
  if (!u || busy.value) return
  if (role.value === u.main_role?.key) return emit('close')
  busy.value = true
  failure.value = ''
  try {
    await api(`/users/${u.uuid}/main-role`, { method: 'PUT', body: { main_role: role.value } })
    toast(t('users.roleSaved'), t('users.roleSavedBody', { name: u.name, role: t(`users.roles.${role.value}`) }), 'ShieldCheck')
    emit('changed')
    emit('close')
  } catch (e) {
    if (e instanceof NotSavedYet) return // it waits for approval
    failure.value = e instanceof ApiError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : t('users.roleFailed')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Sheet :open="open" :title="t('users.panel.mainRole')" :sub="user?.name" @close="emit('close')">
    <div v-if="user" class="space-y-2 px-4 pb-4" role="radiogroup" :aria-label="t('users.roleOf', { name: user.name })">
      <button v-for="r in options" :key="r" type="button" role="radio" :aria-checked="role === r" :data-role="r" :class="['press flex w-full items-start gap-3 rounded-xl border p-3.5 text-left', role === r ? 'border-primary bg-primary/10' : '']" @click="role = r">
        <Icon :name="role === r ? 'CircleCheck' : 'Circle'" :size="20" :class="role === r ? 'text-primary' : 'text-muted-foreground'" />
        <span class="min-w-0"><span class="block text-sm font-semibold">{{ t(`users.roles.${r}`) }}</span><span class="block text-xs text-muted-foreground">{{ t(`phone.usersAndApprovals.roleSays.${r}`) }}</span></span>
      </button>
      <ErrorLine :show="!!failure">{{ failure }}</ErrorLine>
    </div>
    <template #footer>
      <Btn full :disabled="busy" @click="save">{{ auth.waits('Users.changeMainRole') ? t('phone.record.requestSave') : t('phone.common.save') }}</Btn>
    </template>
  </Sheet>
</template>
