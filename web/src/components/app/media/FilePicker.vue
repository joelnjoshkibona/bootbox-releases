<script setup lang="ts" generic="V extends string | string[] | File | File[] | null = string | string[]">
import { useAuthStore } from '@/app/stores/auth'
import { Meter } from '@/components/app/motion'
import { backend } from '@/app/backend'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Tooltip } from '@/components/ui/tooltip'
import { cn } from '@/app/lib/utils'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { acceptAttrFor, fmtSize, MediaUploadError, saveMedia, typeOfName, uploadKindOf, useMediaSource, useMediaStore, useUploads, type FileKind, type MediaAccept, type MediaItem, type UploadKind } from '@/components/app/media/media'
import MediaViewer from '@/components/app/media/MediaViewer.vue'
import MediaLibraryDialog from '@/components/app/media/MediaLibraryDialog.vue'
import MediaThumb from '@/components/app/media/MediaThumb.vue'
import { useFieldControl } from '@/components/ui/field/context'

// One component for single and multiple files. Sources: Upload (drop, browse, paste, camera on
// phones) or the Media library. Uploads go to Media at once; the field holds media ids. `kinds` limits the choice to a
// list of pdf / image / doc / sheet; `library` false hides the Media library (shown by default to users with Media.list,
// who may browse it); an upload goes to POST /media/attach, which any member may use for a form; `viewable` false hides Preview and Download.
// A file question uses all three with the respondent's source (provideMediaSource) and holds response_file uuids.
// `local` keeps the chosen file in the page (v-model is the File, or Files; no upload, no Media library, no
// Download): an import, or a file the form sends with its own request. `extensions` takes only those endings (['csv']):
// the browse filter, the limits line, a refusal when another is dropped or pasted, and no camera. Inside a Field
// the drop zone is marked aria-invalid and described by the Field's error.
const props = withDefaults(
  defineProps<{ modelValue?: V; local?: boolean; extensions?: string[]; multiple?: boolean; accept?: MediaAccept; kinds?: UploadKind[]; library?: boolean | 'auto'; viewable?: boolean; maxSize?: number; maxFiles?: number; label?: string; required?: boolean; help?: string }>(),
  { multiple: false, accept: 'any', library: 'auto', viewable: true, maxSize: 10, maxFiles: 5 },
)
const emit = defineEmits<{ 'update:modelValue': [value: V] }>()
const send = (v: string | string[] | File | File[] | null) => emit('update:modelValue', v as V)
const auth = useAuthStore()
/* the Media library is for users who may browse it; anyone may attach a file to a form they fill (POST /media/attach) */
const showLibrary = computed(() => !props.local && (props.library === 'auto' ? backend().capabilities.media && auth.can('Media.list') : props.library))

const { t } = useI18n()
const source = useMediaSource()
const store = useMediaStore(source)

interface UploadItem {
  key: string
  name: string
  size: number
  type: FileKind
  url: string | null
  progress: number
  state: 'uploading' | 'failed'
  error: string
  retryable: boolean
  file: File
  ctrl: AbortController | null
}

const F = reactive<{ drag: boolean; items: UploadItem[]; lib: boolean; preview: MediaItem | null; local: File | null }>({ drag: false, items: [], lib: false, preview: null, local: null })
// the form this picker is in may not save while one of its files is still uploading
const uploads = useUploads()
watch(
  () => F.items.filter((i) => i.state === 'uploading').length,
  (now, before = 0) => uploads && (uploads.busy += now - before),
  { immediate: true },
)
onBeforeUnmount(() => uploads && (uploads.busy -= F.items.filter((i) => i.state === 'uploading').length))
const values = computed<(string | File)[]>(() => (props.multiple ? (Array.isArray(props.modelValue) ? props.modelValue : []) : props.modelValue && !Array.isArray(props.modelValue) ? [props.modelValue] : []))
const ids = computed<string[]>(() => (props.local ? [] : values.value.filter((v): v is string => typeof v === 'string')))
watch(ids, (list) => list.forEach((id) => store.load(id)), { immediate: true })
const files = computed(() => ids.value.map((id) => ({ id, entry: store.items[id] })))
/* local mode: the chosen files, each with this device's preview address */
const urls = new WeakMap<File, string>()
const localFiles = computed(() =>
  props.local
    ? values.value
        .filter((v): v is File => v instanceof File)
        .map((file) => {
          const type = typeOfName(file.name, file.type)
          if (type === 'image' && !urls.has(file)) urls.set(file, URL.createObjectURL(file))
          return { file, name: file.name, size: file.size, type, url: urls.get(file) ?? null }
        })
    : [],
)

