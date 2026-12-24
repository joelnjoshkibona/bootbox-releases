<script setup lang="ts">
import { orderOf } from '@/components/app/sortable-tree'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { ApiError, api } from '@/app/lib/api'
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { ANIMS_FOR, MODES, childrenOf, isLocked, leavesOf, place, rolesWith, type AccessCheck, type MenuItem, type Mode, type RoleRow } from '@/modules/menus/pages/menus'
import { IconPicker } from '@/components/app/icon-picker'

/*
 * The gear popup (prototype MenusPage 617-660): Basics, Placement, Behavior (parents), Access. It edits a draft
 * and applies it on Save: PUT /menus/{uuid}/edit for the fields, POST /menus/reorder when the placement moved. With a
 * "check access for" subject it says whether they see this menu and offers Grant access.
 */
const props = defineProps<{
  open?: boolean
  item: MenuItem
  items: MenuItem[]
  roles: RoleRow[]
  permissions: { name: string; title?: string }[]
  check: AccessCheck | null
  onSaved?: () => void
  onGrant?: (missing: string[], title: string) => void
}>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()

const TOP = 'top'
const NONE = '__none'
const NEW = '__new'
const locked = computed(() => isLocked(props.item))
const parentOf = props.items.find((i) => i.id === props.item.parent_id)
const idx = props.item.parent_id === null ? props.items.filter((i) => i.parent_id === null).findIndex((i) => i.id === props.item.id) : childrenOf(props.items, props.item.parent_id).filter((c) => (c.group_label ?? null) === (props.item.group_label ?? null)).findIndex((c) => c.id === props.item.id)

const D = reactive({
  title: props.item.title,
  icon: props.item.icon,
  perm: props.item.perm,
  active: props.item.active,
  mode: (props.item.mode ?? 'dropdown') as Mode,
  anim: props.item.anim,
  parent: props.item.parent_id === null ? TOP : String(props.item.parent_id),
  group: props.item.group_label ?? NONE,
  index: Math.max(0, idx),
})
const newGroup = ref('')
const saving = ref(false)
const failure = ref('')

const label = (key: string, params?: Record<string, unknown>) => t(`menusPage.dialog.${key}`, params ?? {})
const parentOpts = computed(() => [{ value: TOP, label: label('topLevel') }, ...props.items.filter((i) => i.parent_id === null && i.isParent && i.id !== props.item.id).map((i) => ({ value: String(i.id), label: i.title, icon: i.icon }))])
const parentId = computed(() => (D.parent === TOP ? null : Number(D.parent)))
const groupOpts = computed(() => {
  if (parentId.value === null) return []
  const labels = [...new Set(childrenOf(props.items, parentId.value).filter((c) => c.id !== props.item.id).map((c) => c.group_label ?? NONE))]
  if (!labels.includes(D.group) && D.group !== NEW) labels.push(D.group)
  return [...labels.map((l) => ({ value: l, label: l === NONE ? label('noGroup') : l })), { value: NEW, label: label('newGroup') }]
})
const siblingsInPlace = computed(() => {
  if (parentId.value === null) return props.items.filter((i) => i.parent_id === null && i.id !== props.item.id)
  return childrenOf(props.items, parentId.value).filter((c) => c.id !== props.item.id && (c.group_label ?? NONE) === D.group)
})
const positionOpts = computed(() => {
  const n = siblingsInPlace.value.length
  return Array.from({ length: n + 1 }, (_, i) => ({ value: i, label: i === 0 ? label('first') : i === n ? label('last') : label('positionN', { n: i + 1 }) }))
})
watch(
  () => D.parent,
  () => {
    D.group = groupOpts.value.length ? groupOpts.value[0].value : NONE
    D.index = siblingsInPlace.value.length
  },
)
watch(
  () => D.group,
  () => (D.index = siblingsInPlace.value.length),
)

