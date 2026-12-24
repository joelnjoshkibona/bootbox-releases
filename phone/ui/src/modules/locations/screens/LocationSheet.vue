<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { ApiError } from '@/app/lib/api'
import { NotSavedYet } from '@/app/lib/held'
import { INPUT } from '@/app/lib/systemInput'
import { useWaits } from '@/app/lib/useWaits'
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import Btn from '@/components/ui/Btn.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import { Icon } from '@/components/ui/icon'
import Label from '@/components/ui/Label.vue'
import OptionPick from '@/components/ui/OptionPick.vue'
import Seg from '@/components/ui/Seg.vue'
import Sheet from '@/components/ui/Sheet.vue'
import { STATUS_ACTIVE, STATUS_INACTIVE, blankForm, bodyOf, changes, formOf, inTreeOrder, insideOptions, locationsApi, missing, typeName, type LocationForm, type LocationView, type TreeRow, type TypeOption } from './locations'

/*
 * The location form in a sheet (prototype LocationSheets), one for New and Edit, with the website's fields a user changes
 * on the spot: name, code, type, where it sits (inside), status, phone and address. It is checked before it is saved or
 * asked for. While saving waits for approval the button says "Request to create" or "Request to save" and the sheet says
 * so; the server's question ("This needs approval") opens over it and, once sent, the sheet closes and nothing changed.
 * The top of the tree is the organization: it keeps its type and status and sits inside nothing.
 */
const props = defineProps<{ open: boolean; location: LocationView | null; tree: TreeRow[]; types: TypeOption[] }>()
const emit = defineEmits<{ close: []; created: [uuid: string]; saved: [] }>()
const { t, te } = useI18n()

const F = reactive<LocationForm>(blankForm())
const tried = ref(false)
const busy = ref(false)
const errors = reactive<Record<string, string>>({})
const isNew = computed(() => !props.location)
const root = computed(() => !!props.location?.is_root)
const waits = useWaits('Locations', () => !isNew.value)
const top = computed(() => props.tree.find((r) => r.is_root) ?? props.tree[0] ?? null)

watch(
  () => props.open,
  (open) => {
    if (!open) return
    Object.assign(F, props.location ? formOf(props.location) : blankForm(top.value?.id ?? null))
    if (!F.type) F.type = (props.types.find((x) => x.code === 'BR' || x.name.toUpperCase() === 'BRANCH') ?? props.types[0])?.id ?? null
    tried.value = false
    Object.keys(errors).forEach((k) => delete errors[k])
  },
  { immediate: true },
)
// the types may come after the sheet opened
watch(() => props.types, (list) => props.open && !F.type && (F.type = list[0]?.id ?? null))

const lacks = computed(() => missing(F, root.value))
const typeOptions = computed(() => props.types.map((x) => ({ value: x.id, label: typeName(x.name, te, t) })))
const insideChoices = computed(() => inTreeOrder(insideOptions(props.tree, props.location)).map((p) => ({ value: p.row.id, label: p.row.name })))
const statusTabs = computed(() => [
  { id: String(STATUS_ACTIVE), label: t('locations.status.active') },
  { id: String(STATUS_INACTIVE), label: t('locations.status.inactive') },
])
const error = (k: 'name' | 'code' | 'type' | 'parent') => errors[k] || (tried.value && lacks.value[k] ? t(`locations.errors.${k}`) : '')