const endings = computed(() => (props.extensions ?? []).map((e) => `.${e.replace(/^\./, '').toLowerCase()}`))
const acceptAttr = computed(() => (endings.value.length ? endings.value.join(',') : props.kinds?.length ? acceptAttrFor(props.kinds) : { image: 'image/*', pdf: '.pdf', any: undefined }[props.accept]))
const acceptText = computed(() => (endings.value.length ? endings.value.join(', ') : props.kinds?.length ? props.kinds.map((k) => t(`media.kinds.${k}`)).join(', ') : t(`media.accept.${props.accept}`)))
const cameraOk = computed(() => !endings.value.length && (props.kinds?.length ? props.kinds.includes('image') : props.accept === 'image' || props.accept === 'any'))
const uploading = computed(() => F.items.filter((i) => i.state === 'uploading').length)
const held = computed(() => ids.value.length + localFiles.value.length)
const room = computed(() => (props.multiple ? props.maxFiles - held.value - uploading.value : held.value || uploading.value ? 0 : 1))
const field = useFieldControl()
const input = ref<HTMLInputElement | null>(null)
const cam = ref<HTMLInputElement | null>(null)
let seq = 0

function setIds(list: string[]) {
  send(props.multiple ? list : (list[list.length - 1] ?? ''))
}

function addFiles(fileList: FileList | File[] | null) {
  let list = Array.from(fileList ?? [])
  if (!props.multiple) list = list.slice(0, 1)
  const free = room.value
  list.forEach((file, i) => {
    const type = typeOfName(file.name, file.type)
    const it = reactive<UploadItem>({ key: `up${++seq}`, name: file.name, size: file.size, type, url: type === 'image' ? URL.createObjectURL(file) : null, progress: 0, state: 'uploading', error: '', retryable: true, file, ctrl: null })
    const refuse = (error: string) => Object.assign(it, { state: 'failed', error, retryable: false })
    const kind = uploadKindOf(file.name)
    if (endings.value.length && !endings.value.some((e) => file.name.toLowerCase().endsWith(e))) refuse(t('media.errKinds', { allowed: acceptText.value }))
    else if (props.kinds?.length && (!kind || !props.kinds.includes(kind))) refuse(t('media.errKinds', { allowed: acceptText.value }))
    else if (!props.kinds?.length && props.accept === 'image' && type !== 'image') refuse(t('media.errNotImage', { allowed: acceptText.value }))
    else if (!props.kinds?.length && props.accept === 'pdf' && type !== 'pdf') refuse(t('media.errOnlyPdf'))
    else if (file.size > props.maxSize * 1048576) refuse(t('media.errTooLarge', { size: fmtSize(file.size), max: props.maxSize }))
    else if (props.multiple && i >= free) refuse(t('media.errTooMany', { n: props.maxFiles }))
    F.items.push(it)
    if (it.state === 'uploading') run(it)
  })
}

function run(it: UploadItem) {
  if (props.local) {
    const kept = localFiles.value.map((l) => l.file)
    send(props.multiple ? [...kept, it.file] : it.file)
    drop(it)
    return
  }
  Object.assign(it, { state: 'uploading', error: '', progress: 0, ctrl: new AbortController() })
  source
    .upload(it.file, (p) => (it.progress = Math.min(100, p)), it.ctrl!.signal)
    .then((m) => {
      store.remember({ ...m, url: m.url ?? it.url, unattached: true })
      setIds(props.multiple ? [...ids.value, m.id] : [m.id])
      drop(it, false)
    })
    .catch((e: unknown) => {
      if (e instanceof DOMException && e.name === 'AbortError') return
      const retryable = e instanceof MediaUploadError ? e.retryable : true
      Object.assign(it, { state: 'failed', error: (e instanceof Error && e.message) || t('media.errUpload'), retryable, ctrl: null })
    })
}

function drop(it: UploadItem, revoke = true) {
  it.ctrl?.abort()
  if (revoke && it.url) URL.revokeObjectURL(it.url)
  const i = F.items.indexOf(it)
  if (i >= 0) F.items.splice(i, 1)
}

function retry(it: UploadItem) {
  if (it.retryable) run(it)
}

function removeLocal(file: File) {
  const url = urls.get(file)
  if (url) URL.revokeObjectURL(url)
  urls.delete(file)
  const kept = localFiles.value.map((l) => l.file).filter((f) => f !== file)
  send(props.multiple ? kept : null)
}

