<script setup lang="ts">
import { helpArticle, helpHtml, helpRelated } from '@/app/help'
import Btn from '@/components/ui/Btn.vue'
import Header from '@/components/ui/Header.vue'
import { Icon } from '@/components/ui/icon'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

/* One guide: its first paragraph, its steps on the phone with their pictures (in the theme the app is in), and See also. */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const a = computed(() => helpArticle(String(route.params.id), locale.value))
const html = computed(() => (a.value ? helpHtml(a.value, locale.value) : ''))
const related = computed(() => (a.value ? helpRelated(a.value, locale.value) : []))
const open = (id: string) => void router.push(`/${String(route.params.org)}/help/${id}`)
function onClick(e: MouseEvent) {
  const link = (e.target as HTMLElement).closest<HTMLElement>('[data-help]')
  if (!link) return
  e.preventDefault()
  open(link.dataset.help!)
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="a?.title ?? t('phone.help.title')" pushed hide-search />
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <article v-if="a" class="help-body space-y-3 p-4 pb-10 text-[15px] leading-relaxed" data-testid="help-article">
        <div>
          <p class="text-xs font-semibold text-primary">{{ a.area }}</p>
          <h1 class="text-xl font-bold leading-tight">{{ a.title }}</h1>
          <p class="mt-1 text-xs text-muted-foreground">{{ t('phone.help.who', { who: a.who }) }}</p>
        </div>
        <!-- eslint-disable-next-line vue/no-v-html -- built by tools/help/build.js from the product's own Markdown (escaped), never from users' input -->
        <div @click="onClick" v-html="html" />
        <div v-if="related.length" class="space-y-2 pt-2">
          <p class="text-sm font-semibold">{{ t('phone.help.seeAlso') }}</p>
          <Btn v-for="r in related" :key="r.id" v="outline" class="w-full justify-start" :data-help-related="r.id" @click="open(r.id)"><Icon name="BookOpen" :size="16" />{{ r.title }}</Btn>
        </div>
      </article>
      <p v-else class="p-8 text-center text-sm text-muted-foreground">{{ t('phone.help.gone') }}</p>
    </div>
  </div>
</template>

<style scoped>
/* as the web's guide draws it (components/app/help/HelpArticle.vue), on a phone's width */
.help-body :deep(h2) { font-size: 1.0625rem; font-weight: 600; margin: 1.1rem 0 0.35rem; }
.help-body :deep(h3) { font-weight: 600; margin: 0.9rem 0 0.3rem; }
.help-body :deep(p) { margin: 0.5rem 0; }
.help-body :deep(ol) { list-style: decimal; padding-left: 1.4rem; margin: 0.5rem 0; }
.help-body :deep(ul) { list-style: disc; padding-left: 1.4rem; margin: 0.5rem 0; }
.help-body :deep(li) { margin: 0.3rem 0; }
.help-body :deep(a) { color: hsl(var(--primary)); text-decoration: underline; text-underline-offset: 2px; }
.help-body :deep(code) { font-family: var(--font-mono, ui-monospace); font-size: 0.8125rem; background: hsl(var(--muted)); border-radius: 4px; padding: 1px 4px; }
.help-body :deep(.note) { border-left: 3px solid hsl(var(--primary)); background: hsl(var(--muted) / 0.6); padding: 0.5rem 0.75rem; border-radius: 6px; font-size: 0.875rem; }
.help-body :deep(.mk) { display: inline-grid; place-items: center; width: 21px; height: 21px; border-radius: 9999px; background: #ea580c; color: #fff; font-size: 11px; font-weight: 700; vertical-align: 1px; margin: 0 2px; }
.help-body :deep(.help-shot) { margin: 0.9rem 0; border: 1px solid hsl(var(--border)); border-radius: 12px; overflow: hidden; background: hsl(var(--muted) / 0.4); }
.help-body :deep(.help-shot img) { display: block; width: 100%; height: auto; background: hsl(var(--muted)); }
/* each picture comes in both themes: the one in the app's theme shows */
.help-body :deep(.help-coming) { margin: 0; padding: 2rem 1rem; text-align: center; font-size: 0.875rem; color: hsl(var(--muted-foreground)); }
.help-body :deep(.help-shot .shot-dark) { display: none; }
:root[data-theme='dark'] .help-body :deep(.help-shot .shot-light) { display: none; }
:root[data-theme='dark'] .help-body :deep(.help-shot .shot-dark) { display: block; }
@media (prefers-color-scheme: dark) {
  :root:not([data-theme='light']) .help-body :deep(.help-shot .shot-light) { display: none; }
  :root:not([data-theme='light']) .help-body :deep(.help-shot .shot-dark) { display: block; }
}
.help-body :deep(.help-marks) { list-style: none; padding: 0.6rem 0.85rem; margin: 0; display: grid; gap: 0.35rem; border-top: 1px solid hsl(var(--border)); font-size: 0.875rem; }
.help-body :deep(.help-marks li) { display: flex; gap: 0.5rem; align-items: flex-start; margin: 0; }
</style>
