<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { cn } from '@/app/lib/utils'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { isVendorFrame, resolveLanguage, toCodeText, type CodeLanguage } from '@/components/app/code-block/format'

/**
 * A mono block for JSON, plain output and stack traces (details pages: payloads, errors, traces).
 * Objects are pretty-printed; the content scrolls inside the block (max-height, and sideways when not wrapped),
 * so the page never scrolls sideways. The header has the label, a wrap toggle and a Copy button.
 */
const props = withDefaults(
  defineProps<{
    value?: unknown
    language?: CodeLanguage
    label?: string
    /** px. The content scrolls inside once it is taller. */
    maxHeight?: number
    /** Initial wrap state; the header toggle changes it. A phone always starts wrapped (a long line must not push the
     * page sideways, 2026-11-25 review). */
    wrap?: boolean
    copy?: boolean
    emptyText?: string
    class?: string
  }>(),
  { maxHeight: 320, wrap: false, copy: true },
)
const emit = defineEmits<{ copied: [text: string] }>()

const { t } = useI18n()
const narrow = () => typeof window !== 'undefined' && !!window.matchMedia?.('(max-width: 639px)').matches
const wrapped = ref(props.wrap || narrow())
watch(() => props.wrap, (w) => (wrapped.value = w || narrow()))

const lang = computed(() => resolveLanguage(props.value, props.language))
const text = computed(() => toCodeText(props.value, props.language))
const frames = computed(() => (text.value === '' ? [] : text.value.split('\n')).map((line) => ({ line, vendor: lang.value === 'trace' && isVendorFrame(line) })))
const aria = computed(() => props.label ?? t('codeBlock.label'))

const copied = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined
onBeforeUnmount(() => clearTimeout(timer))

async function copyText() {
  try {
    await navigator.clipboard.writeText(text.value)
    copied.value = true
    clearTimeout(timer)
    timer = setTimeout(() => (copied.value = false), 2000)
    emit('copied', text.value)
  } catch {
    toast(t('codeBlock.copyFailed'), '', 'TriangleAlert')
  }
}
</script>

<template>
  <div :class="cn('min-w-0 max-w-full overflow-hidden rounded-md border bg-muted/40', props.class)" data-testid="code-block">
    <div v-if="label || copy || text" class="flex min-h-10 items-center justify-between gap-2 border-b px-3 py-1">
      <span class="min-w-0 truncate text-xs font-medium text-muted-foreground">{{ label }}</span>
      <div class="flex shrink-0 items-center gap-1">
        <Button
          v-if="text"
          variant="ghost"
          size="sm"
          class="max-sm:w-8 max-sm:px-0"
          :aria-pressed="wrapped"
          :aria-label="wrapped ? t('codeBlock.noWrap') : t('codeBlock.wrap')"
          :title="wrapped ? t('codeBlock.noWrap') : t('codeBlock.wrap')"
          data-testid="code-wrap"
          @click="wrapped = !wrapped"
        >
          <Icon name="WrapText" :size="14" /><span class="hidden sm:inline">{{ wrapped ? t('codeBlock.noWrap') : t('codeBlock.wrap') }}</span>
        </Button>
        <Button
          v-if="copy"
          variant="ghost"
          size="sm"
          class="max-sm:w-8 max-sm:px-0"
          :disabled="!text"
          :aria-label="copied ? t('codeBlock.copied') : t('codeBlock.copy')"
          data-testid="code-copy"
          @click="copyText"
        >
          <Icon :name="copied ? 'Check' : 'Copy'" :size="14" /><span class="hidden sm:inline" aria-live="polite">{{ copied ? t('codeBlock.copied') : t('codeBlock.copy') }}</span>
        </Button>
      </div>
    </div>
    <p v-if="!text" class="px-3 py-3 text-xs text-muted-foreground">{{ emptyText ?? t('codeBlock.empty') }}</p>
    <pre v-else tabindex="0" :aria-label="aria" :class="cn('overflow-auto px-3 py-2.5 font-mono text-xs leading-relaxed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring', wrapped ? 'whitespace-pre-wrap break-words' : 'whitespace-pre')" :style="{ maxHeight: `${maxHeight}px` }" data-testid="code-pre"><template v-if="lang === 'trace'"><span v-for="(f, i) in frames" :key="i" :class="cn('flex', f.vendor && 'text-muted-foreground')" :data-vendor="f.vendor || undefined"><span class="w-8 shrink-0 select-none pr-2 text-right text-muted-foreground/60" aria-hidden="true">{{ i + 1 }}</span><span class="min-w-0 flex-1">{{ f.line }}</span></span></template><template v-else>{{ text }}</template></pre>
  </div>
</template>
