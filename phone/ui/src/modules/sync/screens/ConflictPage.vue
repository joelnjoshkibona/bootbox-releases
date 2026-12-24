<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { back } from '@/app/lib/nav'
import { decide, refreshState, syncState } from '@/app/sync/sync'
import Btn from '@/components/ui/Btn.vue'
import Empty from '@/components/ui/Empty.vue'
import Header from '@/components/ui/Header.vue'

/**
 * Changed in two places (prototype ConflictPage): the same record was changed here and on the server. Mine and
 * theirs side by side, the fields that differ in bold. Keep mine sends mine again on their version; Use theirs drops
 * mine. Until the user chooses, mine waits; nothing is overwritten.
 */
const { t } = useI18n()
const route = useRoute()
const item = computed(() => syncState.phone.conflicts.find((c) => c.ulid === route.params.ulid))
const HIDDEN = new Set(['id', 'uuid', 'version', 'organization_id', 'created_at', 'updated_at', 'deleted_at', 'created_by_id', 'updated_by_id'])
const show = (v: unknown) => (v === null || v === undefined || v === '' ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v))
const fields = computed(() => {
  const mine = item.value?.mine ?? {}
  const theirs = item.value?.theirs ?? {}
  return [...new Set([...Object.keys(mine), ...Object.keys(theirs)])].filter((k) => !HIDDEN.has(k)).map((k) => ({ key: k, mine: show(mine[k]), theirs: show(theirs[k]), differs: show(mine[k]) !== show(theirs[k]) }))
})
const differing = computed(() => fields.value.filter((f) => f.differs).length)
const label = (k: string) => k.replace(/_id$/, '').replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase())

async function choose(choice: 'keep-mine' | 'use-theirs') {
  if (!item.value) return
  await decide(item.value.ulid, choice)
  toast(choice === 'keep-mine' ? t('phone.sync.keptMine') : t('phone.sync.usedTheirs'), '', 'Check')
  back()
}
onMounted(() => void refreshState().catch(() => undefined))
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('phone.sync.conflictTitle')" pushed hide-search />
    <div v-if="!item" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="Check" :title="t('phone.sync.conflictGone')" /></div>
    <template v-else>
      <div class="scroll min-h-0 flex-1 overflow-y-auto px-4 pb-6 pt-4" data-testid="conflict">
        <div class="flex items-start gap-3 rounded-xl border border-warning/40 bg-warning/10 p-4">
          <Icon name="GitCompare" :size="20" class="mt-0.5 shrink-0 text-warning" />
          <div class="min-w-0"><p class="text-sm font-semibold">{{ item.module }}: {{ item.title }}</p><p class="mt-0.5 text-xs text-muted-foreground">{{ t('phone.sync.conflictText') }}</p></div>
        </div>
        <div class="mt-4 overflow-hidden rounded-xl border bg-card">
          <div class="grid grid-cols-[6.5rem_1fr_1fr] gap-2 border-b bg-muted/40 px-3 py-2 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground"><span></span><span>{{ t('phone.sync.yours') }}</span><span>{{ t('phone.sync.theirs') }}</span></div>
          <div v-for="f in fields" :key="f.key" class="grid grid-cols-[6.5rem_1fr_1fr] gap-2 border-b px-3 py-3 text-sm last:border-0" :data-differs="f.differs || undefined">
            <span class="text-xs text-muted-foreground">{{ label(f.key) }}</span>
            <span :class="['min-w-0 break-words', f.differs && 'font-semibold text-primary']">{{ f.mine }}</span>
            <span :class="['min-w-0 break-words', f.differs && 'font-semibold']">{{ f.theirs }}</span>
          </div>
        </div>
        <p class="mt-2 px-1 text-xs text-muted-foreground">{{ t('phone.sync.differN', { n: differing, of: fields.length }) }}</p>
      </div>
      <div class="shrink-0 border-t bg-background px-4 pt-3" style="padding-bottom: calc(12px + var(--sa-bottom, 0px))">
        <div class="grid grid-cols-2 gap-2"><Btn v="outline" @click="choose('use-theirs')">{{ t('phone.sync.useTheirs') }}</Btn><Btn @click="choose('keep-mine')">{{ t('phone.sync.keepMine') }}</Btn></div>
      </div>
    </template>
  </div>
</template>
