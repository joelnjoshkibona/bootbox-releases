<script setup lang="ts">
import { PermissionMatrix, type PermissionItem } from '@/components/app/permission-matrix'
import { Switch } from '@/components/ui/switch'
import { ref } from 'vue'

const permissions: PermissionItem[] = [
  { name: 'Roles.list', label: 'View roles', menu: { label: 'Roles', icon: 'Shield' } },
  { name: 'Roles.create', label: 'Create roles' },
  { name: 'Roles.edit', label: 'Edit roles' },
  { name: 'Roles.delete', label: 'Delete roles' },
  { name: 'Users.list', label: 'View users', menu: { label: 'Users', icon: 'Users' } },
  { name: 'Users.create', label: 'Invite users' },
  { name: 'Users.manageRoles', label: 'Assign roles' },
  { name: 'Media.list', label: 'View media', menu: { label: 'Media', icon: 'Image' } },
  { name: 'Media.create', label: 'Upload files' },
]
const held = ref(['Roles.list', 'Roles.edit', 'Users.list'])
const locked = ref(false)
</script>

<template>
  <div class="grid gap-3">
    <label class="flex items-center gap-2 text-xs text-muted-foreground"><Switch v-model="locked" />Read-only</label>
    <PermissionMatrix v-model="held" :permissions="permissions" :readonly="locked" readonly-reason="The Owner role always has every permission.">
      <template #intro><p class="mb-3 text-xs text-muted-foreground">Ticks are staged. Save applies them to everyone holding this role on their next request.</p></template>
    </PermissionMatrix>
  </div>
</template>
