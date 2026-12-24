<script setup lang="ts">
import { SortableTree, type SortOrderEntry, type SortableItem } from '@/components/app/sortable-tree'
import { Icon } from '@/components/ui/icon'
import { ref } from 'vue'

interface Row extends SortableItem {
  title: string
  icon: string
  perm?: string
}
const items = ref<Row[]>([
  { id: 'forms', parent_id: null, title: 'Forms', icon: 'ClipboardList', perm: 'Forms.list' },
  { id: 'access', parent_id: null, title: 'Users and access', icon: 'ShieldCheck', is_parent: true },
  { id: 'users', parent_id: 'access', title: 'Users', icon: 'Users', perm: 'Users.list' },
  { id: 'roles', parent_id: 'access', title: 'Roles', icon: 'Shield', perm: 'Roles.list' },
  { id: 'system', parent_id: null, title: 'System', icon: 'Server', is_parent: true },
  { id: 'logs', parent_id: 'system', title: 'Audit logs', icon: 'ScrollText', perm: 'AuditLogs.list', group_label: 'Monitoring' },
  { id: 'queue', parent_id: 'system', title: 'Queue', icon: 'ListTodo', perm: 'QueueManager.list', group_label: 'Monitoring' },
  { id: 'media', parent_id: 'system', title: 'Media', icon: 'Image', perm: 'Media.list', group_label: 'Content' },
])
const last = ref<SortOrderEntry[]>([])
function onReorder(order: SortOrderEntry[]) {
  last.value = order
  // The page persists the order, then passes the saved items back.
  const by = new Map(items.value.map((i) => [i.id, i]))
  items.value = order.map((o) => ({ ...(by.get(o.id) as Row), parent_id: o.parent_id, ...(o.group_label !== undefined ? { group_label: o.group_label } : {}) }))
}
</script>

<template>
  <div class="grid gap-2">
    <div class="rounded-xl border bg-card">
      <SortableTree :items="items" @reorder="onReorder">
        <template #row="{ item, depth, children, collapsed, toggle }">
          <div class="flex min-w-0 items-center gap-2.5">
            <span v-if="depth === 0" class="grid h-8 w-8 shrink-0 place-items-center rounded-md bg-muted text-muted-foreground"><Icon :name="(item as Row).icon" :size="16" /></span>
            <Icon v-else :name="(item as Row).icon" :size="15" class="shrink-0 text-muted-foreground" />
            <div class="min-w-0">
              <div class="flex items-center gap-1.5 text-sm" :class="depth === 0 && 'font-medium'">
                <span class="truncate">{{ (item as Row).title }}</span>
                <button v-if="children" type="button" class="grid h-5 w-5 shrink-0 place-items-center rounded text-muted-foreground hover:bg-accent" :aria-label="`${collapsed ? 'Show' : 'Hide'} children of ${(item as Row).title}`" @click="toggle"><Icon name="ChevronDown" :size="13" :class="['transition-transform', collapsed && '-rotate-90']" /></button>
              </div>
              <p class="truncate font-mono text-[11px] text-muted-foreground">{{ (item as Row).perm ?? `${children} children` }}</p>
            </div>
          </div>
        </template>
      </SortableTree>
    </div>
    <p class="text-xs text-muted-foreground">Drag the grips, or focus one and press Enter, then Up / Down, Enter to drop, Escape to cancel.</p>
    <details v-if="last.length" class="text-xs text-muted-foreground"><summary class="cursor-pointer">Last emitted order</summary><code class="mt-1 block whitespace-pre-wrap break-all rounded bg-muted p-2 font-mono">{{ JSON.stringify(last) }}</code></details>
  </div>
</template>
