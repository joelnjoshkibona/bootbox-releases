<script setup lang="ts">
import { DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui'
import { computed, provide } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { RECORD_DIALOG } from '@/app/composables/recordDialogContext'
import { LIST_STATE_LOCAL } from '@/app/composables/useListQuery'
import { orgPath } from '@/app/lib/menus'
import { recordModule } from '@/app/recordModules'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import type { DetailsTab } from '@/components/app/module-page/types'
import { closeRecordDialog, closeRecordDialogsAbove, recordDialogs, setFullScreenPref, setRecordDialogGuard, type RecordDialogEntry } from '@/components/app/record-dialog/recordDialogs'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Tabs } from '@/components/ui/tabs'
import { Tooltip } from '@/components/ui/tooltip'

/*
 * Record dialog (AppDialog kind 'record', size xl 1100px): a fixed header with the trail of the dialogs below, the
 * record's kind and name, ⤢ Full screen and its tabs; a middle that scrolls with the tab, drawn by the module's own
 * details page (embed-id, embed-tab); a fixed footer with Close (left) and Open full page (right). No ×, and clicking
 * outside does nothing; Esc closes the top dialog only (the modal host). On a phone it is full screen and the trail is
 * a back arrow with the dialog below. Lists inside keep their own state (LIST_STATE_LOCAL), not the page's address.
 * The page is the details page itself, editing included: its header actions (Edit, …) go to the footer's right, its
 * staged edits keep their save bar, and closing the dialog with staged edits asks first (its leave guard).
 */
const props = defineProps<{ open?: boolean; uid: number }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const orgs = useOrgStore()

provide(LIST_STATE_LOCAL, true)
// The entry stays with this dialog while it plays its way out, after it has left the stack.
const entry = recordDialogs.find((x) => x.uid === props.uid)!
const actionsId = `record-dialog-actions-${entry.uid}`
provide(RECORD_DIALOG, { actionsTo: `#${actionsId}`, setGuard: (guard) => setRecordDialogGuard(entry.uid, guard) })

/** Esc (and anything else asking the dialog to close) goes through the page's leave guard, like Close. */
function onOpen(v: boolean) {
  if (v) emit('update:open', true)
  else closeRecordDialog(entry)
}

const rm = computed(() => recordModule(entry.module))
const index = computed(() => recordDialogs.indexOf(entry))
const below = computed(() => (index.value > 0 ? recordDialogs.slice(0, index.value) : []))
const sub = computed(() => (rm.value?.label ? t(rm.value.label) : entry.module))

/** The tabs this user may see: the page's own once it says, else the module's declared ones. */
const declared = computed<DetailsTab[]>(() => (rm.value?.tabs ?? []).filter((x) => !x.permission || auth.can(x.permission)).map((x) => ({ key: x.key, label: t(x.label) })))
const tabs = computed(() => entry.tabs ?? declared.value)
const items = computed(() => tabs.value.map((x) => ({ value: x.key, label: x.label, count: x.count })))
const tabLabel = (e: RecordDialogEntry) => {
  const list = e.tabs ?? (recordModule(e.module)?.tabs ?? []).map((x) => ({ key: x.key, label: t(x.label) }))
  return list.find((x) => x.key === e.tab)?.label ?? e.tab
}
const labelOf = (e: RecordDialogEntry) => `${e.title || recordModule(e.module)?.key || ''} · ${tabLabel(e)}`

/** A tab the user may not see, or that does not exist, opens the first one instead, and says why. */
function guard(list: DetailsTab[]) {
  if (!list.length || list.some((x) => x.key === entry.tab)) return
  const name = (rm.value?.tabs.find((x) => x.key === entry.tab)?.label && t(rm.value.tabs.find((x) => x.key === entry.tab)!.label)) || entry.tab
  entry.tab = list[0].key
  toast(t('recordDialog.cantSee', { tab: name }), t('recordDialog.showingInstead', { tab: list[0].label }), 'EyeOff')
}
function onTabs(list: DetailsTab[]) {
  entry.tabs = list
  guard(list)
}
function onMeta(meta: { title?: string | null }) {
  if (meta.title) entry.title = meta.title
}

function toggleFull() {
  entry.full = !entry.full
  setFullScreenPref(`record:${entry.module}`, entry.full)
}

/** Open full page: the details page on the same tab; the dialogs close as the address changes, and Back returns. */
function fullPage() {
  const m = rm.value
  if (!m) return
  const first = tabs.value[0]?.key ?? 'overview'
  void router.push({ path: orgPath(orgs.slug ?? '', `/${m.path}/${encodeURIComponent(entry.id)}`), query: entry.tab !== first ? { tab: entry.tab } : {} })
}

const blockOutside = (e: Event) => e.preventDefault()
</script>