const permOpts = computed(() => {
  const names = props.permissions.map((p) => p.name)
  return (D.perm && !names.includes(D.perm) ? [D.perm, ...names] : names).map((n) => ({ value: n, label: n }))
})
const permLabel = (n: string) => props.permissions.find((p) => p.name === n)?.title ?? n
const modeOpts = (Object.keys(MODES) as Mode[]).map((value) => ({ value, label: t(`menusPage.${value}`), icon: MODES[value].icon }))
const animOpts = computed(() => [{ value: 'default', label: label('animDefault', { anim: t(`menusPage.anims.${MODES[D.mode].def}`) }) }, ...ANIMS_FOR[D.mode].map((a) => ({ value: a, label: t(`menusPage.anims.${a}`) }))])
const modeHelp = computed(() => label(D.mode === 'dropdown' ? 'modeDropdown' : D.mode === 'panel' ? 'modePanel' : 'modeSection'))

const leaves = computed(() => leavesOf(props.items, props.item))
const kind = computed(() => (props.item.isParent ? label('kindParent') : parentOf ? label('kindChild', { parent: parentOf.title }) : label('kindTop')))

const err = computed(() => {
  if (D.title.trim().length < 2) return label('errName')
  if (!props.item.isParent && !D.perm) return label('errPerm')
  if (D.group === NEW && !newGroup.value.trim()) return label('errGroup')
  if (!props.item.isParent && D.parent === TOP && !props.item.url) return label('errNoPage')
  return ''
})

/* ---- the subject being checked */
const seen = computed(() => props.check?.menus.find((m) => m.uuid === props.item.uuid)?.visible ?? false)
const held = computed(() => new Set(props.check?.permissions ?? []))
const missing = computed(() => (props.item.isParent ? leaves.value.map((l) => l.perm) : [D.perm]).filter((p) => p && !held.value.has(p)))

function grant() {
  const missingNow = [...missing.value]
  emit('update:open', false)
  setTimeout(() => props.onGrant?.(missingNow, props.item.title), 180)
}

