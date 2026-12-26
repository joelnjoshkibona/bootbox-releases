<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { computed, onMounted, reactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { articleHtml, loadShot, shotFiles, type HelpArticleData } from './help'

/*
 * Help and guides · One article: its module, title, who can do it, the body (pictures with numbered markers ①②③ and a legend under
 * each; the phone picture on a phone, the desktop one on wider screens) and "See also". The pictures are fetched with
 * the session; one not taken yet shows "The picture for this step is coming." in its place. A link to another article emits `open` instead of leaving the page.
 */
const props = defineProps<{ article: HelpArticleData; related?: { id: string; title: string }[]; helpPath: (id: string) => string }>()
const emit = defineEmits<{ open: [id: string] }>()
const { t } = useI18n()

const urls = reactive<Record<string, string>>({})
// a picture the server does not have (not taken yet) shows the figure's words instead
const missing = reactive<Record<string, boolean>>({})
async function loadAll() {
  for (const file of shotFiles(props.article.html)) {
    if (urls[file]) continue
    loadShot(file).then((u) => (urls[file] = u)).catch(() => (missing[file] = true))
  }
}
onMounted(loadAll)
watch(() => props.article.id, loadAll)
const html = computed(() => articleHtml(props.article.html, urls, props.helpPath, missing))

function onClick(e: MouseEvent) {
  const link = (e.target as HTMLElement).closest<HTMLElement>('[data-help]')
  if (!link || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return
  e.preventDefault()
  emit('open', link.dataset.help!)
}
</script>

<template>
  <article class="p-4 sm:p-6" data-testid="help-article">
    <p class="text-xs font-semibold uppercase tracking-wide text-primary">{{ article.module }}</p>
    <h2 class="mt-1 text-xl font-semibold tracking-tight sm:text-2xl">{{ article.title }}</h2>
    <p class="mt-1 flex items-center gap-1.5 text-sm text-muted-foreground"><Icon name="ShieldCheck" :size="14" />{{ t('help.who', { who: article.who }) }}</p>
    <!-- eslint-disable-next-line vue/no-v-html -- built by tools/help/build.js from the product's own Markdown (escaped), never from users' input -->
    <div class="help-body mt-3 text-[15px]" @click="onClick" v-html="html" />
    <div v-if="related?.length" class="mt-6 border-t pt-4">
      <p class="mb-2 text-sm font-medium">{{ t('help.seeAlso') }}</p>
      <div class="flex flex-wrap gap-2">
        <Button v-for="r in related" :key="r.id" variant="outline" size="sm" :data-help-related="r.id" @click="emit('open', r.id)"><Icon name="BookOpen" :size="14" />{{ r.title }}</Button>
      </div>
    </div>
  </article>
</template>

<style scoped>
.help-body { line-height: 1.65; }
/* a reading measure: text lines stop at about 70 characters; the pictures keep the column's width */
.help-body :deep(:is(p, li, h2, h3, .note)) { max-width: 70ch; }
.help-body :deep(h2) { font-size: 1.125rem; font-weight: 600; margin: 1.25rem 0 0.4rem; }
.help-body :deep(h3) { font-weight: 600; margin: 1rem 0 0.3rem; }
.help-body :deep(p) { margin: 0.5rem 0; }
.help-body :deep(ol) { list-style: decimal; padding-left: 1.4rem; margin: 0.5rem 0; }
.help-body :deep(ul) { list-style: disc; padding-left: 1.4rem; margin: 0.5rem 0; }
.help-body :deep(li) { margin: 0.25rem 0; }
.help-body :deep(a) { color: hsl(var(--primary)); text-decoration: underline; text-underline-offset: 2px; }
.help-body :deep(code) { font-family: var(--font-mono, ui-monospace); font-size: 0.8125rem; background: hsl(var(--muted)); border-radius: 4px; padding: 1px 4px; }
.help-body :deep(.note) { border-left: 3px solid hsl(var(--primary)); background: hsl(var(--muted) / 0.6); padding: 0.5rem 0.75rem; border-radius: 6px; font-size: 0.875rem; }
.help-body :deep(.mk) { display: inline-grid; place-items: center; width: 21px; height: 21px; border-radius: 9999px; background: #ea580c; color: #fff; font-size: 11px; font-weight: 700; vertical-align: 1px; margin: 0 2px; }
.help-body :deep(.help-shot) { margin: 1rem 0; border: 1px solid hsl(var(--border)); border-radius: 12px; overflow: hidden; background: hsl(var(--muted) / 0.4); }
.help-body :deep(.help-shot img) { display: block; width: 100%; height: auto; min-height: 120px; background: hsl(var(--muted)); }
/* each picture comes in both themes: the one in the app's theme shows (the theme menu, else the system's) */
.help-body :deep(.help-coming) { margin: 0; max-width: none; padding: 2rem 1rem; text-align: center; font-size: 0.875rem; color: hsl(var(--muted-foreground)); }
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
