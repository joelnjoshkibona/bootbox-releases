<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { Tabs } from '@/components/ui/tabs'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ViewAsLoaders, ViewAsOption, ViewAsUser, ViewAsPreview, ViewAsStart } from '@/components/app/view-as/types'

/*
 * View as picker (prototype ViewAsDialog): a real user, or a role built from a main role plus an optional
 * custom role at a location. Read-only and audited. The page passes the loaders (API-backed) and listens for `start`.
 */
const props = withDefaults(defineProps<{ open?: boolean; loaders: ViewAsLoaders; starting?: boolean; error?: string }>(), { open: false, starting: false })
const emit = defineEmits<{ 'update:open': [value: boolean]; start: [input: ViewAsStart] }>()
const { t, te } = useI18n()

const V = reactive({ mode: 'user', q: '', uuid: '', loc: '', main: 'viewer' as string, custom: '', rloc: '' })

/* users */
const users = ref<ViewAsUser[]>([])
const loadingUsers = ref(true)
let usersTimer: ReturnType<typeof setTimeout> | undefined
let usersCtrl: AbortController | null = null
function loadUsers() {
  clearTimeout(usersTimer)
  usersTimer = setTimeout(
    async () => {
      usersCtrl?.abort()
      const c = (usersCtrl = new AbortController())
      loadingUsers.value = true
      try {
        const rows = await props.loaders.users(V.q.trim(), c.signal)
        if (!c.signal.aborted) users.value = rows
      } catch {
        if (!c.signal.aborted) users.value = []
      } finally {
        if (!c.signal.aborted) loadingUsers.value = false
      }
    },
    V.q ? 250 : 0,
  )
}
watch(() => V.q, loadUsers)
const picked = computed(() => users.value.find((p) => p.uuid === V.uuid))
watch(
  () => V.uuid,
  () => {
    const l = picked.value?.locations ?? []
    V.loc = l[0]?.value ?? ''
  },
)

/* roles and locations (loaded once, on first use of the "A role" tab) */
const customRoles = ref<ViewAsOption[]>([])
const mainRoles = ref<ViewAsOption[] | null>(null)
const locations = ref<ViewAsOption[]>([])
let rolesLoaded = false
async function loadRoleData() {
  if (rolesLoaded) return
  rolesLoaded = true
  const c = new AbortController()
  try {
    const [r, l, m] = await Promise.all([props.loaders.roles(c.signal), props.loaders.locations(c.signal), props.loaders.mainRoles?.(c.signal) ?? null])
    customRoles.value = r
    mainRoles.value = m
    locations.value = l
    // The first location below the organization is the natural start for a custom role (prototype).
    V.rloc = (l.find((o) => (o.depth ?? 1) > 0) ?? l[0])?.value ?? ''
  } catch {
    rolesLoaded = false
  }
}
watch(
  () => V.mode,
  (m) => m === 'role' && loadRoleData(),
)

/* the summary box */
const summary = ref<ViewAsPreview | null>(null)
const summaryFailed = ref(false)
let previewTimer: ReturnType<typeof setTimeout> | undefined
let previewCtrl: AbortController | null = null
watch(
  () => [V.mode, V.main, V.custom, V.rloc] as const,
  ([mode, main, custom, rloc]) => {
    clearTimeout(previewTimer)
    if (mode !== 'role') return
    previewTimer = setTimeout(async () => {
      previewCtrl?.abort()
      const c = (previewCtrl = new AbortController())
      try {
        const res = await props.loaders.preview({ main_role: main, ...(custom ? { role_uuid: custom, ...(rloc ? { location_uuid: rloc } : {}) } : {}) }, c.signal)
        if (c.signal.aborted) return
        summary.value = res
        summaryFailed.value = false
      } catch {
        if (!c.signal.aborted) summaryFailed.value = true
      }
    }, 120)
  },
  { immediate: true },
)

watch(
  () => props.open,
  (v) => {
    if (v) {
      Object.assign(V, { mode: 'user', q: '', uuid: '', loc: '', main: 'viewer', custom: '' })
      loadUsers()
    } else {
      usersCtrl?.abort()
      previewCtrl?.abort()
    }
  },
  { immediate: true },
)
onBeforeUnmount(() => {
  clearTimeout(usersTimer)
  clearTimeout(previewTimer)
  usersCtrl?.abort()
  previewCtrl?.abort()
})

// The platform's roles keep their translated names; a product's main role is named as its module declares it.
const mainLabel = (o: ViewAsOption) => (te(`viewAs.roles.${o.value}`) ? t(`viewAs.roles.${o.value}`) : o.label)
const mainOpts = computed(() =>
  (mainRoles.value ?? ['viewer', 'editor', 'admin'].map((value) => ({ value, label: value }))).map((o) => ({ value: o.value, label: mainLabel(o) })),
)
// A select item cannot have an empty value, so "None" is a sentinel that maps back to no custom role.
const NONE = '__none'
const customOpts = computed(() => [{ value: NONE, label: t('viewAs.dialog.noCustom') }, ...customRoles.value])
const customModel = computed({ get: () => V.custom || NONE, set: (v: string | number) => (V.custom = v === NONE ? '' : String(v)) })
const locOpts = computed(() => picked.value?.locations ?? [])
const canStart = computed(() => !props.starting && (V.mode === 'user' ? !!V.uuid : !!V.main && (!V.custom || !!V.rloc)))
const initials = (name: string) => name.split(' ').filter(Boolean).map((x) => x[0]).join('').slice(0, 2)

