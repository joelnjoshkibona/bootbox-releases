<script setup lang="ts">
import { isParent, labelOf, leafVisible, leaves, menuVisible, type MenuNode } from '@/components/app/sidebar'
import { Checkbox } from '@/components/ui/checkbox'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'

/**
 * Menu visibility tree (role Menus tab; prototype parts_shell.js role "MENUS"). Shows the menu tree with a
 * checkbox per row: ticking a leaf toggles the one permission it needs in v-model (a string[] of permission names), a
 * parent's checkbox is tri-state and ticking it ticks (or clears) every child. The pill on each row is the OR rule:
 * a parent is Visible when any child is. Like the permission matrix, ticks are staged by the page.
 */
const props = defineProps<{ menus: MenuNode[]; modelValue: string[]; readonly?: boolean; class?: string }>()
const emit = defineEmits<{ 'update:modelValue': [value: string[]] }>()

const { t } = useI18n()
const has = (p: string | null | undefined) => !p || props.modelValue.includes(p)
const ticked = (l: MenuNode) => leafVisible(l, props.modelValue)
const permsOf = (m: MenuNode) => leaves(m).map((l) => l.permission).filter((p): p is string => !!p)
const state = (m: MenuNode): 'none' | 'some' | 'all' => {
  const ls = leaves(m)
  const n = ls.filter((l) => has(l.permission)).length
  return n === 0 ? 'none' : n === ls.length ? 'all' : 'some'
}

function set(perms: string[], on: boolean) {
  if (props.readonly) return
  const next = new Set(props.modelValue)
  for (const p of perms) {
    if (on) next.add(p)
    else next.delete(p)
  }
  emit('update:modelValue', [...next])
}
const toggleLeaf = (l: MenuNode) => l.permission && set([l.permission], !has(l.permission))
const toggleParent = (m: MenuNode) => set(permsOf(m), state(m) !== 'all')
const seen = (m: MenuNode) => menuVisible(m, props.modelValue)
</script>

<template>
  <ul :class="['grid gap-1.5', $props.class]">
    <li v-for="m in menus" :key="m.id" class="rounded-lg border">
      <div class="flex items-center gap-3 px-3 py-2">
        <Checkbox v-if="isParent(m)" :model-value="state(m) === 'all'" :indeterminate="state(m) === 'some'" :disabled="readonly" :aria-label="t('menuVisibilityTree.toggle', { menu: labelOf(m) })" @update:model-value="toggleParent(m)" />
        <Checkbox v-else :model-value="ticked(m)" :disabled="readonly || !m.permission" :aria-label="t('menuVisibilityTree.toggle', { menu: labelOf(m) })" @update:model-value="toggleLeaf(m)" />
        <Icon v-if="m.icon" :name="m.icon" :size="16" class="text-muted-foreground" />
        <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ labelOf(m) }}</span>
        <span v-if="seen(m)" class="inline-flex items-center gap-1 rounded-full bg-c1/15 px-2 py-0.5 text-[11px] font-medium"><Icon name="Eye" :size="11" />{{ t('menuVisibilityTree.visible') }}</span>
        <span v-else class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground"><Icon name="EyeOff" :size="11" />{{ t('menuVisibilityTree.hidden') }}</span>
      </div>
      <ul v-if="isParent(m)" class="border-t py-1">
        <li v-for="l in leaves(m)" :key="l.id" class="relative flex items-center gap-3 py-1.5 pl-10 pr-3">
          <span class="absolute left-[1.15rem] top-0 h-full w-px bg-border"></span><span class="absolute left-[1.15rem] top-1/2 h-px w-3 bg-border"></span>
          <Checkbox :model-value="ticked(l)" :disabled="readonly || !l.permission" :aria-label="t('menuVisibilityTree.toggle', { menu: labelOf(l) })" @update:model-value="toggleLeaf(l)" />
          <Icon v-if="l.icon" :name="l.icon" :size="14" class="text-muted-foreground" />
          <span class="min-w-0 flex-1 truncate text-sm">{{ labelOf(l) }}</span>
          <code v-if="l.permission" class="hidden font-mono text-[11px] text-muted-foreground sm:inline">{{ l.permission }}</code>
          <Icon :name="ticked(l) ? 'Eye' : 'EyeOff'" :size="13" :class="ticked(l) ? 'text-c1' : 'text-muted-foreground'" />
        </li>
      </ul>
    </li>
  </ul>
</template>
