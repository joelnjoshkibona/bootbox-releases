<script setup lang="ts">
import { webAddress } from '@/app/product'
import { Icon } from '@/components/ui/icon'
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import OrgAvatar from '@/components/app/org-switcher/OrgAvatar.vue'
import type { Org } from '@/components/app/org-switcher/types'

/*
 * Sidebar-top organization switcher (prototype OrgSwitcher). The popover is portalled with
 * collisionPadding 8 and opens to the right of the rail when collapsed. Orgs come in as
 * props; the parent switches (curtain, reset search) and opens Create organization.
 * Alt+1…9 is handled once by AppShell (this component can be mounted twice).
 */
const props = withDefaults(defineProps<{ collapsed?: boolean; org: Org; orgs?: Org[]; /** false hides Create organization (View as is read-only). */ canCreate?: boolean }>(), { orgs: () => [], canCreate: true })
const emit = defineEmits<{ switch: [org: Org]; create: [] }>()
const { t, te } = useI18n()

const open = ref(false)
const q = ref('')
watch(open, (v) => {
  if (!v) q.value = ''
})

const list = computed(() => props.orgs.filter((o) => !q.value || o.name.toLowerCase().includes(q.value.toLowerCase())))
/** The platform's roles are translated; a product's own main role shows its name. */
const roleLabel = (o: { role: string; roleName?: string | null }) => (te(`orgSwitcher.roles.${o.role}`) ? t(`orgSwitcher.roles.${o.role}`) : (o.roleName ?? o.role))
const same = (a: Org, b: Org) => a.id === b.id

function pick(o: Org) {
  open.value = false
  emit('switch', o)
}
function create() {
  open.value = false
  emit('create')
}
</script>

<template>
  <PopoverRoot v-model:open="open">
    <PopoverTrigger as-child>
      <button type="button" :aria-label="t('orgSwitcher.trigger', { name: org.name })" aria-haspopup="listbox" :class="['flex w-full items-center gap-2 rounded-md p-1.5 text-left transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring', collapsed && 'justify-center', open && 'bg-accent']">
        <OrgAvatar :org="org" />
        <span v-if="!collapsed" class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold">{{ org.name }}</span><span class="block truncate text-xs text-muted-foreground">{{ roleLabel(org) }} · {{ webAddress(org.slug) }}</span></span>
        <Icon v-if="!collapsed" name="ChevronsUpDown" :size="14" class="text-muted-foreground" />
      </button>
    </PopoverTrigger>
    <PopoverPortal>
      <PopoverContent :side="collapsed ? 'right' : 'bottom'" align="start" :side-offset="collapsed ? 8 : 4" :collision-padding="8" role="listbox" :aria-label="t('orgSwitcher.listLabel')" class="pop z-[95] max-h-[calc(100dvh-1rem)] w-72 max-w-[calc(100vw-1rem)] overflow-y-auto rounded-lg border bg-popover p-1.5 text-popover-foreground shadow-xl">
        <div v-if="orgs.length > 4" class="relative mb-1"><Icon name="Search" :size="13" class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground" /><input v-model="q" :placeholder="t('orgSwitcher.find')" :aria-label="t('orgSwitcher.find')" class="h-8 w-full rounded-md border border-input bg-transparent pl-8 pr-2 text-sm outline-none focus:ring-1 focus:ring-ring" /></div>
        <p class="px-2 pb-1 pt-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ t('orgSwitcher.heading') }}</p>
        <button v-for="o in list" :key="o.id" type="button" role="option" :aria-selected="same(o, org)" class="flex w-full items-center gap-2.5 rounded-md p-2 text-left hover:bg-accent focus-visible:bg-accent focus-visible:outline-none" @click="pick(o)">
          <OrgAvatar :org="o" />
          <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">{{ o.name }}</span><span class="block truncate text-xs text-muted-foreground tnum">{{ roleLabel(o) }}<template v-if="o.formCount != null"> · {{ t('orgSwitcher.forms', { n: o.formCount }, o.formCount) }}</template></span></span>
          <Icon v-if="same(o, org)" name="Check" :size="15" class="text-primary" /><kbd v-else-if="orgs.indexOf(o) < 9" class="hidden rounded border bg-muted px-1 font-mono text-[10px] text-muted-foreground sm:inline">⌥{{ orgs.indexOf(o) + 1 }}</kbd>
        </button>
        <div v-if="canCreate" class="-mx-1.5 my-1 h-px bg-border"></div>
        <button v-if="canCreate" type="button" class="flex w-full items-center gap-2.5 rounded-md p-2 text-left text-sm hover:bg-accent" @click="create"><span class="grid h-8 w-8 place-items-center rounded-md border border-dashed text-muted-foreground"><Icon name="Plus" :size="15" /></span>{{ t('orgSwitcher.create') }}</button>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>
