<script setup lang="ts">
import { computed, getCurrentInstance } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RouteLocationRaw, Router } from 'vue-router'
import { openModal } from '@/app/composables/useModal'
import { recordModule } from '@/app/recordModules'
import { useAuthStore } from '@/app/stores/auth'
import { openRecordTab } from '@/components/app/record-dialog/recordDialogs'
import RecordSheet from '@/components/app/record-link/RecordSheet.vue'
import { Icon } from '@/components/ui/icon'

/**
 * A field that points at another record (prototype RecordLink). `value` is the `{ id, label, sub }` every view
 * endpoint returns for a foreign key (`uuid` when the address uses it). It is a real link to the full page (`to`):
 * a modifier or middle click is left to the browser (new tab). A plain click opens the record's own details page in a
 * record dialog (on Overview or on `tab`) when its module declares a `page`; a module without one keeps the
 * side-sheet preview (registerRelatedPanel) with View full page, which stamps `?back=` with the current page.
 * It flows as text (an inline link, its icon inline), so a long name wraps word by word inside a sentence; the
 * padding with a matching negative margin keeps a 32px tap area without moving the text. The icon stays on the line of
 * the first word.
 *
 * It is not a link when it can't open: without the module's view permission (`permission`, `{module}.view` by
 * default; an empty string for a sample module that has none), or for a record outside the user's locations
 * (`value.restricted`, as SelectController::labels() marks it), the name is plain text with a lock, the reason in its
 * tooltip; a deleted record (`value.deleted`) is struck through with "Deleted"; a record that no longer exists
 * (`value.missing`) says so; no value is a dash.
 */
const props = defineProps<{
  module: string
  value?: { id: string | number; uuid?: string | null; label: string; sub?: string | null; deleted?: boolean; restricted?: boolean; missing?: boolean } | null
  to?: RouteLocationRaw
  tab?: string
  permission?: string
}>()
const { t } = useI18n()
// Outside the app (a unit test with no store) every link may open.
const auth = (() => {
  try {
    return useAuthStore()
  } catch {
    return null
  }
})()
/** Why the record can't be opened (the tooltip), or null when it can. */
const denied = computed(() => {
  if (props.value?.restricted) return t('recordLink.restricted')
  const p = props.permission ?? `${props.module}.view`
  return p !== '' && !!auth && !auth.can(p) ? t('recordLink.denied') : null
})
/** The label's first word, which keeps the icon on its line, and the rest. */
const words = computed(() => {
  const label = props.value?.label ?? ''
  const i = label.indexOf(' ')
  return i < 0 ? [label, ''] : [label.slice(0, i), label.slice(i)]
})
// Router is optional so the link also renders outside the app shell (tests, Design page).
const router = getCurrentInstance()?.appContext.config.globalProperties.$router as Router | undefined

const inDialog = computed(() => !!recordModule(props.module))
const href = computed(() => {
  if (!props.to || !router) return undefined
  try {
    const r = router.resolve(props.to)
    return props.tab ? router.resolve({ path: r.path, query: { ...r.query, tab: props.tab } }).href : r.href
  } catch {
    return undefined
  }
})

function open(e: MouseEvent) {
  if (!props.value || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return
  e.preventDefault()
  const id = props.value.uuid ?? props.value.id
  if (inDialog.value) {
    openRecordTab(props.module, id, props.tab, { label: props.value.label, permission: props.permission })
    return
  }
  openModal(RecordSheet, { module: props.module, value: props.value, to: props.to })
}
</script>

<template>
  <span v-if="!value" class="text-muted-foreground">–</span>
  <span v-else-if="value.missing" class="text-muted-foreground" data-link-state="missing">{{ t('recordLink.missing') }}</span>
  <span v-else-if="value.deleted" data-link-state="deleted"><span class="text-muted-foreground line-through">{{ value.label }}</span> <span class="text-xs text-muted-foreground">{{ t('recordLink.deleted') }}</span></span>
  <span v-else-if="denied" :title="denied" data-link-state="denied"><span class="whitespace-nowrap"><Icon name="Lock" :size="12" class="mr-1 inline align-[-1px] text-muted-foreground" />{{ words[0] }}</span>{{ words[1] }}<span class="sr-only"> ({{ denied }})</span></span>
  <span v-else>
    <a :href="href ?? '#'" class="-my-1.5 py-1.5 text-left text-primary underline-offset-4 hover:underline" :aria-label="inDialog ? t('recordLink.open', { label: value.label }) : t('recordLink.preview', { label: value.label })" :data-opens="inDialog ? 'dialog' : 'sheet'" @click="open"><span class="whitespace-nowrap"><Icon :name="inDialog ? 'PanelTop' : 'PanelRightOpen'" :size="13" class="mr-1 inline align-[-2px]" />{{ words[0] }}</span>{{ words[1] }}</a>
  </span>
</template>
