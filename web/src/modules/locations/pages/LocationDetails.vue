<script setup lang="ts">
import { intl } from '@/app/i18n'
import { backend } from '@/app/backend'
import { locationsClient } from '@/modules/locations/pages/lib'
import { ApiSelect } from '@/components/app/api-select'
import { DraftBanner, DraftStatus, useFormDraft } from '@/components/app/drafts'
import { FilePicker, MediaThumb, useMediaStore } from '@/components/app/media'
import { RecordLink } from '@/components/app/record-link'
import { RichText } from '@/components/app/rich-text'
import { toast } from '@/components/app/toast'
import { Field } from '@/components/ui/field'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { ApiError } from '@/app/lib/api'
import { NotSavedYet, onAsked } from '@/app/lib/held'
import { orgPath } from '@/app/lib/menus'
import { sanitizeHtml } from '@/components/app/rich-text'
import { useOrgStore } from '@/app/stores/org'
import { useAuthStore } from '@/app/stores/auth'
import { collectExtraFields, modules } from '@/app/modules'
import { fieldsByPlace, hiddenFields } from '@/app/extensions'
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { locationsApi, locationTypeOptions, typeLabel, STATUS_ACTIVE, STATUS_INACTIVE, type LocationView, type TypeOption } from '@/modules/locations/pages/lib'

/*
 * Details tab (prototype LocationPage DETAILS): read cards (Identity, Contact, Address, Photo and directions,
 * Timeline) and the inline edit form, with drafts. The root keeps its type, parent and status.
 */
const props = defineProps<{ loc: LocationView; canEdit: boolean; editing: boolean }>()
const emit = defineEmits<{ 'update:editing': [value: boolean]; saved: [loc: LocationView] }>()
const { t, locale } = useI18n()
const orgs = useOrgStore()

const fmtDate = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : '–')
const toPath = (uuid: string) => orgPath(orgs.slug ?? '', `/locations/${uuid}`)

/* ---- edit form */
interface Form {
  name: string
  code: string
  type: string | number
  parent: string | number | null
  status: string
  phone: string
  email: string
  hours: string
  address: string
  /** the fields other modules add (a ward), by key */
  extra: Record<string, unknown>
  district: string
  lat: string
  lng: string
  photo: string
  notes: string
}
const D = reactive<Form>({ name: '', code: '', type: '', parent: null, status: STATUS_ACTIVE, phone: '', email: '', hours: '', address: '', extra: {}, district: '', lat: '', lng: '', photo: '', notes: '' })
/** fields other modules add to a location (a ward): each follows the field it names (`after`), else the street address. */
const auth = useAuthStore()
const declared = computed(() => collectExtraFields('Locations').filter((f) => !f.feature || auth.feature(f.feature)))
/* other modules hide the optional fields by key and place theirs after one of these (extendModule('Locations', { form })) */
const hidden = hiddenFields('Locations', modules)
const shows = (key: string) => !hidden.has(key)
const placed = computed(() => fieldsByPlace(declared.value, ['phone', 'email', 'opening_hours', 'address', 'district', 'position', 'photo', 'directions'], 'address', hidden))
const at = (key: string) => placed.value.get(key) ?? []
const record = computed(() => props.loc as unknown as Record<string, unknown>)
const errors = reactive<Record<string, string>>({})
const saving = ref(false)
const types = ref<TypeOption[]>([])
onMounted(async () => (types.value = await locationTypeOptions()))

const statusOptions = computed(() => [
  { value: STATUS_ACTIVE, label: t('locations.status.active') },
  { value: STATUS_INACTIVE, label: t('locations.status.inactive') },
])

const draft = useFormDraft({
  module: 'Locations',
  uuid: () => props.loc.uuid,
  title: () => t('locations.details.draftTitle', { name: props.loc.name }),
  getPayload: () => ({ ...D }),
  applyPayload: (p) => Object.assign(D, p),
})

