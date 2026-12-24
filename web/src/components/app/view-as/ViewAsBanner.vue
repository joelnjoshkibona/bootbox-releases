<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * Read-only "view as" banner above the header (prototype ViewAsBanner). Two modes:
 * a real user, or a role preview (synthetic member, never listed). Renders nothing when
 * viewAs is null. Exit is emitted; the app ends the audited session.
 */
export interface ViewAs {
  kind: 'user' | 'role'
  /** User's name, or the previewed role's name. */
  name: string
  email?: string
  /** Main role key (owner | admin | editor | viewer, or a product's own). */
  role: string
  /** The main role's name, shown when the key has no translation (a product's main role). */
  roleName?: string
  /** Custom roles held at the location, already joined ("Branch supervisor"). */
  rolesHere?: string
  /** Location name the session started at. */
  location?: string
}

const props = defineProps<{ viewAs?: ViewAs | null }>()
defineEmits<{ exit: [] }>()
const { t, te } = useI18n()

const roleLabel = computed(() => {
  const r = props.viewAs?.role ?? ''
  return te(`viewAs.roles.${r}`) ? t(`viewAs.roles.${r}`) : props.viewAs?.roleName || r
})
</script>

<template>
  <div v-if="viewAs" class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-warning/40 bg-warning/15 px-3 py-2 text-sm sm:px-5" role="status">
    <Icon :name="viewAs.kind === 'role' ? 'ScanEye' : 'Eye'" :size="16" class="shrink-0 text-warning" />
    <p v-if="viewAs.kind === 'role'" class="min-w-0 flex-1"><span class="font-semibold">{{ t('viewAs.previewing', { name: viewAs.name }) }}</span><span class="text-muted-foreground"> · {{ t('viewAs.roleMeta', { role: roleLabel }) }}</span></p>
    <p v-else class="min-w-0 flex-1"><span class="font-semibold">{{ t('viewAs.viewing', { name: viewAs.name }) }}</span><span class="text-muted-foreground"> · {{ roleLabel }}<template v-if="viewAs.rolesHere"> · {{ viewAs.rolesHere }}</template><template v-if="viewAs.location">{{ ' ' + t('viewAs.at', { location: viewAs.location }) }}</template> · {{ t('viewAs.readOnly') }}</span></p>
    <Button size="sm" variant="outline" class="h-7 bg-background" @click="$emit('exit')"><Icon name="LogOut" :size="13" />{{ t('viewAs.exit') }}</Button>
  </div>
</template>
