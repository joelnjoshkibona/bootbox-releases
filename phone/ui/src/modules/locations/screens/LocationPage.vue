<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { ApiError } from '@/app/lib/api'
import { ask } from '@/app/lib/confirm'
import { back, go, hasPage, orgPath } from '@/app/lib/nav'
import { removeOrAsk } from '@/app/lib/removeOrAsk'
import { useMe } from '@/app/lib/session'
import { useWaits } from '@/app/lib/useWaits'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import Av from '@/components/ui/Av.vue'
import Btn from '@/components/ui/Btn.vue'
import Card from '@/components/ui/Card.vue'
import Empty from '@/components/ui/Empty.vue'
import FooterBar from '@/components/ui/FooterBar.vue'
import Header from '@/components/ui/Header.vue'
import { Icon } from '@/components/ui/icon'
import Pill from '@/components/ui/Pill.vue'
import RecordTop, { type TopAction, type TopFact } from '@/components/ui/RecordTop.vue'
import Row from '@/components/ui/Row.vue'
import LocationSheet from './LocationSheet.vue'
import { avatarOf, deleteVerdict, locationsApi, typeIcon, typeName, type LocationUser, type LocationView, type TreeRow, type TypeOption } from './locations'

/*
 * A location's page (prototype LocationPage): the record card (name, type and code, Active or Inactive, its users and
 * where it sits), Details, the users assigned here and the locations inside it, then Edit (the location form in a sheet)
 * and Delete at the foot. Delete asks the server first and is refused with its reasons while something depends on it
 * (locations inside it); while deleting waits for approval it says "Request to delete" and asks for it. The top of the
 * tree is the organization and is not deleted.
 */
const { t, te } = useI18n()
const { can } = useMe()
const route = useRoute()
const uuid = computed(() => String(route.params.uuid ?? ''))

const loc = ref<LocationView | null>(null)
const users = ref<LocationUser[]>([])
const failed = ref(false)
const notFound = ref(false)
const tree = ref<TreeRow[]>([])
const types = ref<TypeOption[]>([])
const editing = ref(false)
const deleting = ref(false)
const waits = useWaits('Locations', () => true)

async function load() {
  failed.value = false
  notFound.value = false
  try {
    loc.value = await locationsApi.view(uuid.value)
    users.value = await locationsApi.users(uuid.value).catch(() => [])
  } catch (e) {
    if (e instanceof ApiError && (e.status === 403 || e.status === 404)) notFound.value = true
    else failed.value = true
  }
}
watch(uuid, (u) => {
  loc.value = null
  if (u) void load()
}, { immediate: true })

const typeWords = computed(() => typeName(loc.value?.location_type?.label, te, t) || '')
const active = computed(() => loc.value?.status?.key !== 'inactive')
const facts = computed<TopFact[]>(() => {
  const l = loc.value
  if (!l) return []
  return [
    { icon: 'Users', text: t('locations.usersCount', { n: l.counts.users_here }, l.counts.users_here) },
    l.parent ? { icon: 'GitBranch', text: t('locations.inName', { name: l.parent.label }) } : { icon: 'Network', text: t('locations.insideCount', { n: l.counts.children }) },
  ]
})
const actions = computed<TopAction[]>(() => (loc.value?.phone ? [{ key: 'call', icon: 'Phone', label: t('locations.call'), run: () => void window.open(`tel:${loc.value!.phone!.replace(/\s+/g, '')}`, '_self') }] : []))
const canEdit = computed(() => can('Locations.edit'))
const canDelete = computed(() => can('Locations.delete') && !!loc.value && !loc.value.is_root)
const openUser = (u: LocationUser) => hasPage(`/users/${u.user.uuid}`) && go(`/users/${u.user.uuid}`)

async function edit() {
  editing.value = true
  const [rows, kinds] = await Promise.all([tree.value.length ? tree.value : locationsApi.tree().catch(() => []), types.value.length ? types.value : locationsApi.types().catch(() => [])])
  tree.value = rows
  types.value = kinds
}

