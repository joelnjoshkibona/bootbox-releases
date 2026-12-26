<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { DATA_MODE } from '@/app/data'
import { go } from '@/app/lib/nav'
import { refreshState, syncState } from './sync'
import { ago } from './when'

/**
 * Home's sync line (prototype SyncLine): where the data is and how fresh it is. Sync mode: when it last synced, how
 * many changes wait, how many couldn't be sent. On the phone: the date of the last backup. Taps open the Sync page.
 */
const { t } = useI18n()
const p = computed(() => syncState.phone)
const trouble = computed(() => p.value.conflicts.length + p.value.refused.length)
const warn = computed(() => p.value.waiting.length > 0 || trouble.value > 0)
const title = computed(() => (DATA_MODE === 'phone' ? t('phone.sync.allOnPhone') : syncState.running ? t('phone.sync.syncing') : p.value.last_synced_at ? t('phone.sync.lastSynced', { when: ago(p.value.last_synced_at, t) }) : t('phone.sync.notSyncedYet')))
const sub = computed(() => {
  if (DATA_MODE === 'phone') return p.value.last_backup_at ? t('phone.sync.lastBackup', { when: ago(p.value.last_backup_at, t) }) : t('phone.sync.noBackupYet')
  const parts = [p.value.waiting.length ? t('phone.sync.waitingN', { n: p.value.waiting.length }, p.value.waiting.length) : t('phone.sync.nothingWaiting')]
  if (trouble.value) parts.push(t('phone.sync.troubleN', { n: trouble.value }, trouble.value))
  return parts.join(' · ')
})
onMounted(() => void refreshState().catch(() => undefined))
</script>

<template>
  <button v-if="DATA_MODE !== 'connected'" type="button" class="press rise mt-3 flex w-full items-center gap-3 rounded-xl border bg-card px-3.5 py-2.5 text-left" data-testid="sync-line" @click="go('/sync')">
    <span :class="['grid h-8 w-8 shrink-0 place-items-center rounded-md', warn ? 'bg-warning/15 text-warning' : 'bg-primary/10 text-primary']"><Icon :name="DATA_MODE === 'phone' ? 'Smartphone' : syncState.running ? 'RefreshCw' : 'Cloud'" :size="17" :class="syncState.running && 'animate-spin'" /></span>
    <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ title }}</span><span class="block break-words text-xs text-muted-foreground">{{ sub }}</span></span>
    <Icon name="ChevronRight" :size="18" class="text-muted-foreground" />
  </button>
</template>
