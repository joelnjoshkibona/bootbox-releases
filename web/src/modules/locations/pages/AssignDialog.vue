<script setup lang="ts">
import { locationsClient } from '@/modules/locations/pages/lib'
import { ApiSelect } from '@/components/app/api-select'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Switch } from '@/components/ui/switch'
import { ApiError } from '@/app/lib/api'
import { reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { UsersResponse } from '@/modules/locations/pages/lib'

/* "Assign to {location}" (prototype LocationPage assign dialog): a user, the custom roles they hold here, and primary. */
const props = defineProps<{ open?: boolean; locationUuid: string; locationName: string; roles: UsersResponse['roles']; excludeUserIds: number[] }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; assigned: [] }>()
const { t } = useI18n()

const A = reactive<{ who: string | number | null; roles: string[]; primary: boolean }>({ who: null, roles: [], primary: false })
const saving = ref(false)
const error = ref('')
watch(
  () => props.open,
  (v) => {
    if (v) Object.assign(A, { who: null, roles: [], primary: false })
    error.value = ''
  },
)
const toggle = (uuid: string) => (A.roles = A.roles.includes(uuid) ? A.roles.filter((x) => x !== uuid) : [...A.roles, uuid])

async function submit() {
  if (!A.who || saving.value) return
  saving.value = true
  error.value = ''
  try {
    await locationsClient().assign(props.locationUuid, { user_id: A.who, roles: A.roles, is_primary: A.primary })
    toast(t('locations.assign.assigned'), t('locations.assign.assignedHelp', { loc: props.locationName }), 'UserPlus')
    emit('assigned')
    emit('update:open', false)
  } catch (e) {
    error.value = e instanceof ApiError ? ((Object.values(e.errors ?? {})[0] as string[] | undefined)?.[0] ?? e.message) : t('locations.toast.failed')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <AppDialog :open="open" :title="t('locations.assign.dialogTitle', { loc: locationName })" :description="t('locations.assign.dialogHelp')" @update:open="emit('update:open', $event)">
    <form id="assign-form" class="grid gap-3" @submit.prevent="submit">
      <ApiSelect v-model="A.who as string" module="users" :label="t('locations.assign.user')" required :exclude="excludeUserIds" :placeholder="t('locations.assign.userPlaceholder')" :error="error" />
      <div class="grid gap-1.5">
        <span class="text-sm font-medium">{{ t('locations.assign.rolesHere') }}</span>
        <label v-for="r in roles" :key="r.uuid" class="flex cursor-pointer items-center gap-2.5 rounded-md border px-2.5 py-2 text-sm hover:bg-muted/40">
          <Checkbox :model-value="A.roles.includes(r.uuid)" @update:model-value="toggle(r.uuid)" />{{ r.name }}
          <span class="ml-auto text-xs text-muted-foreground tnum">{{ t('locations.assign.permsShort', { n: r.permissions_count }) }}</span>
        </label>
        <p class="text-xs text-muted-foreground">{{ t('locations.assign.mainRolesNote') }}</p>
      </div>
      <label class="flex items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm">{{ t('locations.assign.makePrimary') }}<Switch v-model="A.primary" /></label>
    </form>
    <template #footer>
      <Button type="submit" form="assign-form" :disabled="!A.who || saving"><Icon :name="saving ? 'LoaderCircle' : 'UserPlus'" :size="14" :class="saving && 'animate-spin'" />{{ t('locations.assign.assign') }}</Button>
    </template>
  </AppDialog>
</template>
