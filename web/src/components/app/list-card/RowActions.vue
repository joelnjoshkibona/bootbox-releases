<script setup lang="ts" generic="Row">
import type { DeclaredRowAction } from '@/app/extensions'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Tooltip } from '@/components/ui/tooltip'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * A row's buttons: the list's own and the ones other modules declare for it (useDeclaredList), each an icon with its
 * label as the tooltip and, with the row's name, as its accessible name. A row with none keeps the column's width.
 */
const props = defineProps<{ actions: DeclaredRowAction<Row>[]; row: Row; name?: string; list: { refresh: () => void } }>()
const { t } = useI18n()
const shown = computed(() => props.actions.filter((a) => !a.shown || a.shown(props.row)))
</script>

<template>
  <span class="inline-flex items-center gap-0.5" data-testid="row-actions">
    <Tooltip v-for="a in shown" :key="a.key" :content="t(a.label)" side="left">
      <Button variant="ghost" size="icon-sm" :aria-label="!name ? t(a.label) : a.named ? t(a.named, { name }) : `${t(a.label)}: ${name}`" :data-action="a.key" @click.stop="a.run(row, list)"><Icon :name="a.icon" :size="15" /></Button>
    </Tooltip>
    <span v-if="!shown.length" class="inline-block w-8"></span>
  </span>
</template>
