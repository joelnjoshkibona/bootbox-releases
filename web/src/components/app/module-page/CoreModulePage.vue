<script setup lang="ts">
import { DeleteDialog, type DeleteDependency } from '@/components/app/delete-dialog'
import type { MenuItem } from '@/components/ui/dropdown-menu'
import { openModal, type ModalHandle } from '@/app/composables/useModal'
import { useAuthStore } from '@/app/stores/auth'
import { RECORD_DIALOG } from '@/app/composables/recordDialogContext'
import { computed, inject, ref, watch } from 'vue'
import { onChange } from '@/app/dialogs/changes'
import { extraTabsOf } from '@/app/recordModules'
import { useI18n } from 'vue-i18n'
import type { RouteLocationRaw } from 'vue-router'
import ActivityHistoryCard, { type ActivityFetcher } from '@/components/app/module-page/ActivityHistoryCard.vue'
import DetailsPanelHeader from '@/components/app/module-page/DetailsPanelHeader.vue'
import DetailsTabs from '@/components/app/module-page/DetailsTabs.vue'
import { TabPanel } from '@/components/app/motion'
import TerminalBanner, { type TerminalState } from '@/components/app/module-page/TerminalBanner.vue'
import type { Crumb, DetailsTab, StatusPill } from '@/components/app/module-page/types'
import { useTabQuery } from '@/components/app/module-page/useTabQuery'
import { ModuleSlot } from '@/components/app/module-slot'

/*
 * The core module details page (components_api.json "Core module page"; prototype LocationPage):
 * header + tabs in ?tab= + tab bodies, History = ActivityHistoryCard on `endpoint`, delete through
 * DeleteDialog (dependency check, then type YES). A More item with id 'delete' opens the delete modal.
 *
 *   <CoreModulePage :tabs :endpoint="`/locations/${uuid}/activity`" :record title="Arusha Branch" …>
 *     <template #actions><Button variant="outline">Edit</Button></template>
 *     <template #default="{ tab }"><OverviewCards v-if="tab === 'overview'" /></template>
 *   </CoreModulePage>
 */
const props = withDefaults(
  defineProps<{
    loading?: boolean
    embedded?: boolean
    /** drawn inside a record dialog, whose header has the name and the tabs: only the open tab's content. */
    bare?: boolean
    tabs: DetailsTab[]
    /** ActivityHistoryCard: /{module}/{uuid}/activity. */
    endpoint?: string
    /** DeleteRecordModal: the record field holding its name. */
    nameField?: string
    /** v-model:activeTab; bound to ?tab= when omitted. */
    activeTab?: string
    record?: Record<string, unknown> | null
    breadcrumb?: Crumb[]
    title?: string
    icon?: string
    solidIcon?: boolean
    code?: string
    typeLabel?: string
    status?: StatusPill | null
    updatedAt?: number
    refreshing?: boolean
    moreItems?: MenuItem[]
    fullPageTo?: RouteLocationRaw
    terminal?: TerminalState | null
    /** DeleteDialog: with module + uuid it runs GET /{module}/{uuid}/delete/check and DELETE itself (emits `deleted`). */
    module?: string
    uuid?: string
    /** Without module/uuid: dependants shown as given, and `delete` is emitted after YES. */
    deleteDeps?: DeleteDependency[]
    deleteBlocking?: boolean
    activityFetcher?: ActivityFetcher
    /** The page's module key (e.g. 'Locations'): draws the tabs other modules add to it (useExtraTabs). */
    recordModule?: string
  }>(),
  { nameField: 'name', breadcrumb: () => [], moreItems: () => [] },
)
const emit = defineEmits<{ refresh: []; 'update:activeTab': [value: string]; navigate: [to: RouteLocationRaw]; more: [item: MenuItem]; delete: []; deleted: [] }>()

const keys = computed(() => props.tabs.map((t) => t.key))
const urlTab = useTabQuery(keys)
const tab = computed({
  get: () => props.activeTab ?? urlTab.value,
  set: (v: string) => {
    if (props.activeTab === undefined) urlTab.value = v
    emit('update:activeTab', v)
  },
})
// drawn bare inside a record dialog, the header's actions (Edit, …) go to the dialog's footer.
const dialog = inject(RECORD_DIALOG, null)

