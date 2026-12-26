<script setup lang="ts">
import Header from '@/components/ui/Header.vue'
import { Icon } from '@/components/ui/icon'
import licenses from 'virtual:bootbox-licenses'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * Open-source licenses: the packages and fonts in the app by name, with version and license; a tap opens the full text,
 * in English as it was written. The build makes the list (build/licenses.ts) and it is in the app: no signal needed.
 */
const { t } = useI18n()
const at = ref('')
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('phone.licenses.title')" pushed hide-search />
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="space-y-3 p-3 pb-8" data-testid="licenses">
        <p class="px-2 text-sm text-muted-foreground">{{ t('phone.licenses.intro', { product: t('shell.brand') }) }}</p>
        <div class="divide-y overflow-hidden rounded-xl border bg-card">
          <div v-for="l in licenses" :key="l.name">
            <button type="button" class="press flex min-h-[48px] w-full items-center gap-3 px-4 py-2.5 text-left" :aria-expanded="at === l.name" @click="at = at === l.name ? '' : l.name">
              <span class="min-w-0 flex-1">
                <span class="block break-words text-sm font-medium">{{ l.name }}</span>
                <span class="block text-xs text-muted-foreground">{{ [l.version, l.license].filter(Boolean).join(' · ') }}</span>
              </span>
              <Icon :name="at === l.name ? 'ChevronUp' : 'ChevronDown'" :size="18" class="shrink-0 text-muted-foreground/60" />
            </button>
            <p v-if="at === l.name" lang="en" class="whitespace-pre-wrap break-words border-t bg-muted/30 px-4 py-3 text-xs leading-relaxed text-muted-foreground" data-testid="license-text">{{ l.text }}</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