async function remove() {
  const l = loc.value
  if (!l || deleting.value) return
  deleting.value = true
  try {
    const verdict = deleteVerdict(await locationsApi.deleteCheck(l.uuid))
    if (verdict.blocked.length) {
      await ask({ title: t('locations.cantDelete', { name: l.name }), text: verdict.blocked.join(' '), action: t('phone.common.done'), cancel: false })
      return
    }
    // while it waits for approval nothing is deleted now, so there is nothing to confirm: the approval's own question asks
    if (!waits.remove) {
      const yes = await ask({ title: t('locations.deleteTitle', { name: l.name }), text: [...verdict.goes, t('locations.deleteText')].join(' '), action: t('locations.delete'), tone: 'destructive', cancel: t('phone.common.keepIt') })
      if (!yes) return
    }
    deleting.value = false // a delete that waits never comes back: the page stays as it is
    await removeOrAsk('Locations', l.uuid, () => locationsApi.remove(l.uuid))
    toast(t('locations.deleted'), t('locations.deletedBody', { name: l.name }), 'Trash2')
    const parent = l.parent?.uuid
    back(orgPath(parent ? `/locations/${parent}` : '/locations'))
  } catch (e) {
    await ask({ title: t('locations.cantDelete', { name: l.name }), text: e instanceof ApiError ? e.message : t('locations.failed'), action: t('phone.common.done'), cancel: false })
  } finally {
    deleting.value = false
  }
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col" data-testid="location-page">
    <Header :title="loc?.name ?? '…'" pushed hide-search :parent="orgPath('/locations')" />
    <div v-if="notFound" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="MapPinOff" :title="t('locations.notFound')" :text="t('phone.common.notFoundText')" /></div>
    <div v-else-if="failed && !loc" class="scroll min-h-0 flex-1 overflow-y-auto p-3">
      <div class="flex items-center justify-between rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive" role="alert"><span>{{ t('phone.common.loadFailed') }}</span><button type="button" class="press h-8 px-2 font-semibold underline" @click="load">{{ t('phone.common.retry') }}</button></div>
    </div>
    <div v-else-if="!loc" class="scroll min-h-0 flex-1 overflow-y-auto"><div class="space-y-3 p-3"><div class="skel h-24 rounded-xl"></div><div class="skel h-40 rounded-xl"></div></div></div>
    <template v-else>
      <div class="scroll min-h-0 flex-1 overflow-y-auto">
        <div class="space-y-3 p-3 pb-6">
          <RecordTop :title="loc.name" :icon="typeIcon(loc.location_type?.label, loc.location_type?.code)" :sub="[typeWords, loc.code].filter(Boolean).join(' · ')" :facts="facts" :actions="actions">
            <template #status><Pill :tone="active ? 'success' : 'muted'" dot data-testid="location-status">{{ active ? t('locations.status.active') : t('locations.status.inactive') }}</Pill></template>
          </RecordTop>
          <Card :title="t('locations.details')" icon="Info">
            <dl>
              <Row :k="t('locations.fields.type')" :v="typeWords" />
              <Row :k="t('locations.fields.code')" :v="loc.code" mono />
              <Row :k="t('locations.fields.inside')" :v="loc.parent?.label ?? t('locations.top')" />
              <Row :k="t('locations.fields.phone')" :v="loc.phone || t('locations.notSet')" />
              <Row :k="t('locations.fields.address')" :v="loc.address || t('locations.notSet')" />
            </dl>
          </Card>
          <Card :title="t('locations.usersHere')" icon="Users">
            <p v-if="!users.length" class="py-3 text-sm text-muted-foreground">{{ t('locations.nobodyHere') }}</p>
            <button v-for="u in users" :key="u.uuid ?? u.user.uuid" type="button" class="press flex w-full items-center gap-3 border-b py-2.5 text-left last:border-0" data-testid="location-user" @click="openUser(u)">
              <Av :c="avatarOf(u.user)" :size="32" />
              <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ u.user.name }}</span><span class="block break-words text-xs text-muted-foreground">{{ [u.main_role?.name, u.is_primary ? t('locations.primary') : ''].filter(Boolean).join(' · ') }}</span></span>
              <Icon v-if="hasPage(`/users/${u.user.uuid}`)" name="ChevronRight" :size="16" class="text-muted-foreground/60" />
            </button>
          </Card>
          <Card v-if="loc.children.length" :title="t('locations.insideIt')" icon="Network">
            <button v-for="k in loc.children" :key="k.uuid" type="button" class="press flex w-full items-center gap-3 border-b py-2.5 text-left last:border-0" @click="go(`/locations/${k.uuid}`)">
              <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ k.name }}</span><span class="block text-xs text-muted-foreground">{{ k.code }}</span></span>
              <Pill v-if="k.status === 'inactive'">{{ t('locations.status.inactive') }}</Pill>
              <Icon name="ChevronRight" :size="16" class="text-muted-foreground/60" />
            </button>
          </Card>
        </div>
      </div>
      <FooterBar v-if="canEdit || canDelete">
        <div :class="['grid gap-2', canEdit && canDelete ? 'grid-cols-2' : 'grid-cols-1']">
          <Btn v-if="canEdit" v="outline" data-testid="location-edit" @click="edit"><Icon name="Pencil" :size="16" />{{ t('locations.edit') }}</Btn>
          <Btn v-if="canDelete" :v="waits.remove ? 'outline' : 'destructive-outline'" :disabled="deleting" data-testid="location-delete" @click="remove"><Icon :name="waits.remove ? 'Stamp' : 'Trash2'" :size="16" />{{ waits.remove ?? t('locations.delete') }}</Btn>
        </div>
      </FooterBar>
      <LocationSheet :open="editing" :location="loc" :tree="tree" :types="types" @close="editing = false" @saved="load" />
    </template>
  </div>
</template>
