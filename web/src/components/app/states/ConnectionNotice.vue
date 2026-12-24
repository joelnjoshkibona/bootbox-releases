<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { check, connection } from '@/app/lib/connection'
import { cn } from '@/app/lib/utils'
import { useI18n } from 'vue-i18n'

/**
 * No connection: shown in place of a page that never got an answer from the API.
 * - `page`: the page got no answer since it opened, so it shows this instead of empty lists and zero totals. It opens
 *   the page by itself when the connection is back; Retry asks at once.
 * - `banner`: the page loaded before the connection went; what it shows stays, and this says it may be out of date and
 *   that nothing can be saved until the connection is back.
 */
defineProps<{ variant: 'page' | 'banner'; class?: string }>()
const { t } = useI18n()
</script>

<template>
  <div v-if="variant === 'page'" :class="cn('grid place-items-center rounded-xl border border-dashed bg-card/50 px-6 py-14 text-center', $props.class)" role="alert">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted text-muted-foreground"><Icon name="WifiOff" :size="22" /></span>
    <h3 class="mt-4 text-lg font-semibold">{{ t('connection.title') }}</h3>
    <p class="mt-1 max-w-sm text-sm text-muted-foreground">{{ t('connection.page') }}</p>
    <Button class="mt-5" variant="outline" :disabled="connection.checking" @click="check"><Icon name="RotateCw" :class="connection.checking && 'animate-spin'" />{{ t('connection.retry') }}</Button>
  </div>
  <div v-else :class="cn('flex items-center gap-2 rounded-lg border bg-muted/60 px-3 py-2 text-xs', $props.class)" role="status">
    <Icon name="WifiOff" :size="14" class="shrink-0 text-muted-foreground" />
    <p class="min-w-0 flex-1">{{ t('connection.banner') }}</p>
    <button type="button" class="shrink-0 font-medium text-primary disabled:opacity-50" :disabled="connection.checking" @click="check">{{ t('connection.retry') }}</button>
  </div>
</template>