function remove(id: string) {
  setIds(ids.value.filter((x) => x !== id))
  source.remove?.(id).catch(() => undefined)
}

function onDrop(e: DragEvent) {
  F.drag = false
  if (e.dataTransfer?.files.length) addFiles(e.dataTransfer.files)
}

function onPaste(e: ClipboardEvent) {
  const fs = Array.from(e.clipboardData?.files ?? [])
  if (fs.length) {
    e.preventDefault()
    addFiles(fs)
  }
}

function onChoose(e: Event) {
  const el = e.target as HTMLInputElement
  addFiles(el.files)
  el.value = ''
}

function fromLibrary(list: string[]) {
  setIds(props.multiple ? [...new Set([...ids.value, ...list])].slice(0, props.maxFiles) : list.slice(-1))
  F.lib = false
}

function download(m: MediaItem) {
  toast(t('media.downloading', { name: m.name }), t('media.downloadingHelp'), 'Download')
  saveMedia(source, m).catch(() => toast(t('media.downloadFailed', { name: m.name }), { tone: 'danger', icon: 'CircleAlert' }))
}

onBeforeUnmount(() => {
  F.items.forEach((i) => i.ctrl?.abort())
  localFiles.value.forEach((l) => l.url && URL.revokeObjectURL(l.url))
})
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] gap-1.5">
    <span v-if="label" :class="cn('text-sm font-medium', required && 'after:ml-0.5 after:text-destructive after:content-[\'*\']')">{{ label }}</span>
    <div
      v-if="room > 0"
      tabindex="0"
      :aria-label="t('media.dropzone', { label: label || t('media.files') })"
      :aria-invalid="field.invalid.value"
      :aria-describedby="field.describedBy.value"
      :class="cn('grid place-items-center gap-2 rounded-lg border border-dashed px-4 py-5 text-center transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring', F.drag ? 'border-primary bg-primary/5' : 'hover:bg-muted/40')"
      @dragover.prevent="F.drag = true"
      @dragleave.prevent="F.drag = false"
      @drop.prevent="onDrop"
      @paste="onPaste"
      @keydown.enter.self.prevent="input?.click()"
    >
      <span class="grid h-10 w-10 place-items-center rounded-full bg-primary/10 text-primary"><Icon name="CloudUpload" :size="18" /></span>
      <p class="text-sm"><span class="hidden sm:inline">{{ multiple ? t('media.dragMany') : t('media.dragOne') }}</span><span class="sm:hidden">{{ multiple ? t('media.addMany') : t('media.addOne') }}</span></p>
      <div class="flex flex-wrap justify-center gap-2">
        <Button size="sm" variant="outline" @click="input?.click()"><Icon name="FolderUp" :size="14" /><span class="sm:hidden">{{ t('media.filesButton') }}</span><span class="hidden sm:inline">{{ t('media.browse') }}</span></Button>
        <Button v-if="cameraOk" size="sm" variant="outline" class="sm:hidden" @click="cam?.click()"><Icon name="Camera" :size="14" />{{ t('media.camera') }}</Button>
        <Button v-if="showLibrary" size="sm" variant="outline" @click="F.lib = true"><Icon name="Library" :size="14" />{{ t('media.library') }}</Button>
      </div>
      <p class="text-xs text-muted-foreground">{{ t('media.limits', { accept: acceptText, max: maxSize }) }}<template v-if="multiple">{{ t('media.limitsFiles', { n: maxFiles }) }}</template></p>
      <input ref="input" type="file" class="hidden" :accept="acceptAttr" :multiple="multiple" @change="onChoose" />
      <input ref="cam" type="file" class="hidden" accept="image/*" capture="environment" @change="onChoose" />
    </div>
    <ul v-if="files.length || localFiles.length || F.items.length" class="grid grid-cols-[minmax(0,1fr)] gap-1.5">
      <li v-for="it in F.items" :key="it.key" :class="cn('flex items-center gap-3 rounded-lg border p-2', it.state === 'failed' && 'border-destructive/40 bg-destructive/5')">
        <!-- before it is sent: this device's copy opens in the viewer too -->
        <button v-if="viewable" type="button" class="shrink-0 rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" :aria-label="t('media.previewName', { name: it.name })" data-testid="media-local-preview" @click="F.local = it.file"><MediaThumb :m="it" size="sm" /></button>
        <MediaThumb v-else :m="it" size="sm" />
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-medium">{{ it.name }}</p>
          <div v-if="it.state === 'uploading'" class="mt-1 flex items-center gap-2">
            <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"><Meter :value="it.progress" instant :duration="150" /></div>
            <span class="w-9 text-right text-[11px] tnum text-muted-foreground">{{ Math.round(it.progress) }}%</span>
          </div>
          <p v-else class="text-xs text-destructive">{{ it.error }}</p>
        </div>
        <Button v-if="it.state === 'uploading'" variant="ghost" size="sm" class="h-7" @click="drop(it)">{{ t('media.cancel') }}</Button>
        <template v-else>
          <Button v-if="it.retryable" variant="ghost" size="sm" class="h-7" @click="retry(it)">{{ t('media.retry') }}</Button>
          <Button variant="ghost" size="icon-sm" :aria-label="t('media.dismiss')" @click="drop(it)"><Icon name="X" :size="14" /></Button>
        </template>
      </li>
      <li v-for="l in localFiles" :key="l.name + l.size" class="flex items-center gap-3 rounded-lg border p-2" data-testid="media-local-file">
        <button v-if="viewable" type="button" class="shrink-0 rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" :aria-label="t('media.previewName', { name: l.name })" @click="F.local = l.file"><MediaThumb :m="l" size="sm" /></button>
        <MediaThumb v-else :m="l" size="sm" />
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-medium">{{ l.name }}</p>
          <p class="text-xs text-muted-foreground">{{ t(`media.types.${l.type}`) }} · {{ fmtSize(l.size) }}</p>
        </div>
        <Tooltip :content="t('media.remove')" side="left"><Button variant="ghost" size="icon-sm" :aria-label="t('media.removeName', { name: l.name })" @click="removeLocal(l.file)"><Icon name="X" :size="15" /></Button></Tooltip>
      </li>
      <li v-for="f in files" :key="f.id" class="flex items-center gap-3 rounded-lg border p-2">
        <template v-if="f.entry?.state === 'ok'">
          <button v-if="viewable" type="button" class="shrink-0 rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" :aria-label="t('media.previewName', { name: f.entry.item.name })" @click="F.preview = f.entry.item"><MediaThumb :m="f.entry.item" size="sm" /></button>
          <MediaThumb v-else :m="f.entry.item" size="sm" />
          <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium">{{ f.entry.item.name }}</p>
            <p class="text-xs text-muted-foreground">{{ t(`media.types.${f.entry.item.type}`) }} · {{ fmtSize(f.entry.item.size) }}<template v-if="f.entry.item.unattached"> · {{ t('media.uploaded') }}</template></p>
          </div>
          <Tooltip v-if="viewable" :content="t('media.preview')" side="left"><Button variant="ghost" size="icon-sm" :aria-label="t('media.previewName', { name: f.entry.item.name })" @click="F.preview = f.entry.item"><Icon name="Eye" :size="15" /></Button></Tooltip>
          <Tooltip v-if="viewable" :content="t('media.download')" side="left"><Button variant="ghost" size="icon-sm" :aria-label="t('media.downloadName', { name: f.entry.item.name })" @click="download(f.entry.item)"><Icon name="Download" :size="15" /></Button></Tooltip>
        </template>
        <template v-else>
          <div :class="cn('grid h-10 w-10 shrink-0 place-items-center rounded-md bg-muted', f.entry?.state !== 'failed' && 'animate-pulse')"><Icon v-if="f.entry?.state === 'failed'" name="FileQuestion" :size="18" class="text-muted-foreground" /></div>
          <div class="min-w-0 flex-1">
            <p v-if="f.entry?.state === 'failed'" class="truncate text-sm font-medium text-muted-foreground">{{ t('media.unavailable') }}</p>
            <div v-else class="h-3.5 w-32 animate-pulse rounded bg-muted"></div>
          </div>
        </template>
        <Tooltip :content="t('media.remove')" side="left"><Button variant="ghost" size="icon-sm" :aria-label="t('media.removeName', { name: f.entry?.state === 'ok' ? f.entry.item.name : f.id })" @click="remove(f.id)"><Icon name="X" :size="15" /></Button></Tooltip>
      </li>
    </ul>
    <p v-if="help" class="text-xs text-muted-foreground">{{ help }}</p>
    <MediaLibraryDialog v-if="showLibrary" :open="F.lib" :multiple="multiple" :accept="accept" :max="multiple ? room : 1" @update:open="(v) => (F.lib = v)" @pick="fromLibrary" />
    <MediaViewer :open="!!F.preview || !!F.local" :item="F.preview" :file="F.local" @update:open="(v) => !v && ((F.preview = null), (F.local = null))" />
  </div>
</template>
