<script setup lang="ts">
import { BrandMark } from '@/components/app/brand'
import { buttonVariants } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * Get the app (prototype AuthView, getapp): the page the owner shares and the app's update banner opens. The newest
 * active release from GET /mobile/release/latest (public); without one, or with downloads switched off, it says the app
 * isn't available yet instead of a dead button.
 */
interface Release {
  version: string
  downloads_enabled: boolean
  apk: { download_url: string; file_size: number } | null
}

const { t } = useI18n()
const release = ref<Release | null>(null)
const state = ref<'loading' | 'ready' | 'none'>('loading')
const steps = computed(() => [t('getApp.step1'), t('getApp.step2'), t('getApp.step3', { product: t('shell.brand') })])
/** Whole megabytes, as the prototype shows them (15 MB). */
const size = computed(() => (release.value?.apk ? `${Math.max(1, Math.round(release.value.apk.file_size / 1048576))} MB` : ''))

onMounted(async () => {
  try {
    const r = payload<Release>(await api('/mobile/release/latest'))
    release.value = r
    state.value = r.downloads_enabled && r.apk ? 'ready' : 'none'
  } catch {
    state.value = 'none'
  }
})
</script>

<template>
  <div class="grid gap-5">
    <span class="grid h-16 w-16 place-items-center rounded-[14px] bg-primary text-primary-foreground shadow-sm" :aria-label="t('getApp.icon', { product: t('shell.brand') })"><BrandMark :size="29" /></span>
    <div>
      <h1 class="text-2xl font-semibold tracking-tight">{{ t('getApp.title', { product: t('shell.brand') }) }}</h1>
      <p class="mt-1 text-sm text-muted-foreground">{{ t('getApp.subtitle') }}</p>
    </div>
    <div v-if="state === 'ready' && release?.apk" class="grid gap-2">
      <a :href="release.apk.download_url" :class="[buttonVariants(), '!h-10']"><Icon name="Download" :size="16" />{{ t('getApp.download') }}</a>
      <p class="text-xs text-muted-foreground tnum">{{ t('getApp.version', { version: release.version, size }) }}</p>
    </div>
    <p v-else-if="state === 'none'" class="flex items-start gap-2 rounded-md border bg-muted/40 p-3 text-sm text-muted-foreground" role="status"><Icon name="Clock" :size="15" class="mt-0.5 shrink-0" />{{ t('getApp.notYet') }}</p>
    <div v-else class="h-10 animate-pulse rounded-md bg-muted" :aria-label="t('getApp.loading')" />
    <ol class="grid gap-3 text-sm">
      <li v-for="(step, i) in steps" :key="i" class="flex items-start gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold text-primary tnum">{{ i + 1 }}</span><span class="pt-0.5">{{ step }}</span></li>
    </ol>
    <RouterLink :to="{ name: 'login' }" class="justify-self-start text-sm font-medium text-primary underline-offset-4 hover:underline"><Icon name="ArrowLeft" :size="14" class="mr-1 inline" />{{ t('getApp.back') }}</RouterLink>
  </div>
</template>
