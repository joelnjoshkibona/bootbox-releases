<script setup lang="ts">
import { CodeBlock } from '@/components/app/code-block'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { fieldLabel, fullValue, isLongValue, shortValue, valueText, type ActivityChange } from '@/modules/activity/pages/activity'

/*
 * What an update changed: one row per field with the value before and after. A long value is cut in its cell and
 * shown whole in a code block when the row is expanded. From 640px it is a three column grid; on phones each field is a
 * stacked block with Before above After.
 */
defineProps<{ changes: ActivityChange[] }>()
const { t } = useI18n()

const open = ref<Set<string>>(new Set())
function toggle(field: string) {
  const next = new Set(open.value)
  if (next.has(field)) next.delete(field)
  else next.add(field)
  open.value = next
}
const long = (c: ActivityChange) => isLongValue(valueText(c.old)) || isLongValue(valueText(c.new))
</script>

<template>
  <Card class="overflow-hidden" data-testid="activity-changes">
    <div class="border-b px-4 py-3">
      <h3 class="text-sm font-semibold">{{ t('activity.details.changes') }}</h3>
      <p class="text-xs text-muted-foreground">{{ t('activity.details.changesHint', { n: changes.length }, changes.length) }}</p>
    </div>
    <div class="hidden grid-cols-[10rem_minmax(0,1fr)_minmax(0,1fr)] gap-x-4 border-b px-4 py-2 text-xs font-medium text-muted-foreground sm:grid">
      <span>{{ t('activity.details.field') }}</span><span>{{ t('activity.details.before') }}</span><span>{{ t('activity.details.after') }}</span>
    </div>
    <ul class="divide-y">
      <li v-for="c in changes" :key="c.field" class="px-4 py-3" data-testid="activity-change">
        <div class="grid grid-cols-[minmax(0,1fr)] gap-x-4 gap-y-2 sm:grid-cols-[10rem_minmax(0,1fr)_minmax(0,1fr)] [&>*]:min-w-0">
          <div>
            <p class="break-words text-sm font-medium">{{ fieldLabel(c.field) }}</p>
            <code class="break-all font-mono text-[11px] text-muted-foreground">{{ c.field }}</code>
          </div>
          <div>
            <p class="mb-0.5 text-[11px] text-muted-foreground sm:hidden">{{ t('activity.details.before') }}</p>
            <p v-if="valueText(c.old) === null" class="text-sm italic text-muted-foreground">{{ t('activity.details.empty') }}</p>
            <p v-else class="break-words text-sm text-muted-foreground line-through decoration-muted-foreground/40">{{ shortValue(valueText(c.old)!) }}</p>
          </div>
          <div>
            <p class="mb-0.5 text-[11px] text-muted-foreground sm:hidden">{{ t('activity.details.after') }}</p>
            <p v-if="valueText(c.new) === null" class="text-sm italic text-muted-foreground">{{ t('activity.details.empty') }}</p>
            <p v-else class="break-words text-sm font-medium">{{ shortValue(valueText(c.new)!) }}</p>
          </div>
        </div>
        <template v-if="long(c)">
          <button type="button" class="mt-2 inline-flex items-center gap-1 text-xs text-primary underline-offset-4 hover:underline" :aria-expanded="open.has(c.field)" @click="toggle(c.field)">
            <Icon :name="open.has(c.field) ? 'ChevronUp' : 'ChevronDown'" :size="13" />{{ open.has(c.field) ? t('activity.details.hideFull') : t('activity.details.showFull') }}
          </button>
          <div v-if="open.has(c.field)" class="mt-2 grid gap-2 lg:grid-cols-2 [&>*]:min-w-0">
            <CodeBlock :value="fullValue(c.old).value" :language="fullValue(c.old).language" :label="`${fieldLabel(c.field)}: ${t('activity.details.before')}`" :empty-text="t('activity.details.empty')" :wrap="true" />
            <CodeBlock :value="fullValue(c.new).value" :language="fullValue(c.new).language" :label="`${fieldLabel(c.field)}: ${t('activity.details.after')}`" :empty-text="t('activity.details.empty')" :wrap="true" />
          </div>
        </template>
      </li>
    </ul>
  </Card>
</template>