async function save() {
  if (err.value || saving.value) return
  saving.value = true
  failure.value = ''
  const group = D.group === NEW ? newGroup.value.trim() : D.group === NONE ? null : D.group
  const body: Record<string, unknown> = { title: D.title.trim(), icon: D.icon, is_active: D.active }
  if (props.item.isParent) Object.assign(body, { display_mode: D.mode, animation: D.anim })
  else body.permission = D.perm
  try {
    await api(`/menus/${props.item.uuid}/edit`, { method: 'PUT', body })
    const moved = parentId.value !== props.item.parent_id || (parentId.value !== null && group !== (props.item.group_label ?? null)) || D.index !== Math.max(0, idx)
    if (moved) {
      const next = place(props.items, props.item.id, parentId.value, group, D.index)
      await api('/menus/reorder', { method: 'POST', body: { entries: orderOf(next).map((e) => ({ id: e.id, parent_id: e.parent_id, position: e.position, group_label: e.group_label ?? null })) } })
    }
    toast(label('saved'), label('savedBody', { name: D.title.trim() }), 'Settings')
    props.onSaved?.()
    emit('update:open', false)
  } catch (e) {
    failure.value = e instanceof ApiError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : label('saveFailed')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <AppDialog :open="open" :title="label('configure', { name: item.title })" :description="kind" @update:open="emit('update:open', $event)">
    <div class="grid gap-4">
      <section class="grid gap-3">
        <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">{{ label('basics') }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <div class="grid gap-1.5"><label for="mc-l" class="text-sm font-medium">{{ label('name') }}</label><Input id="mc-l" v-model="D.title" /></div>
          <IconPicker v-model="D.icon" :label="label('icon')" />
        </div>
        <label class="flex items-center justify-between gap-3 rounded-lg border p-3"><span><span class="block text-sm font-medium">{{ label('show') }}</span><span class="block text-xs text-muted-foreground">{{ locked ? label('showLocked') : label('showOn') }}</span></span><Switch v-model="D.active" :disabled="locked" /></label>
      </section>
      <section class="grid gap-3">
        <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">{{ label('placement') }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <div class="grid gap-1.5"><span class="text-sm font-medium">{{ label('parent') }}</span><Select v-model="D.parent" :aria-label="label('parent')" :options="parentOpts" :disabled="item.isParent" /><p v-if="item.isParent" class="text-xs text-muted-foreground">{{ label('parentsTop') }}</p></div>
          <div class="grid gap-1.5"><span class="text-sm font-medium">{{ label('position') }}</span><Select v-model="D.index" :aria-label="label('position')" :options="positionOpts" /></div>
          <div v-if="D.parent !== TOP" class="grid gap-1.5 sm:col-span-2"><span class="text-sm font-medium">{{ label('group') }}</span><Select v-model="D.group" :aria-label="label('group')" :options="groupOpts" /><Input v-if="D.group === NEW" v-model="newGroup" :placeholder="label('newGroupPlaceholder')" /><p class="text-xs text-muted-foreground">{{ label('groupHelp') }}</p></div>
        </div>
      </section>
      <section v-if="item.isParent" class="grid gap-3">
        <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">{{ label('behavior') }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <div class="grid gap-1.5"><span class="text-sm font-medium">{{ label('opensAs') }}</span><Select v-model="D.mode" :aria-label="label('opensAs')" :options="modeOpts" /></div>
          <div class="grid gap-1.5"><span class="text-sm font-medium">{{ label('animation') }}</span><Select v-model="D.anim" :aria-label="label('animation')" :options="animOpts" :disabled="D.mode === 'section'" /></div>
        </div>
        <p class="text-xs text-muted-foreground">{{ modeHelp }}</p>
      </section>
      <section class="grid gap-3">
        <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">{{ label('access') }}</p>
        <template v-if="item.isParent">
          <p class="text-sm text-muted-foreground">{{ label('anyPre') }} <b class="text-foreground">{{ t('menusPage.any') }}</b> {{ label('anyPost') }}</p>
          <ul class="flex flex-wrap gap-1.5"><li v-for="l in leaves" :key="l.id" class="inline-flex items-center gap-1 rounded-md bg-muted px-2 py-1 text-xs"><Icon :name="l.icon" :size="12" />{{ l.title }} <code class="font-mono text-[10px] text-muted-foreground">{{ l.perm }}</code></li></ul>
        </template>
        <div v-else class="grid gap-1.5"><span class="text-sm font-medium">{{ label('requiredPermission') }}</span><Select v-model="D.perm" :aria-label="label('requiredPermission')" :options="permOpts" /><p class="text-xs text-muted-foreground">{{ label('heldBy', { label: permLabel(D.perm), roles: rolesWith(roles, D.perm).join(', ') || label('noRoleYet') }) }}</p></div>
        <div v-if="check" class="flex flex-wrap items-center gap-2 rounded-lg border p-3 text-sm">
          <Icon :name="seen ? 'Eye' : 'Lock'" :size="15" :class="seen ? 'text-c1' : 'text-muted-foreground'" />
          <span class="min-w-0 flex-1">{{ seen ? label('canSee', { name: check.subject.name }) : label('cannotSee', { name: check.subject.name }) }}</span>
          <Button v-if="missing.length" size="sm" variant="outline" @click="grant"><Icon name="KeyRound" :size="13" />{{ label('grant') }}</Button>
        </div>
      </section>
    </div>
    <p v-if="err || failure" class="flex items-center gap-1.5 text-sm text-destructive"><Icon name="CircleAlert" :size="14" />{{ err || failure }}</p>
    <template #footer>
      <Button :disabled="!!err || saving" @click="save"><Icon name="Check" :size="14" />{{ label('save') }}</Button>
    </template>
  </AppDialog>
</template>
