<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
</script>

<template>
  <div class="flex flex-wrap items-center gap-2">
    <Button>Publish</Button><Button variant="secondary">Secondary</Button><Button variant="outline">Outline</Button><Button variant="ghost">Ghost</Button><Button variant="destructive">Delete</Button><Button variant="link">Link</Button>
    <Button size="sm"><Icon name="Plus" :size="14" />Small</Button>
    <Button size="icon" variant="outline" aria-label="Settings"><Icon name="Settings" /></Button>
  </div>
</template>
