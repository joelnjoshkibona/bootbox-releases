<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { cn } from '@/app/lib/utils'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { lineTone, type LogStatus } from '@/components/app/log-tail/logLines'

/**
 * A live text tail (Logs → Live). Controlled: the parent owns `lines` and `status` (usually from useLogStream) and
 * answers pause / resume / clear / reconnect. While Follow is on the view sticks to the newest line; scrolling up
 * turns it off, and a "Jump to latest" pill appears when lines arrive meanwhile. Scrolling back to the bottom turns it on again.
 */
const props = withDefaults(
  defineProps<{
    lines: readonly string[]
    status: LogStatus
    /** Lines shown: the last N. */
    maxLines?: number
    /** px height of the scrolling area. */
    height?: number
    class?: string
  }>(),
  { maxLines: 1000, height: 480 },
)
const emit = defineEmits<{ pause: []; resume: []; clear: []; reconnect: [] }>()

const { t } = useI18n()
const el = ref<HTMLElement | null>(null)
const following = ref(true)
const unseen = ref(0)

const shown = computed(() => (props.lines.length > props.maxLines ? props.lines.slice(-props.maxLines) : props.lines))
const dot: Record<LogStatus, string> = {
  connecting: 'bg-primary animate-pulse',
  live: 'bg-c1 animate-pulse',
  paused: 'bg-warning',
  ended: 'bg-muted-foreground/50',
  error: 'bg-destructive',
}
const canReconnect = computed(() => props.status === 'ended' || props.status === 'error')
const tones: Record<string, string> = { error: 'bg-destructive/10 text-destructive', warning: 'bg-warning/10 text-warning' }
const toneClass = (line: string) => tones[lineTone(line) ?? ''] ?? ''

function toBottom() {
  const e = el.value
  if (e) e.scrollTop = e.scrollHeight
}

function onScroll() {
  const e = el.value
  if (!e) return
  if (e.scrollHeight - e.scrollTop - e.clientHeight <= 24) {
    following.value = true
    unseen.value = 0
  } else {
    following.value = false
  }
}

function setFollow(on: boolean) {
  following.value = on
  if (on) {
    unseen.value = 0
    void nextTick(toBottom)
  }
}

watch([() => props.lines, () => props.lines.length], ([, len], [, prev]) => {
  if (len === 0) {
    unseen.value = 0
    return
  }
  if (following.value) void nextTick(toBottom)
  else unseen.value += Math.max(1, len - prev)
})
onMounted(toBottom)
</script>

<template>
  <section :class="cn('min-w-0 max-w-full overflow-hidden rounded-md border bg-muted/40', props.class)" :aria-label="t('logTail.label')" data-testid="log-tail">
    <header class="flex flex-wrap items-center justify-between gap-2 border-b px-3 py-1.5">
      <span class="flex min-w-0 items-center gap-2 text-xs font-medium" role="status" data-testid="log-status">
        <span :class="cn('h-2 w-2 shrink-0 rounded-full', dot[status])" aria-hidden="true" />{{ t(`logTail.${status}`) }}
        <span class="font-normal text-muted-foreground">· {{ t('logTail.lineCount', { n: shown.length }) }}</span>
      </span>
      <div class="flex items-center gap-1">
        <Button v-if="canReconnect" variant="outline" size="sm" data-testid="log-reconnect" @click="emit('reconnect')"><Icon name="RefreshCw" :size="14" />{{ t('logTail.reconnect') }}</Button>
        <Button v-else-if="status === 'paused'" variant="ghost" size="sm" class="max-sm:w-8 max-sm:px-0" :aria-label="t('logTail.resume')" data-testid="log-resume" @click="emit('resume')"><Icon name="Play" :size="14" /><span class="hidden sm:inline">{{ t('logTail.resume') }}</span></Button>
        <Button v-else variant="ghost" size="sm" class="max-sm:w-8 max-sm:px-0" :disabled="status !== 'live'" :aria-label="t('logTail.pause')" data-testid="log-pause" @click="emit('pause')"><Icon name="Pause" :size="14" /><span class="hidden sm:inline">{{ t('logTail.pause') }}</span></Button>
        <Button :variant="following ? 'secondary' : 'ghost'" size="sm" class="max-sm:w-8 max-sm:px-0" :aria-pressed="following" :aria-label="t('logTail.follow')" data-testid="log-follow" @click="setFollow(!following)"><Icon name="ArrowDownToLine" :size="14" /><span class="hidden sm:inline">{{ t('logTail.follow') }}</span></Button>
        <Button variant="ghost" size="sm" class="max-sm:w-8 max-sm:px-0" :disabled="!lines.length" :aria-label="t('logTail.clear')" data-testid="log-clear" @click="emit('clear')"><Icon name="Trash2" :size="14" /><span class="hidden sm:inline">{{ t('logTail.clear') }}</span></Button>
      </div>
    </header>
    <div class="relative">
      <div ref="el" role="log" tabindex="0" aria-live="off" :aria-label="t('logTail.label')" class="overflow-y-auto overflow-x-hidden px-1 py-1.5 font-mono text-xs leading-relaxed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring" :style="{ height: `${height}px` }" data-testid="log-lines" @scroll.passive="onScroll">
        <p v-if="!shown.length" class="px-2 py-1 font-sans text-muted-foreground">{{ status === 'ended' || status === 'error' ? t('logTail.none') : t('logTail.waiting') }}</p>
        <div v-for="(line, i) in shown" :key="i" :class="cn('whitespace-pre-wrap break-all rounded-sm px-2', toneClass(line))" :data-tone="lineTone(line) ?? undefined">{{ line }}</div>
      </div>
      <Button v-if="!following && unseen > 0" size="sm" class="absolute bottom-3 left-1/2 -translate-x-1/2 rounded-full shadow-md" data-testid="log-jump" @click="setFollow(true)"><Icon name="ArrowDown" :size="14" />{{ t('logTail.jump') }}</Button>
    </div>
  </section>
</template>
