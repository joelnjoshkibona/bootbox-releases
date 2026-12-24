<script setup lang="ts">
import { Checkbox } from '@/components/ui/checkbox'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { cn } from '@/app/lib/utils'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { groupByModule, moduleState, type PermissionItem } from '@/components/app/permission-matrix/permissions'

/**
 * Permission matrix (role Permissions tab; prototype parts_shell.js role "PERMISSIONS"): permissions grouped
 * by module in collapsible sections. The module checkbox is tri-state (all / some / none); each row has a checkbox, the
 * label, the mono `Module.action` name, an optional "Shows <menu>" chip and an Applied / Not applied label. A
 * radiogroup (All / Applied / Not applied), a search box and "n applied · n not" sit above. v-model is the list of
 * permission names; ticks are staged by the page (SaveBar), never saved here. `readonly` locks every control and shows
 * `readonlyReason`.
 */
const props = defineProps<{
  modelValue: string[]
  permissions: PermissionItem[]
  readonly?: boolean
  /** Why it is read-only ("The Owner role always has every permission."). */
  readonlyReason?: string
  class?: string
}>()
const emit = defineEmits<{ 'update:modelValue': [value: string[]] }>()
defineSlots<{ intro?(): unknown }>()

const { t } = useI18n()
const view = reactive<{ filter: 'all' | 'applied' | 'not'; q: string }>({ filter: 'all', q: '' })
const collapsed = ref<Record<string, boolean>>({})

const held = computed(() => new Set(props.modelValue))
const has = (name: string) => held.value.has(name)
const modules = computed(() => groupByModule(props.permissions))
const applied = computed(() => props.permissions.filter((p) => has(p.name)).length)

const filtered = (list: PermissionItem[]) => {
  const q = view.q.trim().toLowerCase()
  return list.filter((p) => (view.filter === 'all' || (view.filter === 'applied') === has(p.name)) && (!q || `${p.label} ${p.name}`.toLowerCase().includes(q)))
}
const visible = computed(() => modules.value.map(([mod, list]) => ({ mod, list, rows: filtered(list), state: moduleState(list, held.value) })).filter((m) => m.rows.length))
const searching = computed(() => !!view.q.trim() || view.filter !== 'all')
const isCollapsed = (mod: string) => !searching.value && !!collapsed.value[mod]

function setNames(names: string[], on: boolean) {
  if (props.readonly) return
  const next = new Set(props.modelValue)
  for (const n of names) {
    if (on) next.add(n)
    else next.delete(n)
  }
  emit('update:modelValue', [...next])
}
const toggle = (name: string) => setNames([name], !has(name))
// Ticking a module acts on all of its permissions, even those a filter hides: same as the prototype.
const toggleModule = (list: PermissionItem[]) => setNames(list.map((p) => p.name), moduleState(list, held.value) !== 'all')

const FILTERS = [
  ['all', 'permissionMatrix.all'],
  ['applied', 'permissionMatrix.applied'],
  ['not', 'permissionMatrix.notApplied'],
] as const
</script>

<template>
  <div :class="$props.class">
    <div class="mb-3 flex flex-wrap items-center gap-2">
      <div class="inline-flex rounded-md bg-muted p-0.5 text-xs" role="radiogroup" :aria-label="t('permissionMatrix.show')">
        <button v-for="f in FILTERS" :key="f[0]" type="button" role="radio" :aria-checked="view.filter === f[0]" :class="['h-7 rounded px-2.5 font-medium', view.filter === f[0] ? 'bg-background shadow' : 'text-muted-foreground']" @click="view.filter = f[0]">{{ t(f[1]) }}</button>
      </div>
      <div class="relative min-w-0 flex-1 basis-48">
        <Icon name="Search" :size="13" class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground" />
        <Input v-model="view.q" class="!h-8 pl-8 pr-8" :placeholder="t('permissionMatrix.search')" />
        <button v-if="view.q" type="button" class="absolute right-1.5 top-1/2 grid h-5 w-5 -translate-y-1/2 place-items-center rounded text-muted-foreground hover:bg-accent" :aria-label="t('permissionMatrix.clearSearch')" @click="view.q = ''"><Icon name="X" :size="12" /></button>
      </div>
      <span class="text-xs tnum text-muted-foreground" aria-live="polite"><b class="text-foreground">{{ applied }}</b> {{ t('permissionMatrix.counts', { n: permissions.length - applied }) }}</span>
    </div>
    <p v-if="readonly && readonlyReason" class="mb-3 flex items-center gap-2 rounded-lg bg-muted/60 p-2.5 text-xs text-muted-foreground"><Icon name="Lock" :size="13" />{{ readonlyReason }}</p>
    <slot v-else-if="!readonly" name="intro" />
    <div class="grid gap-3">
      <section v-for="m in visible" :key="m.mod" class="rounded-lg border">
        <div class="flex items-center gap-3 border-b bg-muted/30 px-3 py-2">
          <Checkbox :model-value="m.state === 'all'" :indeterminate="m.state === 'some'" :disabled="readonly" :aria-label="t('permissionMatrix.toggleModule', { module: m.mod })" @update:model-value="toggleModule(m.list)" />
          <button type="button" class="flex min-w-0 flex-1 items-center gap-2 text-left" :aria-expanded="!isCollapsed(m.mod)" @click="collapsed[m.mod] = !collapsed[m.mod]">
            <span class="flex-1 truncate text-sm font-medium">{{ m.mod }}</span>
            <span class="text-xs text-muted-foreground tnum">{{ m.list.filter((p) => has(p.name)).length }}/{{ m.list.length }}</span>
            <Icon name="ChevronDown" :size="14" :class="cn('text-muted-foreground transition-transform', isCollapsed(m.mod) && '-rotate-90')" />
          </button>
        </div>
        <ul v-show="!isCollapsed(m.mod)" class="divide-y">
          <li v-for="p in m.rows" :key="p.name">
            <label :class="['flex items-center gap-3 px-3 py-2', readonly ? '' : 'cursor-pointer hover:bg-muted/40']">
              <Checkbox :model-value="has(p.name)" :disabled="readonly" @update:model-value="toggle(p.name)" />
              <span class="min-w-0 flex-1"><span class="block text-sm">{{ p.label }}</span><span class="block font-mono text-[11px] text-muted-foreground">{{ p.name }}</span></span>
              <span v-if="p.menu" class="hidden items-center gap-1 rounded-md bg-muted px-1.5 py-0.5 text-[11px] text-muted-foreground sm:inline-flex"><Icon v-if="p.menu.icon" :name="p.menu.icon" :size="11" />{{ t('permissionMatrix.shows', { menu: p.menu.label }) }}</span>
              <span :class="['shrink-0 text-[11px] font-medium', has(p.name) ? 'text-c1' : 'text-muted-foreground']">{{ has(p.name) ? t('permissionMatrix.applied') : t('permissionMatrix.notApplied') }}</span>
            </label>
          </li>
        </ul>
      </section>
      <p v-if="!visible.length" class="py-8 text-center text-sm text-muted-foreground">{{ t('permissionMatrix.none') }}</p>
    </div>
  </div>
</template>
