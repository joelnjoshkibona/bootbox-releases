<script setup lang="ts">
import { MenuVisibilityTree } from '@/components/app/menu-visibility-tree'
import type { MenuNode } from '@/components/app/sidebar'
import { ref } from 'vue'

const menus: MenuNode[] = [
  { id: 'forms', title: 'Forms', icon: 'ClipboardList', route: '/forms', permission: 'Forms.list' },
  {
    id: 'access',
    title: 'Users and access',
    icon: 'ShieldCheck',
    mode: 'dropdown',
    children: [
      { id: 'members', title: 'Users', icon: 'Users', route: '/users', permission: 'Users.list' },
      { id: 'roles', title: 'Roles', icon: 'Shield', route: '/roles', permission: 'Roles.list' },
    ],
  },
  {
    id: 'system',
    title: 'System',
    icon: 'Server',
    mode: 'panel',
    children: [
      { id: 'media', title: 'Media', icon: 'Image', route: '/media', permission: 'Media.list' },
      { id: 'queue', title: 'Queue', icon: 'ListTodo', route: '/queue', permission: 'QueueManager.list' },
    ],
  },
]
const held = ref(['Forms.list', 'Users.list'])
</script>

<template>
  <div class="grid gap-2">
    <p class="text-xs text-muted-foreground">Tick a child to grant its permission. Its parent shows as soon as one child is ticked. Ticking a parent ticks every child.</p>
    <MenuVisibilityTree v-model="held" :menus="menus" />
    <p class="text-xs text-muted-foreground">Holds: <code class="font-mono">{{ held.join(', ') || 'nothing' }}</code></p>
  </div>
</template>
