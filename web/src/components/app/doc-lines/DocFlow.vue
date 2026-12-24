<script setup lang="ts">
import { StatusPill, resolveStatusMap, type StatusMap } from '@/components/app/status-pill'
import { Icon } from '@/components/ui/icon'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * DocFlow: a document's lifecycle as steps of its workflow statuses: the main road (`path`), the step it is
 * on (`status`), and a side exit (`exits`: canceled, expired) shown as its pill once reached. Labels come from the
 * module's status map, so every step reads like its StatusPill.
 */
const props = withDefaults(defineProps<{ status: string; path: string[]; map?: StatusMap | string; exits?: string[] }>(), { map: undefined, exits: () => [] })
const { t, te } = useI18n()

const exited = computed(() => props.exits.includes(props.status))
const label = (code: string) => {
  const key = resolveStatusMap(props.map)?.[code]?.label
  return key ? (te(key) ? t(key) : key) : code
}
const steps = computed(() => {
  const at = props.path.indexOf(props.status)
  return props.path.map((code, i) => ({
    code,
    label: label(code),
    state: exited.value ? (i === 0 ? 'done' : 'off') : i < at ? 'done' : i === at ? 'now' : 'next',
  }))
})
</script>

<template>
  <ol class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-2 text-xs" :aria-label="t('docLines.flow.label')" data-doc-flow>
    <template v-for="(st, i) in steps" :key="st.code">
      <li v-if="i" aria-hidden="true" class="h-px w-4 bg-border"></li>
      <li :class="['inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1', st.state === 'now' ? 'border-primary bg-primary/10 font-medium text-foreground' : st.state === 'done' ? 'text-foreground' : 'text-muted-foreground', st.state === 'off' && 'opacity-50']" :aria-current="st.state === 'now' ? 'step' : undefined">
        <Icon :name="st.state === 'done' ? 'CircleCheck' : st.state === 'now' ? 'CircleDot' : 'Circle'" :size="12" :class="st.state === 'now' ? 'text-primary' : st.state === 'done' ? 'text-success' : ''" />{{ st.label }}
      </li>
    </template>
    <template v-if="exited">
      <li aria-hidden="true" class="h-px w-4 bg-border"></li>
      <li><StatusPill :status="status" :map="map" /></li>
    </template>
  </ol>
</template>
