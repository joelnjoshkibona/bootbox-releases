<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { BatchController } from '@/components/app/list-card/useBatch'

/*
 * Batch bar (prototype BatchBar): takes the toolbar's place while batch mode is on. Done, the count ("2 ticked" or
 * "All 340 that match"), Tick this page, All N that match, Clear, then the actions: two shown, the rest under More. On a
 * phone the actions sit in a bar fixed at the bottom (the first action and More); the card leaves room for it.
 */
const props = defineProps<{ b: BatchController }>()
const { t } = useI18n()
const shown = computed(() => props.b.actions.slice(0, 2))
const extra = computed(() => props.b.actions.slice(2))
const phoneExtra = computed(() => props.b.actions.slice(1))
const items = (list: BatchController['actions']): MenuItem[] => list.map((a) => ({ id: a.key, label: a.label, icon: a.icon }))
const runKey = (it: MenuItem) => {
  const a = props.b.actions.find((x) => x.key === it.id)
  if (a) void props.b.run(a)
}
const countText = computed(() => (props.b.all ? t('batch.allCount', { n: props.b.total }) : t('batch.ticked', { n: props.b.ids.length })))
const busy = computed(() => !props.b.count || props.b.running)
</script>

<template>
  <div class="flex flex-wrap items-center gap-x-2 gap-y-2" data-testid="batch-bar">
    <Button variant="outline" size="sm" data-testid="batch-done" @click="b.stop()"><Icon name="Check" :size="14" />{{ t('batch.done_') }}</Button>
    <span class="tnum text-sm font-medium" role="status" data-testid="batch-count">{{ countText }}</span>
    <Button v-if="!b.all" variant="ghost" size="sm" data-testid="batch-page" @click="b.tickPage()">{{ t('batch.tickPage') }}</Button>
    <Button v-if="!b.all" variant="ghost" size="sm" data-testid="batch-all" @click="b.selectAll()">{{ t('batch.allMatch', { n: b.total }) }}</Button>
    <Button v-if="b.all || b.ids.length" variant="ghost" size="sm" class="text-muted-foreground" data-testid="batch-clear" @click="b.clear()">{{ t('batch.clear') }}</Button>
    <div class="ml-auto hidden items-center gap-1.5 sm:flex">
      <DropdownMenu v-if="extra.length" :items="items(extra)" align="end" @select="runKey">
        <template #trigger><Button variant="outline" size="sm" :disabled="busy">{{ t('batch.more') }}<Icon name="ChevronDown" :size="14" /></Button></template>
      </DropdownMenu>
      <Button v-for="(a, i) in shown" :key="a.key" size="sm" :variant="a.danger ? 'outline' : i === shown.length - 1 ? 'default' : 'outline'" :class="a.danger && 'text-destructive'" :disabled="busy" :data-testid="`batch-action-${a.key}`" @click="b.run(a)"><Icon v-if="a.icon" :name="b.running ? 'LoaderCircle' : a.icon" :size="14" :class="b.running && 'animate-spin'" />{{ a.label }}</Button>
    </div>
    <Teleport to="body">
      <div class="fixed inset-x-0 bottom-0 z-40 border-t bg-background px-3 pt-3 shadow-[0_-4px_12px_rgba(0,0,0,.08)] sm:hidden" style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px))" data-testid="batch-bar-phone">
        <div class="flex items-center gap-2">
          <span class="tnum mr-auto text-sm font-medium">{{ countText }}</span>
          <DropdownMenu v-if="phoneExtra.length" :items="items(phoneExtra)" align="end" @select="runKey">
            <template #trigger><Button variant="outline" size="sm" :disabled="busy">{{ t('batch.more') }}</Button></template>
          </DropdownMenu>
          <Button v-if="b.actions[0]" size="sm" :variant="b.actions[0].danger ? 'outline' : 'default'" :class="['min-h-8 min-w-0 max-w-[13rem] !h-auto !whitespace-normal py-1', b.actions[0].danger && 'text-destructive']" :disabled="busy" @click="b.run(b.actions[0])"><span class="min-w-0 break-words">{{ b.actions[0].label }}</span></Button>
        </div>
      </div>
    </Teleport>
  </div>
</template>
