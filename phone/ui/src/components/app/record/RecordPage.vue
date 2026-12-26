<script setup lang="ts">
import { inLanguage } from '@/app/lib/workflowStatuses'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { childTabsOf } from '@/app/modules'
import { useRoute, useRouter } from 'vue-router'
import { data } from '@/app/data'
import { ask } from '@/app/lib/confirm'
import { useReference } from '@/app/lib/useReference'
import { toast } from '@/components/app/toast'
import { useMe } from '@/app/lib/session'
import ChildTab from '@/components/app/record/ChildTab.vue'
import Seg from '@/components/ui/Seg.vue'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import Empty from '@/components/ui/Empty.vue'
import Header from '@/components/ui/Header.vue'
import RecordTop, { type TopAction, type TopFact } from '@/components/ui/RecordTop.vue'
import Sheet from '@/components/ui/Sheet.vue'
import type { ShownAction } from '@/components/app/record/useRecordActions'

/*
 * a record's page on the phone. Its name and status, its facts (the website Overview's lines, the `facts` slot),
 * its declared actions (header ones as buttons, the rest in More) and Edit. It draws what the module's page gives it:
 * the record, its state (loading, not found, failed) and its actions (useRecordActions). The modules that are tabs on this
 * one follow Details as tabs, each listing its rows under this record; a document's lines go in `lines`.
 */
const props = defineProps<{
  title: string
  /** The list this page goes back to (under /:org). */
  parent: string
  icon?: string
  loading: boolean
  notFound: boolean
  failed: boolean
  header: ShownAction[]
  more: ShownAction[]
  canEdit: boolean
  /** The record's status is locked (approved, paid): neither edited nor deleted. */
  locked?: boolean
  /** The module (Tasks) and the record, for the tabs of its children. */
  module?: string
  record?: { id?: unknown; uuid: string } | null
  /** What its top says beside the name and the status: a line, an amount shown large, up to three facts and quick buttons. */
  top?: { sub?: string; label?: string; amount?: string; facts?: TopFact[]; actions?: TopAction[] }
}>()
const emit = defineEmits<{ retry: []; edit: []; run: [key: string] }>()
const { t, locale } = useI18n()
const { can, auth } = useMe()
const moreOpen = ref(false)
// the record's defining action (its first header action that is not dangerous and can run) is the primary button
const reference = useReference(() => !!props.failed)
const primaryKey = computed(() => props.header.find((a) => !a.danger && !a.blocked)?.key ?? null)
const children = computed(() => (props.module ? childTabsOf(props.module).filter((c) => can(`${c.module}.list`)) : []))
// a link or openRecord may name the tab (?tab=notes); one this user has not is Details
const asked = useRoute().query.tab
const tab = ref(typeof asked === 'string' && children.value.some((c) => c.key === asked) ? asked : 'details')
const tabs = computed(() => [{ id: 'details', label: t('phone.record.details') }, ...children.value.map((c) => ({ id: c.key, label: inLanguage(c.tab, c.tabs, locale.value, c.tab_sw) }))])
const child = computed(() => children.value.find((c) => c.key === tab.value) ?? null)
function runMore(key: string) {
  moreOpen.value = false
  emit('run', key)
}
/*
 * Delete is in the record's form; a record its user may not edit but may delete has Delete in
 * More, as on the web. A record in a locked status (approved, paid) is neither edited nor deleted.
 */
