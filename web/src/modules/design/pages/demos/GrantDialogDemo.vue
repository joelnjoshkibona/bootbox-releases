<script setup lang="ts">
import { GrantDialog, type GrantConfirm } from '@/components/app/grant-dialog'
import { Button } from '@/components/ui/button'
import { openModal } from '@/app/composables/useModal'
import { ref } from 'vue'

const permissions = [
  { name: 'Templates.list', label: 'See templates', heldBy: ['Owner', 'Admin', 'Editor'] },
  { name: 'Locations.list', label: 'See locations', heldBy: ['Owner', 'Admin', 'Editor'] },
]
const last = ref('')
function show(kind: 'role' | 'user' | 'locked') {
  const modal = openModal(GrantDialog, {
    title: 'Templates',
    subjectName: kind === 'role' ? 'Viewer' : 'Hamisi Swai',
    permissions,
    role: kind === 'locked' ? { name: 'Owner', locked: true } : { name: 'Viewer', holders: 2 },
    user: kind === 'role' ? null : { name: 'Hamisi Swai' },
    onConfirm: (g: GrantConfirm) => {
      last.value = JSON.stringify(g)
      modal.close(true)
    },
  })
}
</script>

<template>
  <div class="grid gap-3">
    <div class="flex flex-wrap gap-2">
      <Button variant="outline" @click="show('role')">A role is missing permissions</Button>
      <Button variant="outline" @click="show('user')">A user is missing permissions</Button>
      <Button variant="outline" @click="show('locked')">Locked Owner role</Button>
    </div>
    <p v-if="last" class="font-mono text-xs text-muted-foreground">confirm: {{ last }}</p>
  </div>
</template>
