<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter, type RouteLocationRaw } from 'vue-router'

/**
 * Back on every record page (Bootbox prototype parts_nav.js), first in the breadcrumb. DetailsPanelHeader shows it
 * by default from its first crumb; a page may fill its #back slot instead. ?back= when the page was opened from
 * somewhere else, otherwise the record's list (`fallback`); never router.back() (a pasted link has no history).
 */
const props = defineProps<{ fallback: RouteLocationRaw; label: string }>()
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const to = computed<RouteLocationRaw>(() => (typeof route.query.back === 'string' && route.query.back.startsWith('/') ? route.query.back : props.fallback))
</script>

<template>
  <button type="button" class="-ml-1.5 mr-1.5 inline-flex h-7 items-center gap-1 rounded-md border bg-card px-2 text-xs font-medium text-foreground shadow-sm hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" :aria-label="t('modulePage.backTo', { label })" @click="router.push(to)"><Icon name="ArrowLeft" :size="14" />{{ t('modulePage.back') }}</button>
</template>
