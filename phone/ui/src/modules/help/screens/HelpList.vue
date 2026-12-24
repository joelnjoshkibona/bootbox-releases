<script setup lang="ts">
import { helpArticles } from '@/app/help'
import Header from '@/components/ui/Header.vue'
import { Icon } from '@/components/ui/icon'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

/* Help and guides: the guides by area, Everything you can do first, with a search over their words. They are in the app. */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const q = ref('')
const shown = computed(() => {
  const words = q.value.toLowerCase().split(/\s+/).filter(Boolean)
  return helpArticles(locale.value).filter((a) => words.every((w) => `${a.title} ${a.area} ${a.text}`.toLowerCase().includes(w)))
})
const groups = computed(() => [...new Set(shown.value.map((a) => a.area))].map((area) => ({ area, items: shown.value.filter((a) => a.area === area) })))
const open = (id: string) => void router.push(`/${String(route.params.org)}/help/${id}`)
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('phone.help.title')" pushed hide-search />
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="space-y-3 p-3 pb-8" data-testid="help">
        <label class="flex h-11 items-center gap-2.5 rounded-xl border bg-card px-3.5"><Icon name="Search" :size="18" class="text-muted-foreground" /><input v-model="q" type="search" class="min-w-0 flex-1 bg-transparent text-[15px] outline-none" :placeholder="t('phone.help.search')" :aria-label="t('phone.help.search')" /></label>
        <div v-for="g in groups" :key="g.area">
          <p class="mb-1.5 px-2 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ g.area }}</p>
          <div class="divide-y overflow-hidden rounded-xl border bg-card">
            <button v-for="a in g.items" :key="a.id" type="button" class="press flex min-h-[56px] w-full items-center gap-3 px-4 py-2.5 text-left" :data-help="a.id" @click="open(a.id)">
              <span class="min-w-0 flex-1"><span class="block text-sm font-medium">{{ a.title }}</span><span class="line-clamp-2 block text-xs text-muted-foreground">{{ a.summary }}</span></span>
              <Icon name="ChevronRight" :size="18" class="shrink-0 text-muted-foreground/60" />
            </button>
          </div>
        </div>
        <p v-if="!groups.length" class="px-2 py-8 text-center text-sm text-muted-foreground">{{ t('phone.help.none') }}</p>
        <p class="px-2 text-xs text-muted-foreground">{{ t('phone.help.inTheApp') }}</p>
      </div>
    </div>
  </div>
</template>
