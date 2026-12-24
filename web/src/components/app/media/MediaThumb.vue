<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { cn } from '@/app/lib/utils'
import { computed, ref, watch } from 'vue'
import { FTYPE, useMediaStore, type MediaItem } from '@/components/app/media/media'

// Thumbnail or type icon for a media file. Server images are fetched as a blob (the download
// endpoint needs the bearer token); seeded demo images use placeholder artwork in chart tokens.
const props = withDefaults(defineProps<{ m: Pick<MediaItem, 'name' | 'type'> & Partial<MediaItem>; size?: 'sm' | 'md' }>(), { size: 'md' })

const store = useMediaStore()
const remote = ref<string | null>(null)
watch(
  () => [props.m.id, props.m.url, props.m.art, props.m.type] as const,
  () => {
    remote.value = null
    const m = props.m
    if (m.type !== 'image' || m.url || m.art != null || !m.id || !m.size) return
    const id = m.id
    store.thumb(m as MediaItem).then((url) => {
      if (props.m.id === id) remote.value = url
    })
  },
  { immediate: true },
)

const src = computed(() => props.m.url || remote.value)
const ART = ['c1', 'c2', 'c3', 'c4', 'c5']
const artStyle = computed(() => {
  if (props.m.type !== 'image' || src.value || props.m.art == null) return undefined
  const c = ART[props.m.art % ART.length]
  return { background: `linear-gradient(135deg, var(--${c}), color-mix(in oklab, var(--${c}) 45%, white))` }
})
</script>

<template>
  <div :class="cn('relative grid shrink-0 place-items-center overflow-hidden', size === 'sm' ? 'h-10 w-10 rounded-md' : 'aspect-[4/3] w-full rounded-lg', !artStyle && !src && 'bg-muted')" :style="artStyle">
    <img v-if="src" :src="src" :alt="m.name" class="h-full w-full object-cover" />
    <template v-else-if="m.type === 'image'">
      <svg viewBox="0 0 40 30" class="h-1/2 w-1/2 opacity-70" aria-hidden="true"><circle cx="12" cy="9" r="4" fill="white" /><path d="M0 30 L14 16 L22 24 L28 18 L40 30 Z" fill="white" /></svg>
    </template>
    <Icon v-else :name="FTYPE[m.type].icon" :size="size === 'sm' ? 18 : 28" class="text-muted-foreground" />
  </div>
</template>
