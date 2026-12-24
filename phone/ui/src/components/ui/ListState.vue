<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import Empty from './Empty.vue'
import { useReference } from '@/app/lib/useReference'

/**
 * What a list shows besides its rows: skeleton cards while it loads, a failure card with Try again, or an Empty with
 * the list's own words. Put the rows in the slot; it shows when there are some.
 */
const props = defineProps<{ loading: boolean; failed: boolean; empty: boolean; emptyIcon?: string; emptyTitle: string; emptyText?: string; failedText?: string; skeletons?: number; skeletonHeight?: string }>()
defineEmits<{ retry: [] }>()
const { t } = useI18n()
const reference = useReference(() => props.failed)
</script>

<template>
  <div v-if="loading && empty" class="space-y-3"><div v-for="i in skeletons ?? 5" :key="i" class="skel rounded-xl" :class="skeletonHeight ?? 'h-[60px]'"></div></div>
  <div v-else-if="failed && empty" class="flex items-center justify-between rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive" role="alert">
    <span>{{ failedText ?? t('phone.common.loadFailed') }}<span v-if="reference" class="block text-xs">{{ reference }}</span></span>
    <button type="button" class="press h-8 px-2 font-semibold underline" @click="$emit('retry')">{{ t('phone.common.retry') }}</button>
  </div>
  <Empty v-else-if="empty" :icon="emptyIcon" :title="emptyTitle" :text="emptyText" />
  <slot v-else />
</template>
