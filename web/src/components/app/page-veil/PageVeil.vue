<script setup lang="ts">
import { nextTick, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { EASE_STANDARD, reducedMotion } from '@/components/app/motion'
import { Icon } from '@/components/ui/icon'
import { pageVeil } from '@/app/composables/usePageVeil'

/** Around the page, never around the menu and the top bar: they stay where they are and can be used meanwhile. */
const { t, te } = useI18n()
const page = useTemplateRef<HTMLElement>('page')

watch(
  () => pageVeil.arrived,
  () =>
    void nextTick(() => {
      if (reducedMotion() || !page.value?.animate) return
      page.value.animate([{ opacity: 0, transform: 'translateY(10px)' }, { opacity: 1, transform: 'none' }], { duration: 220, easing: EASE_STANDARD })
    }),
)
</script>

<template>
  <div class="relative min-h-[60vh]" :aria-busy="pageVeil.on">
    <div ref="page" data-page-body><slot /></div>
    <Transition name="xfade">
      <div v-if="pageVeil.on" class="absolute -inset-x-3 -bottom-24 -top-4 z-20 bg-background/60 sm:-inset-x-5 lg:-bottom-10" data-testid="page-veil">
        <p class="sticky top-[40vh] mx-auto flex w-fit max-w-[calc(100%-2rem)] items-center gap-2 rounded-full border bg-card px-4 py-2 text-sm font-medium shadow-md" role="status">
          <Icon name="LoaderCircle" :size="16" class="shrink-0 animate-spin text-primary" /><span class="truncate">{{ t('curtain.opening', { page: pageVeil.label && te(pageVeil.label) ? t(pageVeil.label) : t('curtain.pages.default') }) }}</span>
        </p>
      </div>
    </Transition>
  </div>
</template>