/* ---- coordinates: both or neither, each in its range; Use my position fills both from this device, asked only when tapped */
const blank = (v: string) => v.trim() === ''
const coordinate = (v: string): number | null => (blank(v) ? null : Number(v.trim().replace(',', '.')))
const coordErrors = computed(() => {
  const e = { lat: '', lng: '' }
  if (blank(D.lat) && blank(D.lng)) return e
  const lat = coordinate(D.lat)
  const lng = coordinate(D.lng)
  if (lat === null) e.lat = t('locations.details.latMissing')
  else if (!Number.isFinite(lat) || Math.abs(lat) > 90) e.lat = t('locations.details.latRange')
  if (lng === null) e.lng = t('locations.details.lngMissing')
  else if (!Number.isFinite(lng) || Math.abs(lng) > 180) e.lng = t('locations.details.lngRange')
  return e
})
const position = reactive({ locating: false, note: '', failed: false })
function usePosition() {
  Object.assign(position, { note: '', failed: false })
  if (!('geolocation' in navigator)) return Object.assign(position, { note: t('locations.details.positionUnsupported'), failed: true })
  position.locating = true
  navigator.geolocation.getCurrentPosition(
    (p) => {
      Object.assign(D, { lat: p.coords.latitude.toFixed(6), lng: p.coords.longitude.toFixed(6) })
      Object.assign(position, { locating: false, note: t('locations.details.positionFilled', { m: Math.max(1, Math.round(p.coords.accuracy)) }) })
    },
    (err) => {
      const note = err.code === err.PERMISSION_DENIED ? 'positionBlocked' : err.code === err.TIMEOUT ? 'positionSlow' : 'positionNotFound'
      Object.assign(position, { locating: false, failed: true, note: t(`locations.details.${note}`) })
    },
    { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
  )
}

function fill() {
  const l = props.loc
  Object.assign(D, {
    name: l.name,
    code: l.code,
    type: l.location_type_id,
    parent: l.parent_id,
    status: String(l.status_id),
    phone: l.phone ?? '',
    email: l.email ?? '',
    hours: l.opening_hours ?? '',
    address: l.address ?? '',
    extra: Object.fromEntries(declared.value.map((f) => [f.key, record.value[f.key] ?? null])),
    district: l.district ?? '',
    lat: l.latitude === null || l.latitude === undefined ? '' : String(l.latitude),
    lng: l.longitude === null || l.longitude === undefined ? '' : String(l.longitude),
    photo: l.photo ?? '',
    notes: l.directions ?? '',
  })
  Object.keys(errors).forEach((k) => delete errors[k])
  Object.assign(position, { locating: false, note: '', failed: false })
}
watch(
  () => props.editing,
  (on) => {
    if (on) {
      fill()
      void nextTick(() => draft.arm())
    }
  },
  { immediate: true },
)

// sent for approval: the request holds the change, so the form closes
onAsked('Locations', () => props.loc.uuid, () => emit('update:editing', false))

async function cancel() {
  await draft.flush()
  emit('update:editing', false)
  if (draft.state.value !== 'idle') toast(t('locations.details.draftKept'), t('locations.details.draftKeptHelp'), 'History')
}

// closing a changed form (here: the record dialog, or leaving the page) keeps the work as a draft and says so.
onBeforeUnmount(() => {
  if (props.editing && draft.state.value !== 'idle') toast(t('locations.details.draftKept'), t('locations.details.draftKeptHelp'), 'History')
})

async function save() {
  Object.keys(errors).forEach((k) => delete errors[k])
  if (!D.name.trim() || !D.code.trim() || coordErrors.value.lat || coordErrors.value.lng || saving.value) return
  saving.value = true
  const l = props.loc
  const body: Record<string, unknown> = {
    name: D.name.trim(),
    code: D.code.trim(),
    location_type_id: l.is_root ? l.location_type_id : D.type,
    status_id: l.is_root ? l.status_id : Number(D.status),
  }
  // contact, address, photo and directions only where the backend keeps them.
  if (extras)
    Object.assign(body, {
      phone: D.phone || null,
      email: D.email || null,
      opening_hours: D.hours || null,
      address: D.address || null,
      district: D.district || null,
      latitude: coordinate(D.lat),
      longitude: coordinate(D.lng),
      photo: D.photo || null,
      directions: D.notes || null,
    })
  if (extras) for (const f of declared.value) body[f.key] = D.extra[f.key] || null
  if (!l.is_root) body.parent_id = D.parent
  try {
    await locationsClient().edit(l.uuid, body)
    const moved = !l.is_root && D.parent !== l.parent_id
    await draft.discardOnSuccess()
    const next = await locationsApi.view(l.uuid)
    toast(t('locations.details.saved'), moved ? t('locations.details.movedHelp', { parent: next.parent?.label ?? '', n: next.counts.descendants + 1 }) : t('locations.details.savedHelp'), 'MapPin')
    emit('saved', next)
  } catch (e) {
    if (e instanceof NotSavedYet) return
    if (e instanceof ApiError) {
      const map: Record<string, string> = { name: 'name', code: 'code', location_type_id: 'type', parent_id: 'parent', status_id: 'status', phone: 'phone', email: 'email', opening_hours: 'hours', address: 'address', district: 'district', latitude: 'lat', longitude: 'lng', photo: 'photo', directions: 'notes' }
      for (const [k, v] of Object.entries(e.errors ?? {})) errors[map[k] ?? k] = Array.isArray(v) ? String(v[0]) : String(v)
      if (!Object.keys(errors).length) errors.form = e.message
    } else errors.form = t('locations.toast.failed')
  } finally {
    saving.value = false
  }
}

/* ---- read view */
const media = useMediaStore()
watch(
  () => props.loc.photo,
  (id) => id && media.load(id),
  { immediate: true },
)
const photo = computed(() => {
  const e = props.loc.photo ? media.items[props.loc.photo] : undefined
  return e && e.state === 'ok' ? e.item : null
})
/** contact, address, photo and directions (a backend may keep only the identity). */
const extras = backend().capabilities.locationExtras
const hasCoords = computed(() => props.loc.latitude !== null && props.loc.longitude !== null && props.loc.latitude !== undefined)
const directions = computed(() => sanitizeHtml(props.loc.directions ?? ''))
const parentOptions = computed(() => (props.loc.parent ? [{ value: props.loc.parent.id, label: props.loc.parent.label, sub: t('locations.details.currentParent') }] : []))
const label = 'text-sm font-medium'
</script>

<template>
  <div v-if="!editing" class="grid grid-cols-1 gap-3 lg:grid-cols-2 [&>*]:min-w-0">
    <Card class="kpi">
      <div class="p-4">
        <div class="flex items-center justify-between">
          <h3 class="text-sm font-semibold">{{ t('locations.details.identity') }}</h3>
          <Button v-if="canEdit" variant="ghost" size="sm" class="-mr-2 h-7" @click="emit('update:editing', true)"><Icon name="Pencil" :size="13" />{{ t('locations.actions.edit') }}</Button>
        </div>
        <dl class="mt-2 grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-2.5 text-sm">
          <dt class="text-muted-foreground">{{ t('locations.fields.name') }}</dt><dd class="font-medium">{{ loc.name }}</dd>
          <dt class="text-muted-foreground">{{ t('locations.fields.code') }}</dt><dd class="font-mono text-xs leading-5">{{ loc.code }}</dd>
          <dt class="text-muted-foreground">{{ t('locations.fields.type') }}</dt><dd>{{ typeLabel(loc.location_type?.code, loc.location_type?.label) }}</dd>
          <dt class="text-muted-foreground">{{ t('locations.fields.parent') }}</dt>
          <dd><RecordLink v-if="loc.parent" module="Locations" :value="loc.parent" :to="toPath(loc.parent.uuid ?? String(loc.parent.id))" /><span v-else class="text-muted-foreground">{{ t('locations.details.topLevel') }}</span></dd>
          <dt class="text-muted-foreground">{{ t('locations.fields.status') }}</dt><dd>{{ t(`locations.status.${loc.status?.key ?? 'active'}`) }}</dd>
        </dl>
      </div>
    </Card>
    <Card v-if="extras" class="kpi" style="animation-delay: 60ms">
      <div class="p-4">
        <h3 class="text-sm font-semibold">{{ t('locations.details.contact') }}</h3>
        <dl class="mt-2 grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-2.5 text-sm">
          <dt class="text-muted-foreground">{{ t('locations.fields.phone') }}</dt><dd class="tnum">{{ loc.phone || '–' }}</dd>
          <dt class="text-muted-foreground">{{ t('locations.fields.email') }}</dt><dd class="truncate">{{ loc.email || '–' }}</dd>
          <dt class="text-muted-foreground">{{ t('locations.fields.opening_hours') }}</dt><dd>{{ loc.opening_hours || '–' }}</dd>
        </dl>
      </div>
    </Card>
    <Card v-if="extras" class="kpi lg:col-span-2" style="animation-delay: 120ms">
      <div class="p-4">
        <h3 class="text-sm font-semibold">{{ t('locations.details.address') }}</h3>
        <div class="mt-2 grid gap-4 md:grid-cols-[minmax(0,1fr)_16rem]">
          <dl class="grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-2.5 text-sm">
            <dt class="text-muted-foreground">{{ t('locations.fields.street') }}</dt><dd>{{ loc.address || '–' }}</dd>
            <template v-for="f in declared" :key="f.key"><dt class="text-muted-foreground">{{ t(f.label) }}</dt><dd>{{ f.view(record) || '–' }}</dd></template>
            <dt class="text-muted-foreground">{{ t('locations.fields.district') }}</dt><dd>{{ loc.district || '–' }}</dd>
            <dt class="text-muted-foreground">{{ t('locations.fields.region') }}</dt><dd>{{ loc.region || '–' }}</dd>
            <dt class="text-muted-foreground">{{ t('locations.fields.country') }}</dt><dd>{{ loc.country?.label || '–' }}</dd>
          </dl>
          <div class="relative grid min-h-[8rem] place-items-center overflow-hidden rounded-lg border bg-muted/40" style="background-image: radial-gradient(hsl(var(--border)) 1px, transparent 1px); background-size: 14px 14px">
            <div v-if="hasCoords" class="grid place-items-center text-center">
              <span class="grid h-9 w-9 place-items-center rounded-full bg-primary text-primary-foreground shadow-lg"><Icon name="MapPin" :size="16" /></span>
              <p class="mt-2 font-mono text-[11px] text-muted-foreground">{{ Number(loc.latitude).toFixed(4) }}, {{ Number(loc.longitude).toFixed(4) }}</p>
            </div>
            <p v-else class="text-xs text-muted-foreground">{{ t('locations.details.noCoords') }}</p>
          </div>
        </div>
      </div>
    </Card>
    <Card v-if="extras" class="kpi" style="animation-delay: 160ms">
      <div class="p-4">
        <h3 class="text-sm font-semibold">{{ t('locations.details.photoDirections') }}</h3>
        <div class="mt-2 grid gap-4 sm:grid-cols-[10rem_minmax(0,1fr)]">
          <MediaThumb v-if="photo" :m="photo" />
          <div v-else class="grid aspect-[4/3] place-items-center rounded-lg border border-dashed text-xs text-muted-foreground">{{ t('locations.details.noPhoto') }}</div>
          <!-- eslint-disable-next-line vue/no-v-html -- sanitized by sanitizeHtml (the RichText allowlist) -->
          <div v-if="directions" class="rt-body text-sm" v-html="directions"></div>
          <p v-else class="text-sm text-muted-foreground">{{ t('locations.details.noDirections') }}</p>
        </div>
      </div>
    </Card>
    <Card class="kpi" style="animation-delay: 200ms">
      <div class="p-4">
        <h3 class="text-sm font-semibold">{{ t('locations.details.timeline') }}</h3>
        <dl class="mt-2 grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-2.5 text-sm">
          <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="CalendarPlus" :size="13" />{{ t('locations.details.created') }}</dt><dd>{{ fmtDate(loc.created_at) }}</dd>
          <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="UserPlus" :size="13" />{{ t('locations.details.createdBy') }}</dt><dd>{{ loc.created_by?.name || '–' }}</dd>
          <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="Clock" :size="13" />{{ t('locations.details.updated') }}</dt><dd>{{ fmtDate(loc.updated_at) }}</dd>
          <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="UserPen" :size="13" />{{ t('locations.details.updatedBy') }}</dt><dd>{{ loc.updated_by?.name || '–' }}</dd>
          <dt class="flex items-center gap-1.5 text-muted-foreground"><Icon name="Hash" :size="13" />UUID</dt><dd class="truncate font-mono text-xs leading-5" :title="loc.uuid">{{ loc.uuid }}</dd>
        </dl>
      </div>
    </Card>
  </div>

  <Card v-else class="kpi">
    <form class="grid grid-cols-[minmax(0,1fr)] gap-4 p-4 sm:p-5" @submit.prevent="save">
      <DraftBanner :draft="draft" />
      <div class="flex items-center justify-between">
        <h3 class="font-semibold">{{ t('locations.details.editTitle') }}</h3>
        <Badge variant="outline">{{ D.code }}</Badge>
      </div>
      <div class="grid gap-3 sm:grid-cols-2 [&>*]:min-w-0">
        <Field id="ld-n" :label="t('locations.fields.name')" required :error="errors.name"><Input v-model="D.name" /></Field>
        <Field id="ld-c" :label="t('locations.fields.code')" required :error="errors.code"><Input v-model="D.code" class="font-mono" /></Field>
        <Field v-if="!loc.is_root" :label="t('locations.fields.type')" :error="errors.type"><Select v-model="D.type" :aria-label="t('locations.fields.type')" :options="types" /></Field>
        <ApiSelect v-if="!loc.is_root" v-model="D.parent as string" module="locations" :exclude="loc.subtree_ids" :selected-options="parentOptions" :label="t('locations.fields.parent')" required :help="t('locations.details.parentHelp')" :error="errors.parent" />
        <div v-if="!loc.is_root" class="grid gap-1.5"><span :class="label">{{ t('locations.fields.status') }}</span><Select v-model="D.status" :aria-label="t('locations.fields.status')" :options="statusOptions" /></div>
        <template v-if="extras">
          <Field v-if="shows('phone')" id="ld-p" :label="t('locations.fields.phone')" :error="errors.phone"><Input v-model="D.phone" type="tel" /></Field>
          <component :is="f.component" v-for="f in at('phone')" :key="f.key" v-model="D.extra[f.key]" :record="loc" :error="errors[f.key]" />
          <Field v-if="shows('email')" id="ld-e" :label="t('locations.fields.email')" :error="errors.email"><Input v-model="D.email" type="email" /></Field>
          <component :is="f.component" v-for="f in at('email')" :key="f.key" v-model="D.extra[f.key]" :record="loc" :error="errors[f.key]" />
          <Field v-if="shows('opening_hours')" id="ld-h" class="sm:col-span-2" :label="t('locations.fields.opening_hours')" :error="errors.hours"><Input v-model="D.hours" /></Field>
          <component :is="f.component" v-for="f in at('opening_hours')" :key="f.key" v-model="D.extra[f.key]" :record="loc" :error="errors[f.key]" />
          <Field v-if="shows('address')" id="ld-a" class="sm:col-span-2" :label="t('locations.fields.street')" :error="errors.address"><Input v-model="D.address" /></Field>
          <component :is="f.component" v-for="f in at('address')" :key="f.key" v-model="D.extra[f.key]" :record="loc" :error="errors[f.key]" />
          <Field v-if="shows('district')" id="ld-d" :label="t('locations.fields.district')" :error="errors.district"><Input v-model="D.district" /></Field>
          <component :is="f.component" v-for="f in at('district')" :key="f.key" v-model="D.extra[f.key]" :record="loc" :error="errors[f.key]" />
          <template v-if="shows('position')">
            <Field id="ld-lat" :label="t('locations.fields.latitude')" :error="coordErrors.lat || errors.lat"><Input v-model="D.lat" inputmode="decimal" placeholder="-6.816300" class="font-mono" /></Field>
            <Field id="ld-lng" :label="t('locations.fields.longitude')" :error="coordErrors.lng || errors.lng"><Input v-model="D.lng" inputmode="decimal" placeholder="39.289600" class="font-mono" /></Field>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 sm:col-span-2" data-testid="use-position">
              <Button type="button" variant="outline" size="sm" :disabled="position.locating" @click="usePosition"><Icon :name="position.locating ? 'LoaderCircle' : 'LocateFixed'" :size="14" :class="position.locating && 'animate-spin'" />{{ position.locating ? t('locations.details.finding') : t('locations.details.usePosition') }}</Button>
              <p class="text-xs" :class="position.failed ? 'text-destructive' : 'text-muted-foreground'" role="status">{{ position.note || t('locations.details.positionHelp') }}</p>
            </div>
          </template>
          <component :is="f.component" v-for="f in at('position')" :key="f.key" v-model="D.extra[f.key]" :record="loc" :error="errors[f.key]" />
          <Field v-if="shows('photo')" class="sm:col-span-2" :error="errors.photo"><FilePicker v-model="D.photo" accept="image" :max-size="5" :label="t('locations.fields.photo')" :help="t('locations.details.photoHelp')" /></Field>
          <component :is="f.component" v-for="f in at('photo')" :key="f.key" v-model="D.extra[f.key]" :record="loc" :error="errors[f.key]" />
          <Field v-if="shows('directions')" class="sm:col-span-2" :error="errors.notes"><RichText v-model="D.notes" :label="t('locations.fields.directions')" :max="600" :placeholder="t('locations.details.directionsPlaceholder')" /></Field>
          <component :is="f.component" v-for="f in at('directions')" :key="f.key" v-model="D.extra[f.key]" :record="loc" :error="errors[f.key]" />
        </template>
      </div>
      <p v-if="errors.form" class="text-xs text-destructive">{{ errors.form }}</p>
      <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end">
        <DraftStatus :draft="draft" />
        <Button type="button" variant="outline" @click="cancel">{{ t('common.cancel') }}</Button>
        <Button type="submit" :disabled="!D.name.trim() || !D.code.trim() || !!coordErrors.lat || !!coordErrors.lng || saving"><Icon :name="saving ? 'LoaderCircle' : 'Check'" :size="14" :class="saving && 'animate-spin'" />{{ auth.waits('Locations.edit') ? t('forms.requestSave') : t('locations.details.saveChanges') }}</Button>
      </div>
    </form>
  </Card>
</template>