const router = useRouter()
const canDelete = computed(() => !props.canEdit && !props.locked && !!props.module && !!props.record && can(`${props.module}.delete`))
const deleteWaits = computed(() => auth.waits(`${props.module}.delete`))
async function remove() {
  moreOpen.value = false
  if (!props.module || !props.record) return
  // while it waits for approval nothing is deleted now, so there is nothing to confirm: data.remove asks for it
  const yes = deleteWaits.value || (await ask({ title: t('phone.record.deleteTitle', { name: props.title }), text: t('phone.record.deleteText'), action: t('phone.record.delete'), tone: 'destructive', cancel: t('phone.record.keep') }))
  if (!yes) return
  await data.remove(props.module, props.record.uuid)
  toast(t('phone.record.deleted'), props.title, 'Trash2')
  void router.replace(props.parent)
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col" data-testid="record-page">
    <Header :title="props.title || '…'" pushed hide-search :parent="parent" />
    <div v-if="notFound" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty :icon="icon ?? 'FileQuestion'" :title="t('phone.record.notFound')" :text="t('phone.common.notFoundText')" /></div>
    <div v-else-if="failed && loading === false && !title" class="scroll min-h-0 flex-1 overflow-y-auto p-3">
      <div class="flex items-center justify-between rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive" role="alert"><span>{{ t('phone.common.loadFailed') }}<span v-if="reference" class="block text-xs">{{ reference }}</span></span><button type="button" class="press h-8 px-2 font-semibold underline" @click="emit('retry')">{{ t('phone.common.retry') }}</button></div>
    </div>
    <div v-else-if="!title" class="scroll min-h-0 flex-1 overflow-y-auto"><div class="space-y-3 p-3"><div class="skel h-24 rounded-xl"></div><div class="skel h-40 rounded-xl"></div></div></div>
    <div v-else class="scroll min-h-0 flex-1 overflow-y-auto">
      <!-- the last card clears Android's navigation bar (this page has no tab bar under it) -->
      <div class="space-y-3 p-3" :style="{ paddingBottom: 'calc(24px + var(--sa-bottom))' }">
        <RecordTop :title="title" :icon="icon ?? 'FileText'" v-bind="top">
          <template v-if="$slots.lead" #lead><slot name="lead" /></template>
          <template #status><slot name="status" /></template>
        </RecordTop>
        <div v-if="tabs.length > 1" class="overflow-x-auto"><Seg v-model="tab" :tabs="tabs" /></div>
        <ChildTab v-if="child && record && module" :key="child.key" :module="child.module" :tab="child" :parent="{ module, record, key: child.key, via: child.via }" />
        <template v-else>
        <div v-if="header.length || more.length || canEdit || canDelete" class="grid grid-cols-2 gap-2" data-testid="record-actions">
          <Btn v-for="a in header" :key="a.key" :v="a.danger ? 'destructive-outline' : a.key === primaryKey ? 'primary' : 'outline'" size="md" :disabled="!!a.blocked" :data-action="a.key" @click="emit('run', a.key)"><Icon :name="a.icon" :size="16" />{{ a.label }}</Btn>
          <Btn v-if="more.length || canDelete" v="outline" size="md" @click="moreOpen = true"><Icon name="Ellipsis" :size="16" />{{ t('phone.record.more') }}</Btn>
          <Btn v-if="canEdit" v="outline" size="md" @click="emit('edit')"><Icon name="Pencil" :size="16" />{{ t('phone.record.edit') }}</Btn>
        </div>
        <p v-for="a in [...header, ...more].filter((x) => x.blocked)" :key="`why-${a.key}`" class="text-xs text-muted-foreground">{{ a.label }}: {{ a.blocked }}</p>
        <!-- the record's sections, each a titled Card (empty optional fields left out) -->
        <slot name="facts" />
        <slot name="lines" />
        <slot />
        </template>
      </div>
    </div>
    <Sheet :open="moreOpen" :title="t('phone.record.more')" @close="moreOpen = false">
      <div class="space-y-2 px-4 pb-4">
        <Btn v-for="a in more" :key="a.key" full :v="a.danger ? 'destructive-outline' : 'outline'" :disabled="!!a.blocked" :data-action="a.key" @click="runMore(a.key)"><Icon :name="a.icon" :size="16" />{{ a.label }}</Btn>
        <Btn v-if="canDelete" full v="destructive-outline" data-action="delete" @click="remove"><Icon :name="deleteWaits ? 'Stamp' : 'Trash2'" :size="16" />{{ deleteWaits ? t('phone.record.request') : t('phone.record.delete') }}</Btn>
      </div>
    </Sheet>
  </div>
</template>
