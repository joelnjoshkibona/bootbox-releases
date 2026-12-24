<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { avatarInitials, type AvatarLike } from '@/components/ui/avatar'

/** A user's avatar (phone kit Av): initials in their color, a guest in gray with the user icon. 36 on rows, 44 on a record. */
withDefaults(defineProps<{ c: AvatarLike; size?: number }>(), { size: 36 })
</script>

<template>
  <span class="grid shrink-0 place-items-center rounded-full font-semibold" :class="c.anonymous ? 'bg-muted text-muted-foreground' : 'text-white'" :style="{ width: size + 'px', height: size + 'px', fontSize: Math.round(size * 0.36) + 'px', background: c.anonymous ? undefined : `var(--c${c.tint})` }">
    <Icon v-if="c.anonymous" name="User" :size="Math.round(size * 0.5)" /><template v-else>{{ avatarInitials(c) }}</template>
  </span>
</template>
