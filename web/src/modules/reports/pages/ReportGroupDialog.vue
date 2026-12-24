<script setup lang="ts">
import { intl } from '@/app/i18n'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Switch } from '@/components/ui/switch'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { groupFields, type ReportDefinition } from '@/modules/reports/pages/report'

/*
 * Group (prototype's group dialog): no grouping, or by one field the report groups by, each choice showing how
 * many groups it makes over the view (the server counts them); optionally start folded (only the subtotals). Grouping
 * never hides rows; filters do.
 */
const props = defineProps<{ open: boolean; def: ReportDefinition; group: string; folded: boolean; counts: Record<string, number> | null; rows: number }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; apply: [value: { group: string; folded: boolean }] }>()
const { t } = useI18n()

const pick = ref(props.group)
const fold = ref(props.folded)
watch(() => props.open, (o) => {
  if (!o) return
  pick.value = props.group
  fold.value = props.folded
})
const label = (key: string) => props.def.fields.find((f) => f.key === key)?.label ?? key
const apply = () => emit('apply', { group: pick.value, folded: !!pick.value && fold.value })
</script>

<template>
  <AppDialog :open="open" :title="t('reports.group.title')" :description="t('reports.group.text')" @update:open="emit('update:open', $event)">
    <div class="grid gap-1.5" role="radiogroup" :aria-label="t('reports.group.by')" data-testid="group-dialog">
      <button type="button" role="radio" :aria-checked="!pick" :class="['flex items-center gap-3 rounded-lg border px-3 py-2.5 text-left text-sm', !pick ? 'border-primary bg-primary/5' : 'hover:bg-accent']" @click="pick = ''">
        <span :class="['grid h-4 w-4 shrink-0 place-items-center rounded-full border', !pick ? 'border-primary' : 'border-input']"><span v-if="!pick" class="h-2 w-2 rounded-full bg-primary" /></span>
        {{ t('reports.group.none') }}
        <span class="ml-auto text-xs text-muted-foreground tnum">{{ t('reports.group.oneRowEach', { n: rows.toLocaleString(intl()) }) }}</span>
      </button>
      <button v-for="f in groupFields(def)" :key="f.key" type="button" role="radio" :aria-checked="pick === f.key" :data-testid="`group-by-${f.key}`" :class="['flex items-center gap-3 rounded-lg border px-3 py-2.5 text-left text-sm', pick === f.key ? 'border-primary bg-primary/5' : 'hover:bg-accent']" @click="pick = f.key">
        <span :class="['grid h-4 w-4 shrink-0 place-items-center rounded-full border', pick === f.key ? 'border-primary' : 'border-input']"><span v-if="pick === f.key" class="h-2 w-2 rounded-full bg-primary" /></span>
        <span class="min-w-0 truncate">{{ t('reports.group.byField', { field: f.label.toLowerCase() }) }}</span>
        <span class="ml-auto shrink-0 text-xs text-muted-foreground tnum">{{ counts && counts[f.key] !== undefined ? t('reports.group.groups', { n: counts[f.key].toLocaleString(intl()) }, counts[f.key]) : '…' }}</span>
      </button>
    </div>
    <label v-if="pick" class="mt-3 flex items-center gap-2 text-sm"><Switch v-model="fold" :aria-label="t('reports.group.foldedAria')" />{{ t('reports.group.folded') }}</label>
    <template #footer>
      <Button data-testid="group-apply" @click="apply">{{ pick ? t('reports.group.apply', { field: label(pick).toLowerCase() }) : t('reports.group.applyNone') }}</Button>
    </template>
  </AppDialog>
</template>
