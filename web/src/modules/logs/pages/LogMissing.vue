<script setup lang="ts">
import { Skeleton } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import type { RouteLocationRaw } from 'vue-router'
import { useRouter } from 'vue-router'
import type { LogFailure } from '@/modules/logs/pages/useLogRecord'

// What a Logs details page shows instead of a record: the loading skeleton, or why there is none, with a way back.
defineProps<{ failed: LogFailure; back: RouteLocationRaw }>()
const { t } = useI18n()
const router = useRouter()
</script>

<template>
  <div v-if="failed !== null" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center" data-testid="log-missing">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon :name="failed === 403 ? 'Lock' : 'FileX'" :size="22" class="text-muted-foreground" /></span>
    <h2 class="text-lg font-semibold">{{ failed === 403 ? t('logs.details.forbidden') : failed === 404 ? t('logs.details.notFound') : t('logs.details.failed') }}</h2>
    <p class="text-sm text-muted-foreground">{{ failed === 403 ? t('logs.details.forbiddenHelp') : failed === 404 ? t('logs.details.notFoundHelp') : t('logs.loadFailed') }}</p>
    <Button class="mt-2" variant="outline" @click="router.push(back)"><Icon name="ArrowLeft" :size="14" />{{ t('logs.details.all') }}</Button>
  </div>
  <div v-else class="page-detail grid gap-4" role="status" :aria-label="t('logs.details.loading')">
    <Skeleton class="h-6 w-64" /><Skeleton class="h-11 w-96 max-w-full" /><Skeleton class="h-40 w-full" />
  </div>
</template>
