<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { cn } from '@/app/lib/utils'
import { computed, onBeforeUnmount, reactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { FTYPE, fmtSize, useMediaSource, useMediaStore, type FileKind, type MediaAccept, type MediaItem } from '@/components/app/media/media'
import MediaThumb from '@/components/app/media/MediaThumb.vue'

// Pick files already uploaded to this organization: searchable grid, type chips, single or multi.
const props = withDefaults(defineProps<{ open?: boolean; multiple?: boolean; accept?: MediaAccept; max?: number }>(), { open: false, multiple: false, accept: 'any', max: 1 })
const emit = defineEmits<{ 'update:open': [value: boolean]; pick: [ids: string[]] }>()

const { t } = useI18n()
const source = useMediaSource()
const store = useMediaStore(source)
const M = reactive<{ q: string; type: FileKind | 'all'; sel: string[]; rows: MediaItem[]; loading: boolean; failed: boolean }>({ q: '', type: 'all', sel: [], rows: [], loading: false, failed: false })

let ctrl: AbortController | null = null
let timer: ReturnType<typeof setTimeout> | null = null

function fetchRows() {
  ctrl?.abort()
  const mine = (ctrl = new AbortController())
  M.loading = true
  M.failed = false
  source
    .list({ search: M.q.trim(), accept: props.accept }, mine.signal)
    .then((rows) => {
      if (mine !== ctrl) return
      rows.forEach((r) => store.remember(r))
      M.rows = rows
      M.loading = false
    })
    .catch(() => {
      if (mine !== ctrl) return
      M.loading = false
      M.failed = true
    })
}

watch(
  () => props.open,
  (v) => {
    if (!v) return
    M.q = ''
    M.sel = []
    M.type = props.accept === 'image' ? 'image' : props.accept === 'pdf' ? 'pdf' : 'all'
    fetchRows()
  },
  { immediate: true },
)
watch(
  () => M.q,
  () => {
    if (!props.open) return
    if (timer) clearTimeout(timer)
    timer = setTimeout(fetchRows, 300)
  },
)
onBeforeUnmount(() => {
  ctrl?.abort()
  if (timer) clearTimeout(timer)
})

const list = computed(() => M.rows.filter((m) => (M.type === 'all' || m.type === M.type) && (props.accept === 'any' || m.type === props.accept) && (!M.q.trim() || m.name.toLowerCase().includes(M.q.trim().toLowerCase()))))
const types = computed(() => [{ value: 'all' as const, label: t('media.all') }, ...(Object.keys(FTYPE) as FileKind[]).filter((k) => props.accept === 'any' || k === props.accept).map((value) => ({ value, label: t(`media.types.${value}`) }))])

function toggle(m: MediaItem) {
  if (!props.multiple) {
    M.sel = [m.id]
    return
  }
  const i = M.sel.indexOf(m.id)
  if (i >= 0) M.sel.splice(i, 1)
  else if (M.sel.length < props.max) M.sel.push(m.id)
}
</script>

<template>
  <AppDialog :open="open" :title="t('media.library')" :description="multiple ? t('media.libraryPickMany', { n: max }) : t('media.libraryPickOne')" @update:open="emit('update:open', $event)">
    <div class="grid gap-2">
      <div class="relative">
        <Icon name="Search" :size="14" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
        <Input v-model="M.q" class="pl-8" :placeholder="t('media.searchFiles')" />
      </div>
      <div v-if="types.length > 2" class="flex flex-wrap gap-1.5">
        <button v-for="ty in types" :key="ty.value" type="button" :aria-pressed="M.type === ty.value" :class="cn('h-7 rounded-full border px-3 text-xs font-medium', M.type === ty.value ? 'border-primary bg-primary/10' : 'text-muted-foreground hover:bg-accent')" @click="M.type = ty.value">{{ ty.label }}</button>
      </div>
    </div>
    <div class="grid max-h-[50vh] grid-cols-2 gap-2 overflow-y-auto overscroll-contain p-0.5 sm:grid-cols-3" role="listbox" :aria-multiselectable="multiple" :aria-label="t('media.files')" :aria-busy="M.loading">
      <template v-if="M.loading && !M.rows.length">
        <div v-for="n in 6" :key="n" class="grid gap-1.5 rounded-lg border p-1.5"><div class="aspect-[4/3] w-full animate-pulse rounded-lg bg-muted/70"></div><div class="h-3 w-3/4 animate-pulse rounded bg-muted/70"></div></div>
      </template>
      <div v-else-if="M.failed" class="col-span-full flex h-32 flex-col items-center justify-center gap-2 text-center text-sm text-muted-foreground">
        <Icon name="WifiOff" :size="24" class="text-muted-foreground/60" />{{ t('media.loadFailed') }}
        <Button size="sm" variant="outline" @click="fetchRows"><Icon name="RotateCw" :size="13" />{{ t('media.retry') }}</Button>
      </div>
      <template v-else>
        <button v-for="m in list" :key="m.id" type="button" role="option" :aria-selected="M.sel.includes(m.id)" :class="cn('relative grid gap-1.5 rounded-lg border p-1.5 text-left transition-colors', M.sel.includes(m.id) ? 'border-primary ring-2 ring-primary/30' : 'hover:bg-muted/50')" @click="toggle(m)">
          <MediaThumb :m="m" /><span class="truncate px-0.5 text-xs font-medium">{{ m.name }}</span><span class="px-0.5 text-[11px] text-muted-foreground">{{ fmtSize(m.size) }}</span>
          <span v-if="M.sel.includes(m.id)" class="absolute right-2.5 top-2.5 grid h-5 w-5 place-items-center rounded-full bg-primary text-primary-foreground shadow"><Icon name="Check" :size="12" /></span>
        </button>
        <p v-if="!list.length" class="col-span-full flex h-32 flex-col items-center justify-center gap-1 text-center text-sm text-muted-foreground"><Icon name="FolderSearch" :size="24" class="text-muted-foreground/60" />{{ t('media.noMatch') }}</p>
      </template>
    </div>
    <template #footer>
      <Button :disabled="!M.sel.length" @click="emit('pick', [...M.sel])"><Icon name="Check" :size="14" />{{ M.sel.length > 1 ? t('media.useFiles', { n: M.sel.length }) : t('media.useFile') }}</Button>
    </template>
  </AppDialog>
</template>
