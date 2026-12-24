<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import { cn } from '@/app/lib/utils'
import { Button } from '@/components/ui/button'
import { DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui'
import { computed, onBeforeUnmount, ref } from 'vue'
import { fieldErrors, motionInvalid } from '@/components/app/motion'

const SIZES = { sm: 'sm:max-w-sm', md: 'sm:max-w-lg', lg: 'sm:max-w-2xl', '3xl': 'sm:max-w-3xl', xl: 'sm:max-w-[1100px]' } as const
/** A kind is a preset: its size and the word on its close button. */
const KINDS = { confirm: { size: 'sm', close: 'appDialog.cancel' }, form: { size: 'md', close: 'appDialog.close' }, record: { size: 'xl', close: 'appDialog.close' }, info: { size: 'md', close: 'appDialog.close' } } as const

/*
 * The one dialog. Portalled and stacked; reka's layer stack makes Escape reach the top-most dialog only.
 * Fixed for every dialog: no ×, and clicking outside does nothing; it closes through its footer's Close, Escape or Back,
 * each of which asks `beforeClose` first (a form keeps its draft there, keepDraftOnClose). On a phone it is full screen.
 * The footer: Close and Open full page on the left, the content's #status, then its #footer actions on the right (the
 * main one last). `bare`: the title and description are for screen readers only (a success screen that draws its own heading).
 * `closeFailed`: the draft could not be kept: the dialog stays open and offers Try again or Close without saving.
 */
const props = withDefaults(
  defineProps<{
    open?: boolean
    title: string
    description?: string
    kind?: keyof typeof KINDS
    size?: keyof typeof SIZES
    bare?: boolean
    closeLabel?: string
    fullPage?: () => void
    beforeClose?: (reason: 'close' | 'full-page') => boolean | Promise<boolean>
    closeFailed?: boolean
  }>(),
  { kind: 'form', size: undefined, description: undefined, closeLabel: undefined, fullPage: undefined, beforeClose: undefined },
)
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
const width = computed(() => SIZES[props.size ?? KINDS[props.kind].size])
const hasFullPage = computed(() => typeof props.fullPage === 'function')
const closeText = computed(() => props.closeLabel ?? t(KINDS[props.kind].close))
const closing = ref(false)

/** Close, Escape and Back: the content may keep the dialog open (beforeClose answers false). */
async function requestClose(force = false) {
  if (closing.value) return
  closing.value = true
  try {
    if (!force && props.beforeClose && (await props.beforeClose('close')) === false) return
    emit('update:open', false)
  } finally {
    closing.value = false
  }
}
/** Open full page: the same close (a form keeps its draft quietly), then the page. */
async function goFullPage() {
  const go = props.fullPage
  if (!go) return
  if (props.beforeClose && (await props.beforeClose('full-page')) === false) return
  emit('update:open', false)
  go()
}
defineExpose({ requestClose })

/*
 * A refused submit: when the footer's primary action (its last button) or a form submit inside the dialog is
 * pressed and field errors show, right away or when the server's answer arrives (up to 5s), the first field with an
 * error gets focus and shakes once. Errors that appear while typing do not shake anything.
 */
let mo: MutationObserver | null = null
let timer: ReturnType<typeof setTimeout> | undefined
const disarm = () => {
  mo?.disconnect()
  mo = null
  clearTimeout(timer)
}
function arm(e: Event) {
  const root = e.currentTarget as HTMLElement | null
  const btn = (e.target as HTMLElement | null)?.closest('button')
  if (!root || (e.type === 'click' && !(btn && (btn.type === 'submit' || btn.matches('[data-dialog-actions] > button:last-child, [data-dialog-actions] > :last-child button:last-child'))))) return
  disarm()
  const before = new Set(fieldErrors(root))
  const fire = () => {
    disarm()
    motionInvalid(root)
  }
  // errors already showing and still there after this submit's own checks
  setTimeout(() => {
    const now = fieldErrors(root)
    if (now.length && now.every((x) => before.has(x)) && before.size) fire()
  }, 0)
  mo = new MutationObserver(() => fieldErrors(root).some((x) => !before.has(x)) && fire())
  mo.observe(root, { childList: true, subtree: true })
  timer = setTimeout(disarm, 5000)
}
onBeforeUnmount(disarm)
</script>

<template>
  <DialogRoot :open="open" @update:open="(v) => (v ? emit('update:open', true) : requestClose())">
    <DialogPortal>
      <DialogOverlay class="dlg-ov fade-in fixed inset-0 z-50 bg-black/70" />
      <DialogContent
        :class="cn('dlg-panel fixed inset-0 z-50 mx-auto flex h-[calc(100dvh-var(--kb,0px))] w-full flex-col gap-4 overflow-y-auto overscroll-contain border bg-background p-6 shadow-lg sm:inset-auto sm:left-1/2 sm:top-1/2 sm:h-auto sm:max-h-[calc(100dvh-2rem)] sm:-translate-x-1/2 sm:-translate-y-1/2 sm:rounded-xl', width)"
        style="padding-top: calc(1.5rem + env(safe-area-inset-top, 0px)); padding-bottom: 0"
        data-testid="app-dialog"
        :data-kind="kind"
        @pointer-down-outside.prevent
        @interact-outside.prevent
        @click.capture="arm"
        @submit.capture="arm"
      >
        <div v-if="$slots.icon && !bare" class="flex items-center gap-3">
          <slot name="icon" />
          <div class="min-w-0">
            <DialogTitle class="truncate text-lg font-semibold leading-tight">{{ title }}</DialogTitle>
            <DialogDescription :class="description ? 'text-sm text-muted-foreground tnum' : 'sr-only'">{{ description || title }}</DialogDescription>
          </div>
        </div>
        <div v-else :class="bare ? 'sr-only' : 'space-y-1.5'">
          <DialogTitle class="text-lg font-semibold leading-none tracking-tight">{{ title }}</DialogTitle>
          <DialogDescription :class="description ? 'text-sm text-muted-foreground' : 'sr-only'">{{ description || title }}</DialogDescription>
        </div>
        <!-- the body keeps its height (shrink-0): the panel scrolls all of it, so the last field never sits under the footer -->
        <div class="grid shrink-0 grow content-start gap-4"><slot /></div>
        <!-- the draft could not be kept: the form stays open and says so -->
        <div v-if="closeFailed" class="-mx-6 flex flex-wrap items-center gap-2 border-t bg-destructive/10 px-6 py-2.5 text-sm" role="alert" data-testid="draft-failed">
          <Icon name="CloudOff" :size="15" class="text-destructive" /><span class="mr-auto">{{ t('appDialog.draftFailed') }}</span>
          <Button size="sm" variant="outline" @click="requestClose()">{{ t('appDialog.tryAgain') }}</Button>
          <Button size="sm" variant="ghost" @click="requestClose(true)">{{ t('appDialog.closeWithoutSaving') }}</Button>
        </div>
        <!-- the footer stays in view while a long form scrolls: Close (and Open full page) · the content's status · its actions -->
        <div class="sticky bottom-0 z-10 -mx-6 mt-auto border-t bg-background px-6 pt-3" style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px))" data-dialog-footer data-testid="dialog-footer">
          <div class="flex flex-col-reverse gap-2 sm:flex-row sm:flex-wrap sm:items-center">
            <div class="flex gap-2">
              <Button variant="outline" class="flex-1 sm:flex-none" :disabled="closing" data-testid="dialog-close" @click="requestClose()">{{ closeText }}</Button>
              <Button v-if="hasFullPage" variant="ghost" class="flex-1 sm:flex-none" data-testid="dialog-full-page" @click="goFullPage">{{ t('appDialog.openFullPage') }}<Icon name="ArrowUpRight" :size="14" /></Button>
            </div>
            <div v-if="$slots.status" class="min-w-0 text-xs text-muted-foreground sm:ml-1" role="status"><slot name="status" /></div>
            <div v-if="$slots.footer" class="flex flex-col-reverse gap-2 sm:ml-auto sm:flex-row sm:flex-wrap sm:items-center" data-dialog-actions><slot name="footer" /></div>
          </div>
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