<template>
  <DialogRoot :open="open" @update:open="onOpen">
    <DialogPortal>
      <DialogOverlay :class="['dlg-ov fade-in fixed inset-0 z-50', index > 0 ? 'bg-black/45' : 'bg-black/70']" />
      <DialogContent
        :class="[
          'dlg-panel fixed inset-0 z-50 m-auto flex max-sm:mt-0 w-full flex-col overflow-hidden border bg-background shadow-2xl sm:rounded-xl',
          entry.full ? 'h-[calc(100dvh-var(--kb,0px))] sm:h-[calc(100dvh-2rem)] sm:max-w-[calc(100vw-2rem)]' : 'h-[calc(100dvh-var(--kb,0px))] sm:h-fit sm:max-h-[calc(100dvh-2rem)] sm:max-w-[min(1100px,calc(100vw-2rem))]',
        ]"
        style="padding-top: env(safe-area-inset-top, 0px)"
        data-testid="app-dialog"
        data-kind="record"
        :data-size="entry.full ? 'full' : 'xl'"
        @pointer-down-outside="blockOutside"
        @interact-outside="blockOutside"
        @focus-outside="blockOutside"
      >
        <header :class="['shrink-0 border-b px-4 pt-3 sm:px-5', items.length ? 'pb-2' : 'pb-3']">
          <button v-if="below.length" type="button" class="mb-1 flex max-w-full items-center gap-1 truncate text-xs text-muted-foreground hover:text-foreground sm:hidden" @click="closeRecordDialog(entry)"><Icon name="ArrowLeft" :size="13" />{{ labelOf(below[below.length - 1]) }}</button>
          <nav v-if="below.length" class="mb-1 hidden min-w-0 flex-wrap items-center gap-1 text-xs text-muted-foreground sm:flex" :aria-label="t('recordDialog.trail')" data-testid="dialog-trail">
            <template v-for="(x, j) in below" :key="x.uid">
              <button type="button" class="max-w-[16rem] truncate hover:text-foreground hover:underline" @click="closeRecordDialogsAbove(j)">{{ labelOf(x) }}</button>
              <Icon name="ChevronRight" :size="12" class="shrink-0" />
            </template>
            <span class="truncate text-foreground">{{ labelOf(entry) }}</span>
          </nav>
          <div class="flex items-start gap-2">
            <div class="min-w-0 flex-1">
              <p class="text-xs font-medium text-muted-foreground">{{ sub }}</p>
              <DialogTitle class="truncate text-lg font-semibold tracking-tight">{{ entry.title || '…' }}</DialogTitle>
              <DialogDescription class="sr-only">{{ labelOf(entry) }}</DialogDescription>
            </div>
            <Tooltip :content="entry.full ? t('recordDialog.leaveFullScreen') : t('recordDialog.fullScreen')" side="bottom">
              <Button variant="ghost" size="icon" class="hidden h-8 w-8 sm:inline-flex" :aria-label="entry.full ? t('recordDialog.leaveFullScreen') : t('recordDialog.fullScreen')" :aria-pressed="entry.full" data-testid="dialog-full" @click="toggleFull"><Icon :name="entry.full ? 'Minimize2' : 'Maximize2'" :size="15" /></Button>
            </Tooltip>
          </div>
          <div v-if="items.length" class="mt-2"><Tabs v-model="entry.tab" :items="items" /></div>
        </header>
        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-4 sm:p-5" data-testid="dialog-body">
          <component :is="rm.page" v-if="rm" :key="entry.uid" :embed-id="entry.id" :embed-tab="entry.tab" @update:embed-tab="(v: string) => (entry.tab = v)" @update:embed-id="(v: string) => (entry.id = v)" @tabs="onTabs" @meta="onMeta" />
        </div>
        <footer class="shrink-0 border-t bg-background px-4 pt-3 sm:px-5" style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px))" data-testid="dialog-footer">
          <div class="flex flex-wrap items-center gap-2">
            <Button variant="outline" class="flex-1 sm:flex-none" data-testid="dialog-close" @click="closeRecordDialog(entry)">{{ t('recordDialog.close') }}</Button>
            <Button v-if="rm" variant="ghost" class="flex-1 sm:flex-none" data-testid="dialog-full-page" @click="fullPage">{{ t('recordDialog.openFullPage') }}<Icon name="ArrowUpRight" :size="14" /></Button>
            <!-- the page's own actions (CoreModulePage teleports its #actions here), on the right; a row of their own on a phone -->
            <div :id="actionsId" class="order-first flex w-full flex-wrap justify-end gap-2 empty:hidden sm:order-none sm:ml-auto sm:w-auto" data-testid="dialog-actions"></div>
          </div>
        </footer>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
