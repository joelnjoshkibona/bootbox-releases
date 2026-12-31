<script setup lang="ts">
import { GrantDialog, type GrantConfirm } from '@/components/app/grant-dialog'
import { AccessGate } from '@/components/app/module-page'
import { SortableTree, type SortOrderEntry } from '@/components/app/sortable-tree'
import { Skeleton } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Select } from '@/components/ui/select'
import { openModal } from '@/app/composables/useModal'
import { ApiError, api } from '@/app/lib/api'
import { NotSavedYet } from '@/app/lib/held'
import { useAuthStore } from '@/app/stores/auth'
import { useMenusStore } from '@/app/stores/menus'
import { computed, onMounted, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import MenuConfigDialog from '@/modules/menus/pages/MenuConfigDialog.vue'
import { animOf, flatten, leavesOf, rolesSeeing, rolesWith, type AccessCheck, type MenuItem, type MenuRow, type RoleRow } from '@/modules/menus/pages/menus'

/*
 * /:org/menus (Configuration > Menu Management): a platform tool. Parent and child rows with their type,
 * permission, who sees them and status; drag to reorder (POST /menus/reorder), the gear edits one menu. "Check access
 * for" simulates a role or a user (GET /menus/access-check) and offers Grant access for what is missing.
 */
const { t } = useI18n()
const auth = useAuthStore()
const sidebar = useMenusStore()

const items = shallowRef<MenuItem[]>([])
const roles = shallowRef<RoleRow[]>([])
const permissions = shallowRef<{ name: string; title?: string }[]>([])
const users = shallowRef<{ uuid: string; name: string }[]>([])
const failed = ref(false)
const loading = ref(true)
const subject = ref('')
const check = shallowRef<AccessCheck | null>(null)
const canEdit = computed(() => auth.can('Menus.edit'))

/** The API's lists answer { data: { data: rows } } (or { data: rows } unpaginated). */
function rowsOf<T>(res: unknown): T[] {
  const d = (res as { data?: unknown } | null)?.data
  if (Array.isArray(d)) return d as T[]
  const inner = (d as { data?: unknown } | undefined)?.data
  return Array.isArray(inner) ? (inner as T[]) : []
}
const NO_PAGE = { params: { paginate: false } }

async function loadTree() {
  items.value = flatten(rowsOf<MenuRow>(await api('/menus/list-all')))
}
async function loadRoles() {
  roles.value = rowsOf<RoleRow>(await api('/roles/list', { query: NO_PAGE }))
}
async function load() {
  failed.value = false
  loading.value = true
  try {
    await Promise.all([loadTree(), loadRoles()])
    // The pickers are only needed for the gear popup and the subject select; a failure there is not fatal.
    void api('/permissions/list', { query: NO_PAGE }).then((r) => (permissions.value = rowsOf(r))).catch(() => undefined)
    void api('/users/list', { query: { params: { per_page: 100 } } }).then((r) => (users.value = rowsOf(r))).catch(() => undefined)
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
onMounted(load)

/* ---- check access for */
const subjectOpts = computed(() => [
  { value: 'none', label: t('menusPage.nobody') },
  { group: t('menusPage.rolesGroup') },
  ...roles.value.map((r) => ({ value: `role:${r.uuid}`, label: r.name, icon: 'Shield' })),
  { group: t('menusPage.usersGroup') },
  ...users.value.map((u) => ({ value: `user:${u.uuid}`, label: u.name, icon: 'UserRound' })),
])
async function pickSubject(v: string | number) {
  subject.value = v === 'none' ? '' : String(v)
  await refreshCheck()
}
async function refreshCheck() {
  if (!subject.value) {
    check.value = null
    return
  }
  const [kind, uuid] = subject.value.split(':')
  try {
    const res = (await api<{ data: AccessCheck }>('/menus/access-check', { query: kind === 'role' ? { role_uuid: uuid } : { user_uuid: uuid } })).data
    check.value = res
  } catch {
    check.value = null
    subject.value = ''
  }
}
const visibleMap = computed(() => new Map((check.value?.menus ?? []).map((m) => [m.uuid, m.visible])))
const seenBy = (m: MenuItem) => visibleMap.value.get(m.uuid) ?? false

/* ---- rows */
const tops = computed(() => items.value.filter((i) => i.parent_id === null))
const typeText = (m: MenuItem) => {
  if (m.parent_id !== null) return m.group_label ? `${t('menusPage.page')} · ${m.group_label}` : t('menusPage.page')
  if (!m.isParent) return t('menusPage.link')
  const mode = m.mode ?? 'dropdown'
  return t(`menusPage.${mode}`) + (mode === 'section' ? '' : ` · ${t(`menusPage.anims.${animOf(mode, m.anim)}`)}`)
}
const whoSees = (m: MenuItem) => (m.isParent ? rolesSeeing(roles.value, leavesOf(items.value, m).map((l) => l.perm)) : rolesWith(roles.value, m.perm))
const who = (m: MenuItem) => whoSees(m).join(', ') || t('menusPage.nobodyRole')
const COLS = 'md:grid md:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1.1fr)_5rem_2.25rem]'

/* ---- reorder */
async function onReorder(order: SortOrderEntry[]) {
  const prev = items.value
  const by = new Map(prev.map((i) => [i.id, i]))
  items.value = order.map((o) => ({ ...(by.get(Number(o.id)) as MenuItem), parent_id: o.parent_id === null ? null : Number(o.parent_id), ...(o.group_label !== undefined ? { group_label: o.group_label } : {}) }))
  try {
    await api('/menus/reorder', { method: 'POST', body: { entries: order.map((o) => ({ id: o.id, parent_id: o.parent_id, position: o.position, group_label: o.group_label ?? null })) } })
    toast(t('menusPage.orderSaved'), t('menusPage.orderSavedBody'), 'GripVertical')
    void sidebar.load()
  } catch (e) {
    items.value = prev
    if (!(e instanceof NotSavedYet)) toast(t('menusPage.orderFailed'), { tone: 'danger', icon: 'CircleAlert' })
  }
}

/* ---- gear popup and grants */
function configure(item: MenuItem) {
  openModal(MenuConfigDialog, {
    item,
    items: items.value,
    roles: roles.value,
    permissions: permissions.value,
    check: check.value,
    onSaved: () => {
      void loadTree().then(refreshCheck)
      void sidebar.load()
    },
    onGrant: askGrant,
  })
}

function askGrant(missing: string[], title: string) {
  const c = check.value
  if (!c || !missing.length) return
  const role = roles.value.find((r) => r.uuid === (c.subject.kind === 'role' ? c.subject.uuid : c.subject.role?.uuid))
  const modal = openModal(GrantDialog, {
    title,
    subjectName: c.subject.name,
    permissions: missing.map((name) => ({ name, label: permissions.value.find((p) => p.name === name)?.title, heldBy: rolesWith(roles.value, name) })),
    role: role ? { name: role.name, holders: role.holders_count ?? null, locked: role.name === 'Owner' } : null,
    user: c.subject.kind === 'user' ? { name: c.subject.name } : null,
    onConfirm: async (g: GrantConfirm) => {
      try {
        if (g.target === 'role' && role) {
          // The full set in one staged write. A shared main role is copied to the organization on its first save,
          // so follow the saved role's uuid when it changed.
          const saved = await api<{ data?: { uuid?: string } }>(`/roles/${role.uuid}/permissions`, { method: 'PUT', body: { permissions: [...new Set([...(role.permissions ?? []), ...g.permissions])] } })
          const savedUuid = saved?.data?.uuid
          if (savedUuid && savedUuid !== role.uuid && subject.value === `role:${role.uuid}`) subject.value = `role:${savedUuid}`
          toast(t('menusPage.granted.roleTitle', { role: role.name }), t('menusPage.granted.roleBody', { n: g.permissions.length }, g.permissions.length), 'Shield')
        } else {
          for (const permission of g.permissions) await api(`/users/${c.subject.uuid}/direct-grants`, { method: 'POST', body: { permission, ...(g.reason ? { reason: g.reason } : {}) } })
          toast(t('menusPage.granted.userTitle', { name: c.subject.name }), t('menusPage.granted.userBody'), 'UserRound')
        }
        modal.close(true)
        await Promise.all([loadRoles(), refreshCheck()])
      } catch (e) {
        if (e instanceof NotSavedYet) return void (e.sent && modal.close()) // it waits for approval, and said so
        toast(e instanceof ApiError ? e.message : t('menusPage.granted.failed'), { tone: 'danger', icon: 'CircleAlert' })
      }
    },
  })
}
</script>

<template>
  <AccessGate>
    <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-3">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 class="text-xl font-semibold tracking-tight">{{ t('menusPage.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('menusPage.subtitle') }}</p>
        </div>
        <div class="grid w-full gap-1 sm:w-72"><span class="text-xs font-medium text-muted-foreground">{{ t('menusPage.checkFor') }}</span><Select :aria-label="t('menusPage.checkFor')" :model-value="subject || 'none'" :options="subjectOpts" align="end" @update:model-value="pickSubject" /></div>
      </div>

      <div class="kpi flex flex-wrap items-center gap-x-5 gap-y-2 rounded-xl border bg-card px-4 py-3 text-xs text-muted-foreground shadow-sm">
        <span class="flex items-center gap-1.5 font-medium text-foreground"><Icon name="Info" :size="14" class="text-primary" />{{ t('menusPage.howTitle') }}</span>
        <span class="flex items-center gap-1.5"><Icon name="KeyRound" :size="13" />{{ t('menusPage.howOne') }}</span>
        <span class="flex items-center gap-1.5"><Icon name="GitMerge" :size="13" />{{ t('menusPage.howAnyPre') }} <b class="text-foreground">{{ t('menusPage.any') }}</b> {{ t('menusPage.howAnyPost') }}</span>
        <span class="flex items-center gap-1.5"><Icon name="EyeOff" :size="13" />{{ t('menusPage.howNone') }}</span>
      </div>
      <div v-if="check" class="flex flex-wrap items-center gap-3 rounded-xl border border-primary/30 bg-primary/5 px-4 py-2.5 text-sm">
        <Icon :name="check.subject.kind === 'role' ? 'Shield' : 'UserRound'" class="text-primary" />
        <span class="min-w-0 flex-1"><b>{{ check.subject.name }}</b> {{ t('menusPage.seesRest', { n: check.summary.visible_top, total: check.summary.total_top }) }}</span>
        <Button size="sm" variant="ghost" @click="pickSubject('')"><Icon name="X" :size="14" />{{ t('menusPage.stop') }}</Button>
      </div>

      <Transition name="xfade" mode="out-in">
        <div v-if="failed" class="flex items-center gap-3 rounded-xl border border-destructive/40 bg-destructive/5 p-3 text-sm"><Icon name="CircleAlert" :size="16" class="text-destructive" /><span class="flex-1">{{ t('menusPage.loadFailed') }}</span><Button size="sm" variant="outline" @click="load">{{ t('menusPage.retry') }}</Button></div>
        <Skeleton v-else-if="loading" class="h-96 rounded-xl" />
        <div v-else class="kpi overflow-hidden rounded-xl border bg-card shadow-sm" style="animation-delay: 60ms">
          <div :class="['hidden items-center gap-3 border-b bg-muted/30 py-2 pl-[3.25rem] pr-3 text-xs font-medium text-muted-foreground', COLS]"><span>{{ t('menusPage.colMenu') }}</span><span>{{ t('menusPage.colOpens') }}</span><span>{{ t('menusPage.colWho') }}</span><span>{{ t('menusPage.colStatus') }}</span><span></span></div>
          <SortableTree :items="items" :disabled="!canEdit" :label="(i) => (i as MenuItem).title" :can-have-children="(i) => (i as MenuItem).isParent" @reorder="onReorder">
            <template #row="{ item, depth, children, collapsed, toggle }">
              <div :class="['grid grid-cols-[minmax(0,1fr)_2.25rem] items-center gap-x-3 gap-y-1 md:items-center', COLS]">
                <div class="flex min-w-0 items-center gap-2.5">
                  <span v-if="depth === 0" class="grid h-8 w-8 shrink-0 place-items-center rounded-md bg-muted text-muted-foreground"><Icon :name="(item as MenuItem).icon" :size="16" /></span>
                  <Icon v-else :name="(item as MenuItem).icon" :size="15" class="shrink-0 text-muted-foreground" />
                  <div class="min-w-0">
                    <p class="flex items-center gap-1.5 text-sm" :class="depth === 0 && 'font-medium'">
                      <span class="truncate">{{ (item as MenuItem).title }}</span>
                      <button v-if="depth === 0 && children" type="button" class="grid h-5 w-5 shrink-0 place-items-center rounded text-muted-foreground hover:bg-accent" :aria-label="t('menusPage.toggleChildren', { action: collapsed ? t('menusPage.showAction') : t('menusPage.hideAction'), name: (item as MenuItem).title })" @click="toggle"><Icon name="ChevronDown" :size="13" :class="['transition-transform', collapsed && '-rotate-90']" /></button>
                    </p>
                    <p v-if="(item as MenuItem).isParent" class="truncate text-xs text-muted-foreground">{{ t('menusPage.childrenCount', { n: children }) }}</p>
                    <p v-else class="truncate font-mono text-muted-foreground" :class="depth === 1 ? 'text-[11px]' : 'text-xs'"><code class="font-mono">{{ (item as MenuItem).perm }}</code></p>
                  </div>
                </div>
                <Button variant="ghost" size="icon-sm" class="col-start-2 row-start-1 md:col-start-5 md:row-start-1" :aria-label="t('menusPage.configure', { name: (item as MenuItem).title })" @click="configure(item as MenuItem)"><Icon name="Settings" :size="depth === 0 ? 16 : 15" /></Button>
                <p class="col-start-1 text-xs text-muted-foreground md:col-start-2 md:row-start-1 md:text-sm"><span class="md:hidden">{{ t('menusPage.opensAs') }}</span>{{ typeText(item as MenuItem) }}</p>
                <p class="col-start-1 truncate text-xs text-muted-foreground md:col-start-3 md:row-start-1 md:text-sm" :title="who(item as MenuItem)"><span class="md:hidden">{{ t('menusPage.who') }}</span>{{ who(item as MenuItem) }}</p>
                <div class="col-start-1 flex flex-wrap gap-1 md:col-start-4 md:row-start-1">
                  <span v-if="!(item as MenuItem).active" class="inline-flex items-center gap-1 rounded-full bg-muted px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground"><Icon name="EyeOff" :size="11" />{{ t('menusPage.off') }}</span>
                  <template v-else-if="check"><span v-if="seenBy(item as MenuItem)" class="inline-flex items-center gap-1 rounded-full bg-c1/15 px-1.5 py-0.5 text-[11px] font-medium"><Icon name="Eye" :size="11" />{{ t('menusPage.seesPill') }}</span><span v-else class="inline-flex items-center gap-1 rounded-full bg-muted px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground"><Icon name="Lock" :size="11" />{{ t('menusPage.hiddenPill') }}</span></template>
                  <span v-else-if="depth === 0" class="inline-flex items-center gap-1 rounded-full bg-c1/15 px-1.5 py-0.5 text-[11px] font-medium"><Icon name="Eye" :size="11" />{{ t('menusPage.on') }}</span>
                </div>
              </div>
            </template>
          </SortableTree>
        </div>
      </Transition>
      <p v-if="tops.length" class="text-xs text-muted-foreground">{{ t('menusPage.footNote') }}</p>
    </div>
  </AccessGate>
</template>