function start() {
  if (!canStart.value) return
  if (V.mode === 'user') emit('start', { mode: 'user', user_uuid: V.uuid, ...(V.loc && locOpts.value.length > 1 ? { location_uuid: V.loc } : {}) })
  else emit('start', { mode: 'role', main_role: V.main, ...(V.custom ? { role_uuid: V.custom, location_uuid: V.rloc } : {}) })
}
</script>

<template>
  <AppDialog :open="open" :title="t('viewAs.dialog.title')" :description="t('viewAs.dialog.description')" @update:open="emit('update:open', $event)">
    <Tabs v-model="V.mode" :items="[{ value: 'user', label: t('viewAs.dialog.user') }, { value: 'role', label: t('viewAs.dialog.role') }]" full />
    <div v-if="V.mode === 'user'" class="grid grid-cols-[minmax(0,1fr)] gap-3">
      <div class="relative"><Icon name="Search" :size="14" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" /><Input v-model="V.q" class="pl-8" :placeholder="t('viewAs.dialog.find')" :aria-label="t('viewAs.dialog.find')" /></div>
      <div class="grid max-h-64 gap-1 overflow-y-auto" role="radiogroup" :aria-label="t('viewAs.dialog.userLabel')">
        <template v-if="loadingUsers && !users.length"><div v-for="n in 3" :key="n" class="h-[52px] animate-pulse rounded-lg bg-muted/70"></div></template>
        <button v-for="m in users" :key="m.uuid" type="button" role="radio" :aria-checked="V.uuid === m.uuid" :class="['flex items-center gap-3 rounded-lg border p-2 text-left', V.uuid === m.uuid ? 'border-primary/60 bg-primary/5' : 'border-transparent hover:bg-muted/60']" @click="V.uuid = m.uuid">
          <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold uppercase text-primary">{{ initials(m.name) }}</span>
          <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">{{ m.name }}</span><span v-if="m.sub" class="block truncate text-xs text-muted-foreground">{{ m.sub }}</span></span>
          <Icon v-if="V.uuid === m.uuid" name="Check" :size="15" class="text-primary" />
        </button>
        <p v-if="!loadingUsers && !users.length" class="px-2 py-6 text-center text-sm text-muted-foreground">{{ t('viewAs.dialog.nobody') }}</p>
      </div>
      <div v-if="locOpts.length > 1" class="grid gap-1.5"><span class="text-sm font-medium">{{ t('viewAs.dialog.startAt') }}</span><Select v-model="V.loc" :aria-label="t('viewAs.dialog.startAt')" :options="locOpts" trigger-class="" /></div>
    </div>
    <div v-else class="grid grid-cols-[minmax(0,1fr)] gap-3">
      <p class="text-xs text-muted-foreground">{{ t('viewAs.dialog.roleHelp') }}</p>
      <div class="grid gap-3 sm:grid-cols-2 [&>*]:min-w-0">
        <div class="grid gap-1.5"><span class="text-sm font-medium">{{ t('viewAs.dialog.mainRole') }}</span><Select v-model="V.main" :aria-label="t('viewAs.dialog.mainRole')" :options="mainOpts" trigger-class="" /></div>
        <div class="grid gap-1.5"><span class="text-sm font-medium">{{ t('viewAs.dialog.customRole') }}</span><Select v-model="customModel" :aria-label="t('viewAs.dialog.customRole')" :options="customOpts" trigger-class="" /></div>
      </div>
      <div v-if="V.custom" class="grid gap-1.5"><span class="text-sm font-medium">{{ t('viewAs.dialog.atLocation') }}<span class="text-destructive"> *</span></span><Select v-model="V.rloc" :aria-label="t('viewAs.dialog.atLocation')" :options="locations" trigger-class="" /><p class="text-xs text-muted-foreground">{{ t('viewAs.dialog.atLocationHelp') }}</p></div>
      <div class="grid gap-2 rounded-lg border bg-muted/30 p-3 text-sm" aria-live="polite">
        <template v-if="summary">
          <p class="flex items-center gap-2"><Icon name="KeyRound" :size="14" class="text-muted-foreground" /><span class="font-medium tnum">{{ t('viewAs.dialog.permissions', { n: summary.perms_count }, summary.perms_count) }}</span></p>
          <p class="flex items-start gap-2"><Icon name="MapPin" :size="14" class="mt-0.5 text-muted-foreground" /><span>{{ summary.scope_label }}</span></p>
          <p class="flex items-start gap-2"><Icon name="PanelLeft" :size="14" class="mt-0.5 text-muted-foreground" /><span>{{ t('viewAs.dialog.menu', { menus: summary.menus.join(', ') }) }}</span></p>
        </template>
        <p v-else-if="summaryFailed" class="text-muted-foreground">{{ t('viewAs.dialog.summaryFailed') }}</p>
        <div v-else class="grid gap-2" aria-hidden="true"><div class="h-4 w-1/3 animate-pulse rounded bg-muted"></div><div class="h-4 w-2/3 animate-pulse rounded bg-muted"></div><div class="h-4 w-full animate-pulse rounded bg-muted"></div></div>
      </div>
    </div>
    <p v-if="error" class="text-xs text-destructive" role="alert">{{ error }}</p>
    <p class="flex items-start gap-2 rounded-md bg-muted/60 p-2.5 text-xs text-muted-foreground"><Icon name="ScrollText" :size="14" class="mt-px shrink-0" />{{ t('viewAs.dialog.audit') }}</p>
    <template #footer>
      <Button :disabled="!canStart" @click="start"><Icon :name="starting ? 'LoaderCircle' : V.mode === 'user' ? 'Eye' : 'ScanEye'" :size="14" :class="starting && 'animate-spin'" />{{ V.mode === 'user' ? t('viewAs.dialog.start') : t('viewAs.dialog.preview') }}</Button>
    </template>
  </AppDialog>
</template>