// History is always the last tab and always the shared activity card.
const isHistory = computed(() => tab.value === 'history')
// A tab another module adds to this page (ModuleDefinition.extraTabs), when it is the open one and listed in `tabs`.
const extraTab = computed(() => (props.recordModule && keys.value.includes(tab.value) ? extraTabsOf(props.recordModule).find((x) => x.key === tab.value) : undefined))

let deleteModal: ModalHandle | null = null
const recordName = computed(() => String(props.record?.[props.nameField] ?? props.title ?? ''))
function openDelete() {
  closeDelete()
  deleteModal = openModal(
    DeleteDialog,
    { name: recordName.value, module: props.module, uuid: props.uuid, deps: props.deleteDeps, blocking: props.deleteBlocking, onConfirm: () => emit('delete'), onDeleted: () => emit('deleted') },
    { onClose: () => (deleteModal = null) },
  )
}
function closeDelete() {
  deleteModal?.close()
  deleteModal = null
}
const auth = useAuthStore()
const { t } = useI18n()
// while deleting this module's records waits for approval, More says so (the dialog asks the server for this record)
const menu = computed(() => (props.recordModule && auth.waits(`${props.recordModule}.delete`) ? props.moreItems.map((it) => (it.id === 'delete' ? { ...it, label: t('deleteDialog.request'), icon: 'Stamp', destructive: false } : it)) : props.moreItems))
function onMore(it: MenuItem) {
  if (it.id === 'delete') openDelete()
  emit('more', it)
}
/* a change to this record (to several of its module's records, or to a record that belongs to it) refreshes the page quietly: the
   open tab, the scroll and what is typed stay, and the page does not dim */
const quiet = ref(false)
const ownId = computed(() => props.uuid ?? (props.record?.uuid as string | undefined) ?? null)
if (props.recordModule)
  onChange(props.recordModule, (c) => {
    if (c.repeat || c.change === 'deleted' || !ownId.value || (c.id !== null && String(c.id) !== String(ownId.value))) return
    quiet.value = true
    emit('refresh')
  })
watch(
  () => props.refreshing,
  (now, was) => {
    if (was && !now) quiet.value = false
  },
)
const dim = computed(() => props.refreshing && !quiet.value)

defineExpose({ openDelete, closeDelete })
</script>

<template>
  <div :class="['grid w-full grid-cols-[minmax(0,1fr)] gap-4', !bare && 'page-detail']">
    <DetailsPanelHeader v-if="!bare" :loading :embedded :breadcrumb :title :icon :solid-icon :code :type-label :status :updated-at :refreshing :more-items="menu" :full-page-to @refresh="emit('refresh')" @navigate="emit('navigate', $event)" @more="onMore">
      <template v-if="$slots.back" #back><slot name="back" /></template>
      <template v-if="$slots.icon" #icon><slot name="icon" /></template>
      <template v-if="$slots.title" #title><slot name="title" /></template>
      <template v-if="$slots.meta" #meta><slot name="meta" /></template>
      <template #actions><slot name="actions" /></template>
      <template v-if="$slots['more-menu']" #more-menu><slot name="more-menu" /></template>
    </DetailsPanelHeader>
    <Teleport v-if="bare && dialog && $slots.actions" defer :to="dialog.actionsTo"><slot name="actions" /></Teleport>
    <TerminalBanner v-if="terminal" :banner="terminal" />
    <ModuleSlot v-if="recordModule" name="record.header" :module="recordModule" :record="record" />
    <DetailsTabs v-if="!bare" v-model:active-tab="tab" :tabs="tabs" />
    <div :class="['grid grid-cols-[minmax(0,1fr)] gap-4 transition-opacity', dim && 'pointer-events-none opacity-60']">
      <TabPanel :name="tab" class="grid grid-cols-[minmax(0,1fr)] gap-4">
        <ActivityHistoryCard v-if="isHistory && endpoint" :endpoint="endpoint" :fetcher="activityFetcher" />
        <component :is="extraTab.component" v-else-if="extraTab && extraTab.child" :key="`${extraTab.key}:${ownId ?? ''}`" :parent="{ ...extraTab.child, key: extraTab.key, uuid: ownId ?? '', label: title ?? '' }" />
        <component :is="extraTab.component" v-else-if="extraTab" :key="`${extraTab.key}:${ownId ?? ''}`" :record-id="ownId ?? undefined" :record="record" />
        <slot v-else :tab="tab" />
      </TabPanel>
    </div>
  </div>
</template>
