<script setup lang="ts">
import { locationsClient } from '@/modules/locations/pages/lib'
import { Avatar } from '@/components/app/avatar'
import { toast } from '@/components/app/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Icon } from '@/components/ui/icon'
import { Sheet } from '@/components/ui/sheet'
import { Switch } from '@/components/ui/switch'
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { UsersResponse, UserRow, PreviewRow } from '@/modules/locations/pages/lib'

/*
 * Assignment editor (prototype AssignSheet): custom roles, the primary flag and per-permission
 * Inherit / Grant / Deny with the live effective result and its source, asked from the preview endpoint as the draft
 * changes (nothing is saved until Save). Without Users.manageRoles it is a read-only "See permissions".
 */
const props = defineProps<{ open?: boolean; row: UserRow | null; locationName: string; roles: UsersResponse['roles']; canEdit: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()
const { t } = useI18n()
const auth = useAuthStore()

const canOverrides = computed(() => props.canEdit && auth.can('Users.managePermissions'))
const E = reactive<{ roles: string[]; primary: boolean; ov: Record<string, 'grant' | 'deny'> }>({ roles: [], primary: false, ov: {} })
const preview = ref<PreviewRow[]>([])
const previewing = ref(false)
const saving = ref(false)
const error = ref('')
let timer: ReturnType<typeof setTimeout> | undefined
let ctrl: AbortController | null = null

const draftBody = () => ({
  roles: E.roles,
  granted_permissions: Object.keys(E.ov).filter((k) => E.ov[k] === 'grant'),
  denied_permissions: Object.keys(E.ov).filter((k) => E.ov[k] === 'deny'),
})

async function ask(now = false) {
  clearTimeout(timer)
  if (!props.row?.uuid) return
  const run = async () => {
    ctrl?.abort()
    const c = (ctrl = new AbortController())
    previewing.value = true
    try {
      const res = await locationsClient().previewAssignment(props.row!.uuid!, draftBody(), c.signal)
      if (!c.signal.aborted) preview.value = res
    } catch {
      // The list keeps what it had; Save still validates on the server.
    } finally {
      if (ctrl === c) previewing.value = false
    }
  }
  if (now) await run()
  else timer = setTimeout(run, 250)
}
onBeforeUnmount(() => {
  clearTimeout(timer)
  ctrl?.abort()
})

watch(
  () => [props.open, props.row?.uuid] as const,
  ([open]) => {
    if (!open || !props.row) return
    const r = props.row
    E.roles = r.roles_here.map((x) => x.uuid)
    E.primary = r.is_primary
    E.ov = {}
    r.granted.forEach((p) => (E.ov[p] = 'grant'))
    r.denied.forEach((p) => (E.ov[p] = 'deny'))
    error.value = ''
    void ask(true)
  },
  { immediate: true },
)

const modules = computed(() => {
  const out = new Map<string, PreviewRow[]>()
  preview.value.forEach((p) => out.set(p.module, [...(out.get(p.module) ?? []), p]))
  return [...out.entries()]
})
const changed = computed(() => Object.keys(E.ov).length)
const setOv = (p: string, v: 'inherit' | 'grant' | 'deny') => {
  if (!canOverrides.value) return
  if (v === 'inherit') delete E.ov[p]
  else E.ov[p] = v
  void ask()
}
const toggleRole = (uuid: string) => {
  if (!props.canEdit) return
  E.roles = E.roles.includes(uuid) ? E.roles.filter((x) => x !== uuid) : [...E.roles, uuid]
  void ask()
}

async function save() {
  if (!props.row?.uuid || saving.value) return
  saving.value = true
  error.value = ''
  const body: Record<string, unknown> = { roles: E.roles, is_primary: E.primary }
  if (canOverrides.value) Object.assign(body, { granted_permissions: draftBody().granted_permissions, denied_permissions: draftBody().denied_permissions })
  try {
    await locationsClient().updateAssignment(props.row.uuid!, body)
    toast(t('locations.assign.saved'), t('locations.assign.savedHelp', { name: props.row.user.name, loc: props.locationName }), 'ShieldCheck')
    emit('saved')
    emit('update:open', false)
  } catch (e) {
    error.value = e instanceof ApiError ? (Object.values(e.errors ?? {})[0] as string[] | undefined)?.[0] ?? e.message : t('locations.toast.failed')
  } finally {
    saving.value = false
  }
}

const OPTS = ['inherit', 'grant', 'deny'] as const
</script>

<template>
  <Sheet :open="open" :title="canEdit ? t('locations.assign.sheetTitle') : t('locations.assign.seeTitle')" @update:open="emit('update:open', $event)">
    <template v-if="row">
      <div class="border-b p-4 pr-12">
        <div class="flex items-center gap-3">
          <Avatar :name="row.user.name" size="lg" />
          <div class="min-w-0">
            <h2 class="truncate font-semibold">{{ row.user.name }}</h2>
            <p class="truncate text-xs text-muted-foreground">{{ t('locations.assign.at', { loc: locationName }) }} · {{ t('locations.assign.mainRole', { role: row.main_role?.name ?? '' }) }}</p>
          </div>
        </div>
      </div>
      <div class="flex-1 overflow-y-auto overscroll-contain p-4">
        <div class="grid gap-5">
          <section class="grid gap-2">
            <div>
              <h3 class="text-sm font-semibold">{{ t('locations.assign.rolesHere') }}</h3>
              <p class="text-xs text-muted-foreground">{{ t('locations.assign.rolesHelp', { loc: locationName }) }}</p>
            </div>
            <div class="grid gap-1.5">
              <label v-for="r in roles" :key="r.uuid" :class="['flex items-start gap-3 rounded-lg border p-2.5', canEdit ? 'cursor-pointer hover:bg-muted/40' : '', E.roles.includes(r.uuid) ? 'border-primary/50 bg-primary/5' : '']">
                <Checkbox class="mt-0.5" :model-value="E.roles.includes(r.uuid)" :disabled="!canEdit" @update:model-value="toggleRole(r.uuid)" />
                <span class="min-w-0"><span class="block text-sm font-medium">{{ r.name }}</span><span class="block text-xs text-muted-foreground">{{ r.description }} {{ t('locations.assign.permCount', { n: r.permissions_count }) }}</span></span>
              </label>
            </div>
          </section>
          <section class="flex items-start justify-between gap-4 rounded-lg border p-3">
            <div><p class="text-sm font-medium">{{ t('locations.assign.primary') }}</p><p class="text-xs text-muted-foreground">{{ t('locations.assign.primaryHelp') }}</p></div>
            <Switch v-model="E.primary" :disabled="!canEdit || row.is_primary" />
          </section>
          <section class="grid gap-2">
            <div class="flex items-end justify-between gap-2">
              <div><h3 class="text-sm font-semibold">{{ t('locations.assign.overrides') }}</h3><p class="text-xs text-muted-foreground">{{ t('locations.assign.overridesHelp') }}</p></div>
              <Badge v-if="changed" variant="warning">{{ t('locations.assign.nSet', { n: changed }) }}</Badge>
            </div>
            <p v-if="canEdit && !canOverrides" class="rounded-md bg-muted/60 p-2.5 text-xs text-muted-foreground">{{ t('locations.assign.noManagePermissions') }}</p>
            <div :class="['grid gap-2 transition-opacity', previewing && 'opacity-70']">
              <div v-for="[mod, list] in modules" :key="mod" class="overflow-hidden rounded-lg border">
                <p class="bg-muted/50 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ mod }}</p>
                <div v-for="p in list" :key="p.name" class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-t px-3 py-2">
                  <div class="min-w-0 flex-1">
                    <p class="flex items-center gap-1.5 text-sm">
                      <Icon :name="p.denied_here && !p.allowed ? 'CircleMinus' : p.allowed ? 'CircleCheck' : 'Circle'" :size="14" :class="p.denied_here && !p.allowed ? 'text-destructive' : p.allowed ? 'text-c1' : 'text-muted-foreground/50'" />{{ p.label }}
                    </p>
                    <p class="truncate pl-5 text-[11px] text-muted-foreground">
                      <span class="font-mono">{{ p.name }}</span>
                      <template v-if="p.denied_here"> · {{ t('locations.assign.deniedHere') }}</template>
                      <template v-else-if="p.source_text.length"> · {{ p.source_text[0] }}<template v-if="p.source_text.length > 1"> +{{ p.source_text.length - 1 }}</template></template>
                    </p>
                  </div>
                  <div class="inline-flex shrink-0 rounded-md border bg-muted/40 p-0.5" role="radiogroup" :aria-label="t('locations.assign.overrideFor', { label: p.label })">
                    <button v-for="o in OPTS" :key="o" type="button" role="radio" :aria-checked="(E.ov[p.name] ?? 'inherit') === o" :disabled="!canOverrides" :class="['h-6 rounded px-2 text-[11px] font-medium', (E.ov[p.name] ?? 'inherit') === o ? (o === 'deny' ? 'bg-destructive text-destructive-foreground shadow' : o === 'grant' ? 'bg-primary text-primary-foreground shadow' : 'bg-background shadow') : 'text-muted-foreground hover:text-foreground']" @click="setOv(p.name, o)">{{ t(`locations.assign.${o}`) }}</button>
                  </div>
                </div>
              </div>
            </div>
          </section>
        </div>
      </div>
      <div class="flex flex-col-reverse gap-2 border-t p-4 sm:flex-row sm:items-center sm:justify-end">
        <p v-if="error" class="text-xs text-destructive sm:mr-auto">{{ error }}</p>
        <Button variant="outline" @click="emit('update:open', false)">{{ canEdit ? t('common.cancel') : t('common.close') }}</Button>
        <Button v-if="canEdit" :disabled="saving" @click="save"><Icon :name="saving ? 'LoaderCircle' : 'Check'" :size="14" :class="saving && 'animate-spin'" />{{ t('locations.assign.save') }}</Button>
      </div>
    </template>
  </Sheet>
</template>
