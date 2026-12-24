<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { cn } from '@/app/lib/utils'

export interface EmptyAction {
  label: string
  onClick: () => void
  icon?: string
}

/**
 * Empty states (prototype): one specific line, never "No data.".
 * - `card` (default): dashed card, icon in a primary circle, one primary action (a new organization, an empty module).
 * - `list`: filtered list with no rows: muted icon (size-6, 60%), title, optional hint, outline action (Clear filters).
 * - `plain`: the lighter text-only state inside details sub-lists.
 * - `size="lg"` (card): the first-use state of a whole page (icon 48px, 18px title, up to two actions: `action` primary, `secondary` outline).
 * Give an action only when it is not already in the toolbar; except a list with nothing in it yet that nothing narrows
 * (no search, filter or quick tab): it offers its first record too (contract 13), since that's what the user came to do.
 */
withDefaults(defineProps<{ title: string; icon?: string; description?: string; action?: EmptyAction; secondary?: EmptyAction; size?: 'default' | 'lg'; variant?: 'card' | 'list' | 'plain'; class?: string }>(), { variant: 'card', size: 'default' })
</script>

<template>
  <p v-if="variant === 'plain'" :class="cn('py-6 text-center text-sm text-muted-foreground', $props.class)">{{ title }}</p>
  <div v-else-if="variant === 'list'" :class="cn('grid place-items-center rounded-xl border border-dashed p-10 text-center', $props.class)">
    <Icon v-if="icon" :name="icon" :size="24" class="text-muted-foreground/60" />
    <p class="mt-2 font-medium">{{ title }}</p>
    <p v-if="description" class="text-sm text-muted-foreground">{{ description }}</p>
    <Button v-if="action" class="mt-3" variant="outline" size="sm" @click="action.onClick()"><Icon v-if="action.icon" :name="action.icon" :size="14" />{{ action.label }}</Button>
  </div>
  <div v-else-if="size === 'lg'" :class="cn('grid place-items-center rounded-xl border border-dashed bg-card/50 px-6 py-14 text-center', $props.class)">
    <span v-if="icon" class="grid h-12 w-12 place-items-center rounded-full bg-primary/10 text-primary"><Icon :name="icon" :size="22" /></span>
    <h3 class="mt-4 text-lg font-semibold">{{ title }}</h3>
    <p v-if="description" class="mt-1 max-w-sm text-sm text-muted-foreground">{{ description }}</p>
    <div v-if="action || secondary" class="mt-5 flex flex-wrap justify-center gap-2">
      <Button v-if="action" @click="action.onClick()"><Icon :name="action.icon ?? 'Plus'" />{{ action.label }}</Button>
      <Button v-if="secondary" variant="outline" @click="secondary.onClick()"><Icon v-if="secondary.icon" :name="secondary.icon" />{{ secondary.label }}</Button>
    </div>
  </div>
  <div v-else :class="cn('grid place-items-center rounded-xl border border-dashed bg-card/50 px-4 py-6 text-center', $props.class)">
    <span v-if="icon" class="grid h-10 w-10 place-items-center rounded-full bg-primary/10 text-primary"><Icon :name="icon" :size="18" /></span>
    <p class="mt-2 text-sm font-semibold">{{ title }}</p>
    <p v-if="description" class="mt-1 text-sm text-muted-foreground">{{ description }}</p>
    <Button v-if="action" size="sm" class="mt-2" @click="action.onClick()"><Icon :name="action.icon ?? 'Plus'" :size="14" />{{ action.label }}</Button>
  </div>
</template>
