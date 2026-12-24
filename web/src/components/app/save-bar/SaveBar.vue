<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import { onBeforeUnmount, ref, watch } from 'vue'
import { motionMs } from '@/components/app/motion'

/*
 * Sticky bar for staged edits (prototype RolePage save bar): +added / −removed, who it
 * affects, Discard and Save changes. Sticky at the bottom of the page content, so it stays above
 * the fold on phones. Pair it with useLeaveGuard(dirty) + LeaveGuardDialog.
 */
const props = withDefaults(defineProps<{ dirty?: boolean; added?: number; removed?: number; affects?: string; saving?: boolean; saveLabel?: string }>(), { added: 0, removed: 0 })
defineEmits<{ save: []; discard: [] }>()
const { t } = useI18n()

/* the bar slides up while there are changes; a save that clears them shows "Saved" for 900ms, then it leaves */
const saved = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined
watch(
  () => [props.saving, props.dirty] as const,
  ([saving, dirty], [wasSaving]) => {
    if (wasSaving && !saving && !dirty) {
      clearTimeout(timer)
      saved.value = true
      timer = setTimeout(() => (saved.value = false), motionMs(900))
    } else if (dirty) saved.value = false
  },
)
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <Transition name="savebar">
    <div v-if="dirty || saved" class="sticky bottom-3 z-30 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border bg-popover p-2.5 pl-3.5 text-sm shadow-lg" role="region" :aria-label="t('saveBar.unsaved')">
      <template v-if="saved && !dirty"><span class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-c1/15 text-c1"><Icon name="Check" :size="12" /></span><span class="font-medium" role="status">{{ t('saveBar.saved') }}</span></template>
      <template v-else>
        <span class="h-2 w-2 shrink-0 animate-pulse rounded-full bg-warning"></span>
        <span class="font-medium">{{ t('saveBar.unsaved') }}</span>
        <span class="inline-flex items-center gap-1 rounded-md bg-c1/15 px-1.5 py-0.5 text-xs font-medium tnum" :aria-label="t('saveBar.added', { n: added })"><Icon name="Plus" :size="11" />{{ added }}</span>
        <span class="inline-flex items-center gap-1 rounded-md bg-destructive/10 px-1.5 py-0.5 text-xs font-medium tnum text-destructive" :aria-label="t('saveBar.removed', { n: removed })"><Icon name="Minus" :size="11" />{{ removed }}</span>
        <span v-if="affects" class="hidden text-xs text-muted-foreground sm:inline">{{ t('saveBar.affects', { who: affects }) }}</span>
        <slot />
        <span class="flex flex-1 justify-end gap-2"><Button variant="ghost" size="sm" :disabled="saving" @click="$emit('discard')">{{ t('saveBar.discard') }}</Button><Button size="sm" :disabled="saving" @click="$emit('save')"><Icon :name="saving ? 'LoaderCircle' : 'Check'" :size="14" :class="saving && 'animate-spin'" />{{ saving ? t('saveBar.saving') : (saveLabel ?? t('saveBar.save')) }}</Button></span>
      </template>
    </div>
  </Transition>
</template>
