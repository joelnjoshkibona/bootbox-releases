<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { DropdownMenu } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'

const emit = defineEmits<{ toast: [title: string] }>()
</script>

<template>
  <DropdownMenu :items="[{ id: 'e', label: 'Edit', icon: 'Pencil' }, { id: 'd', label: 'Duplicate', icon: 'Copy' }, { separator: true }, { id: 'a', label: 'Archive', icon: 'Archive', destructive: true }]" label="Actions" align="start" @select="(it) => emit('toast', `Clicked ${it.label}`)">
    <template #trigger><Button variant="outline"><Icon name="EllipsisVertical" />Open menu</Button></template>
  </DropdownMenu>
</template>