const FIELD_OF: Record<string, string> = { location_type_id: 'type', parent_id: 'parent', status_id: 'status' }
async function save() {
  tried.value = true
  Object.keys(errors).forEach((k) => delete errors[k])
  if (busy.value || Object.keys(lacks.value).length) return
  const l = props.location
  if (l && !changes(F, l)) return emit('close')
  busy.value = true
  try {
    const body = bodyOf(F, l)
    if (l) {
      await locationsApi.edit(l.uuid, body)
      toast(t('locations.saved'), t('locations.savedBody', { name: F.name.trim() }), 'MapPin')
      emit('saved')
    } else {
      const made = await locationsApi.create(body)
      toast(t('locations.created'), t('locations.createdBody', { name: F.name.trim() }), 'MapPin')
      emit('created', made.uuid)
    }
    emit('close')
  } catch (e) {
    if (e instanceof NotSavedYet) return // asked for, or the question was closed: nothing changed
    if (e instanceof ApiError && e.errors && Object.keys(e.errors).length) {
      for (const [k, v] of Object.entries(e.errors)) errors[FIELD_OF[k] ?? k] = String(Array.isArray(v) ? v[0] : v)
      if (!['name', 'code', 'type', 'parent', 'status', 'phone', 'address'].some((k) => errors[k])) errors.form = e.message
    } else errors.form = e instanceof ApiError ? e.message : t('locations.failed')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Sheet :open="open" :title="isNew ? t('locations.new') : t('locations.editTitle', { name: location?.name ?? '' })" :sub="isNew ? undefined : location?.code" tall @close="emit('close')">
    <div class="grid gap-3 px-4 pb-4" data-testid="location-form">
      <p v-if="waits.save" class="flex items-start gap-2 rounded-xl border border-warning/40 bg-warning/10 px-3.5 py-2.5 text-sm" data-testid="location-waits">
        <Icon name="Hourglass" :size="16" class="mt-0.5 shrink-0 text-warning" /><span>{{ isNew ? t('locations.waitsCreate') : t('locations.waitsSave') }}</span>
      </p>
      <div>
        <Label>{{ t('locations.fields.name') }}</Label>
        <input v-model="F.name" :class="INPUT" :aria-label="t('locations.fields.name')" data-testid="location-name" />
        <ErrorLine :show="!!error('name')">{{ error('name') }}</ErrorLine>
      </div>
      <div>
        <Label>{{ t('locations.fields.code') }}</Label>
        <input v-model="F.code" :class="[INPUT, 'font-mono uppercase']" autocapitalize="characters" autocomplete="off" :aria-label="t('locations.fields.code')" data-testid="location-code" />
        <p class="mt-1 text-xs text-muted-foreground">{{ t('locations.codeHint') }}</p>
        <ErrorLine :show="!!error('code')">{{ error('code') }}</ErrorLine>
      </div>
      <template v-if="!root">
        <div>
          <Label>{{ t('locations.fields.type') }}</Label>
          <OptionPick v-model="F.type as number | null" :options="typeOptions" :label="t('locations.fields.type')" testid="location-type" />
          <ErrorLine :show="!!error('type')">{{ error('type') }}</ErrorLine>
        </div>
        <div>
          <Label>{{ t('locations.fields.inside') }}</Label>
          <OptionPick v-model="F.parent as number | null" :options="insideChoices" :label="t('locations.fields.inside')" testid="location-inside" />
          <ErrorLine :show="!!error('parent')">{{ error('parent') }}</ErrorLine>
        </div>
        <div v-if="!isNew">
          <Label>{{ t('locations.fields.status') }}</Label>
          <Seg :model-value="String(F.status)" :tabs="statusTabs" @update:model-value="F.status = Number($event)" />
          <ErrorLine :show="!!errors.status">{{ errors.status }}</ErrorLine>
        </div>
      </template>
      <div>
        <Label>{{ t('locations.fields.phone') }}</Label>
        <input v-model="F.phone" type="tel" inputmode="tel" :class="INPUT" :placeholder="t('locations.notSet')" :aria-label="t('locations.fields.phone')" />
        <ErrorLine :show="!!errors.phone">{{ errors.phone }}</ErrorLine>
      </div>
      <div>
        <Label>{{ t('locations.fields.address') }}</Label>
        <input v-model="F.address" :class="INPUT" :placeholder="t('locations.notSet')" :aria-label="t('locations.fields.address')" />
        <ErrorLine :show="!!errors.address">{{ errors.address }}</ErrorLine>
      </div>
      <ErrorLine :show="!!errors.form">{{ errors.form }}</ErrorLine>
    </div>
    <template #footer>
      <Btn full :disabled="busy" data-testid="location-save" @click="save">{{ waits.save ?? (isNew ? t('locations.create') : t('phone.common.save')) }}</Btn>
    </template>
  </Sheet>
</template>
