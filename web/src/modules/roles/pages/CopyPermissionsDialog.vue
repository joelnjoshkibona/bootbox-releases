<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Select } from '@/components/ui/select'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { roleIcon } from '@/modules/roles/pages/roleIcon'
import { loadAllRoles, type RoleRow } from '@/modules/roles/pages/roles'

/*
 * Copy permissions from another role (prototype "Copy permissions"): replaces every tick of the open role in its
 * staged draft with the other role's set. Nothing is saved here; the page's SaveBar does that.
 */
const props = defineProps<{ open?: boolean; role: RoleRow; /** The staged set now (what the diff compares against). */ draft: string[]; onStage?: (names: string[], from: RoleRow) => void }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()

const roles = ref<RoleRow[]>([])
const from = ref('')
onMounted(async () => {
  try {
    roles.value = (await loadAllRoles()).filter((r) => r.uuid !== props.role.uuid)
    from.value = (roles.value.find((r) => !r.locked) ?? roles.value[0])?.uuid ?? ''
  } catch {
    roles.value = []
  }
})

const options = computed(() => roles.value.map((r) => ({ value: r.uuid, label: t('roles.new_dialog.optionLabel', { name: r.name, n: r.perms_count }), icon: roleIcon(r) })))
const source = computed(() => roles.value.find((r) => r.uuid === from.value))
const diff = computed(() => {
  const src = source.value?.permissions
  if (!src) return null
  return { add: src.filter((p) => !props.draft.includes(p)).length, remove: props.draft.filter((p) => !src.includes(p)).length }
})

function stage() {
  if (!source.value) return
  props.onStage?.([...(source.value.permissions ?? [])], source.value)
  emit('update:open', false)
}
</script>

<template>
  <AppDialog :open="open" :title="t('roles.copy.title')" :description="t('roles.copy.description', { name: role.name })" @update:open="emit('update:open', $event)">
    <div class="grid gap-1.5"><span class="text-sm font-medium">{{ t('roles.copy.from') }}</span><Select v-model="from" :options="options" trigger-class="" :aria-label="t('roles.copy.from')" /></div>
    <div v-if="diff" class="flex flex-wrap gap-2 text-xs">
      <span class="inline-flex items-center gap-1 rounded-md bg-c1/15 px-2 py-1 font-medium tnum"><Icon name="Plus" :size="12" />{{ t('roles.copy.added', { n: diff.add }) }}</span>
      <span class="inline-flex items-center gap-1 rounded-md bg-destructive/10 px-2 py-1 font-medium text-destructive tnum"><Icon name="Minus" :size="12" />{{ t('roles.copy.removed', { n: diff.remove }) }}</span>
    </div>
    <template #footer>
      <Button :disabled="!from" @click="stage"><Icon name="CopyPlus" :size="14" />{{ t('roles.copy.stage') }}</Button>
    </template>
  </AppDialog>
</template>
