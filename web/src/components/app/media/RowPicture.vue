<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import MediaValue from '@/components/app/media/MediaValue.vue'

/*
 * a list row's picture: the record's image as a 40px thumbnail (its first image column), or the module's icon in a
 * muted tile when it has none, so the rows line up. Goes in ListRows' #icon slot.
 */
defineProps<{ uuid?: string | null; icon: string }>()
</script>

<template>
  <MediaValue v-if="uuid" :uuid="uuid" size="sm" :named="false" />
  <span v-else class="grid h-10 w-10 place-items-center rounded-md bg-muted text-muted-foreground" aria-hidden="true"><Icon :name="icon" :size="16" /></span>
</template>
