<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { data, linkOf } from '@/app/data'
import { Icon } from '@/components/ui/icon'
import { INPUT } from '@/app/lib/systemInput'
import Sheet from '@/components/ui/Sheet.vue'

/**
 * A related record: a field-styled button showing its label, and a sheet that searches the related module's
 * own list through the data client, so it works in every data mode: the API when connected, the phone's store
 * on the phone and in sync. Show more loads the next page; Clear when it may be empty. Never a native select. It links by
 * the record's id, or by its uuid when it has none (made on the phone).
 */
type Rec = Record<string, unknown> & { id?: number | string | null; uuid?: string }
const props = withDefaults(
  defineProps<{ modelValue: number | string | null | undefined; module: string; label: string; labelColumn?: string; display?: string | null; placeholder?: string; nullable?: boolean; testid?: string }>(),
  { labelColumn: 'name', display: null, placeholder: '', nullable: false, testid: undefined },
)
const emit = defineEmits<{ 'update:modelValue': [value: number | string | null] }>()
const { t } = useI18n()
const open = ref(false)
const q = ref('')
const rows = ref<Rec[]>([])
const page = ref(1)
const last = ref(1)
const loading = ref(false)
const picked = ref<string | null>(null)
const name = (r: Rec) => String(r[props.labelColumn] ?? r.name ?? r.id)
const shown = computed(() => picked.value ?? props.display ?? (props.modelValue != null && props.modelValue !== '' ? String(props.modelValue) : ''))
watch(() => props.modelValue, () => (picked.value = null))

let timer: ReturnType<typeof setTimeout> | undefined
async function load(p = 1) {
  loading.value = true
  try {
    const res = await data.list<Rec>(props.module, {
      filters: q.value.trim() ? { search: { operator: 'contains', value: q.value.trim() } } : {},
      params: { page: p, per_page: 20, sort: props.labelColumn, order: 'asc' },
    })
    rows.value = p === 1 ? res.data : [...rows.value, ...res.data]
    page.value = p
    last.value = res.meta?.last_page ?? p
  } finally {
    loading.value = false
  }
}
watch(open, (o) => o && void load(1))
watch(q, () => {
  clearTimeout(timer)
  timer = setTimeout(() => void load(1), 250)
})
function pick(r: Rec | null) {
  picked.value = r ? name(r) : ''
  emit('update:modelValue', r ? linkOf(r) : null) // its id, or its uuid when it has none yet
  open.value = false
}
</script>

<template>
  <button type="button" :class="[INPUT, 'press flex items-center justify-between text-left']" :aria-label="label" :data-testid="testid" @click="open = true">
    <span :class="['truncate', !shown && 'text-muted-foreground']">{{ shown || placeholder || t('pickers.choose') }}</span>
    <Icon name="ChevronDown" :size="16" class="shrink-0 text-muted-foreground" />
  </button>
  <Sheet :open="open" :title="label" tall @close="open = false">
    <div class="px-4 pb-4" data-testid="record-sheet">
      <input v-model="q" type="search" :class="INPUT" :placeholder="t('pickers.search')" :aria-label="t('pickers.search')" />
      <div class="mt-2 divide-y" role="listbox" :aria-label="label">
        <button v-for="r in rows" :key="String(r.uuid ?? r.id)" type="button" role="option" :aria-selected="String(linkOf(r)) === String(modelValue)" class="press flex w-full items-center justify-between py-3 text-left text-sm" @click="pick(r)">
          <span class="truncate">{{ name(r) }}</span>
          <Icon v-if="String(linkOf(r)) === String(modelValue)" name="Check" :size="16" class="text-primary" />
        </button>
      </div>
      <p v-if="!loading && !rows.length" class="py-6 text-center text-sm text-muted-foreground">{{ t('pickers.nothingFound') }}</p>
      <button v-if="page < last" type="button" class="press mt-2 w-full py-2 text-sm text-primary" :disabled="loading" @click="load(page + 1)">{{ t('pickers.showMore') }}</button>
      <button v-if="nullable && modelValue != null && modelValue !== ''" type="button" class="press mt-1 w-full py-2 text-sm text-muted-foreground" @click="pick(null)">{{ t('pickers.clear') }}</button>
    </div>
  </Sheet>
</template>
