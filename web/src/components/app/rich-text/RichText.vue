<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { cn } from '@/app/lib/utils'
import type { Editor } from '@tiptap/vue-3'
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, shallowRef, useId, watch, type Component } from 'vue'
import { useI18n } from 'vue-i18n'
import { loadEditor } from '@/components/app/rich-text/load'
import type { RichTextPhoto } from '@/components/app/rich-text/photos'
import { sanitizeHtml } from '@/components/app/rich-text/sanitize'
import { useFieldControl } from '@/components/ui/field/context'

// WYSIWYG field on Tiptap: toolbar (B I U · H2 H3 quote · lists · link · clear), Markdown shortcuts at the
// start of a line (Tiptap input rules), paste cleaned to the allowlist, sanitized HTML out. Images only via FilePicker.
// `photos` (off unless given) adds Photo in the text: the photos are kept beside the text, which holds only a link where
// each one goes; whoever shows the text puts the photo there. `addPhoto` takes or chooses a new one, from the same list.
// Tiptap is its own file (./editor), loaded on mount; until it arrives the body shows the same text in the same box
// (data-rich-text-pending, which the visual tests wait for), so nothing moves when the editor takes over.
const props = defineProps<{ modelValue?: string; label?: string; max?: number; placeholder?: string; required?: boolean; help?: string; photos?: RichTextPhoto[]; addPhoto?: () => Promise<RichTextPhoto | null> }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const { t } = useI18n()
const uid = useId()
const linkInput = ref<HTMLInputElement | null>(null)
const editor = shallowRef<Editor | null>(null)
const content = shallowRef<Component | null>(null)
let gone = false
let place: ((e: Editor, photo: RichTextPhoto) => void) | null = null
let follow: ((e: Editor, photos: RichTextPhoto[], gone: string[]) => void) | null = null
const R = reactive<{ link: boolean; url: string; count: number; tick: number }>({ link: false, url: '', count: 0, tick: 0 })

const clean = (v: string) => sanitizeHtml(v, { photos: !!props.photos })
const placeholderText = () => props.placeholder || t('richText.placeholder')

function count() {
  R.count = editor.value ? editor.value.getText({ blockSeparator: '' }).replace(/\n/g, '').length : 0
}

function html(): string {
  const e = editor.value
  return !e || e.isEmpty ? '' : clean(e.getHTML())
}

// What the body shows before the editor arrives: the editor's own markup for this value (an empty paragraph with the
// placeholder when there is none), so the box has the same height.
const preview = computed(() => clean(props.modelValue ?? ''))
const previewCount = computed(() => {
  if (typeof document === 'undefined' || !preview.value) return 0
  const d = document.createElement('div')
  d.innerHTML = preview.value
  return (d.textContent ?? '').replace(/\n/g, '').length
})

async function editorModule() {
  for (;;) {
    try {
      return await loadEditor()
    } catch {
      // Offline or a dropped connection: try again when the browser is back online (or in a few seconds).
      await new Promise<void>((resolve) => {
        const done = () => {
          clearTimeout(timer)
          window.removeEventListener('online', done)
          resolve()
        }
        const timer = setTimeout(done, 5000)
        window.addEventListener('online', done)
      })
      if (gone) return null
    }
  }
}

onMounted(async () => {
  const m = await editorModule()
  if (!m || gone) return
  const { Editor: TiptapEditor, EditorContent, Placeholder, StarterKit, PhotoLink, followPhotos, placePhoto } = m
  follow = followPhotos
  place = placePhoto
  const e = new TiptapEditor({
    content: clean(props.modelValue ?? ''),
    extensions: [
      StarterKit.configure({
        heading: { levels: [2, 3] },
        strike: false,
        code: false,
        codeBlock: false,
        horizontalRule: false,
        dropcursor: false,
        gapcursor: false,
        link: { openOnClick: false, autolink: false, protocols: ['mailto'], HTMLAttributes: { rel: 'noopener', target: null } },
      }),
      Placeholder.configure({ placeholder: placeholderText }),
      PhotoLink, // always: the photos may be given after the editor has loaded, and without them `clean` leaves no such link
    ],
    editorProps: {
      attributes: {
        role: 'textbox',
        'aria-multiline': 'true',
        class: 'rt-body max-h-72 min-h-[7rem] overflow-y-auto px-3 py-2 text-sm outline-none',
        ...(props.label ? { 'aria-labelledby': uid } : { 'aria-label': placeholderText() }),
      },
      transformPastedHTML: (h) => clean(h),
    },
    onUpdate: () => {
      count()
      emit('update:modelValue', html())
    },
    onTransaction: () => R.tick++,
  })
  content.value = EditorContent
  editor.value = e
  count()
})
onBeforeUnmount(() => {
  gone = true
  editor.value?.destroy()
})
defineExpose({ editor })

watch(
  () => props.modelValue,
  (v) => {
    const e = editor.value
    if (!e || e.isFocused) return
    const next = clean(v ?? '')
    if (next !== html()) {
      e.commands.setContent(next, { emitUpdate: false })
      count()
    }
  },
)

function run(fn: (e: Editor) => void) {
  const e = editor.value
  if (!e) return
  fn(e)
}

function askLink() {
  R.url = editor.value?.getAttributes('link').href || 'https://'
  R.link = true
  nextTick(() => linkInput.value?.focus())
}

function setLink() {
  R.link = false
  if (!/^(https?:\/\/.+|mailto:.+)$/.test(R.url)) return
  run((e) => {
    const chain = e.chain().focus().extendMarkRange('link')
    if (e.state.selection.empty && !e.isActive('link')) chain.insertContent({ type: 'text', text: R.url, marks: [{ type: 'link', attrs: { href: R.url } }] }).run()
    else chain.setLink({ href: R.url }).run()
  })
}

const picking = ref(false)

function putPhoto(photo: RichTextPhoto) {
  picking.value = false
  run((e) => place?.(e, photo))
}

async function newPhoto() {
  const photo = await props.addPhoto?.()
  if (photo && !gone) putPhoto(photo)
}

/* photos given only now (a record that loads after its form): the text as it was given, with the links taken out until now */
watch(
  () => !!props.photos,
  () => {
    const next = clean(props.modelValue ?? '')
    if (!editor.value || next === html()) return
    editor.value.commands.setContent(next, { emitUpdate: false })
    count()
  },
)

/* by id, so photos that arrive after the text take nothing out of it */
watch(
  () => (props.photos ?? []).map((p) => ({ ...p })),
  (now, before) => {
    if (!editor.value || !follow) return
    follow(editor.value, now, before.map((p) => p.id).filter((id) => !now.some((p) => p.id === id)))
  },
)

function onKey(e: KeyboardEvent) {
  if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
    e.preventDefault()
    askLink()
  }
}

const shownCount = computed(() => (editor.value ? R.count : previewCount.value))
const over = computed(() => !!props.max && shownCount.value > props.max)
/* Inside a Field with an error, the editor is marked aria-invalid and described by the message, and its box turns red */
const field = useFieldControl({ invalid: () => over.value })
watch([editor, field.invalid, field.describedBy], ([e, invalid, by]) => {
  const dom = e?.view.dom
  if (!dom) return
  if (invalid) dom.setAttribute('aria-invalid', 'true')
  else dom.removeAttribute('aria-invalid')
  if (by) dom.setAttribute('aria-describedby', by)
  else dom.removeAttribute('aria-describedby')
})

type Tool = { key: string; icon: string; label: string; run: () => void } | { key: 'sep' }
const tools = computed<Tool[]>(() => [
  { key: 'bold', icon: 'Bold', label: t('richText.bold'), run: () => run((e) => e.chain().focus().toggleBold().run()) },
  { key: 'italic', icon: 'Italic', label: t('richText.italic'), run: () => run((e) => e.chain().focus().toggleItalic().run()) },
  { key: 'underline', icon: 'Underline', label: t('richText.underline'), run: () => run((e) => e.chain().focus().toggleUnderline().run()) },
  { key: 'sep' },
  { key: 'h2', icon: 'Heading2', label: t('richText.heading'), run: () => run((e) => e.chain().focus().toggleHeading({ level: 2 }).run()) },
  { key: 'h3', icon: 'Heading3', label: t('richText.subheading'), run: () => run((e) => e.chain().focus().toggleHeading({ level: 3 }).run()) },
  { key: 'quote', icon: 'TextQuote', label: t('richText.quote'), run: () => run((e) => e.chain().focus().toggleBlockquote().run()) },
  { key: 'sep' },
  { key: 'ul', icon: 'List', label: t('richText.bulleted'), run: () => run((e) => e.chain().focus().toggleBulletList().run()) },
  { key: 'ol', icon: 'ListOrdered', label: t('richText.numbered'), run: () => run((e) => e.chain().focus().toggleOrderedList().run()) },
  { key: 'sep' },
  { key: 'link', icon: 'Link', label: t('richText.link'), run: askLink },
  ...(props.photos ? [{ key: 'photo', icon: 'Image', label: t('richText.photo'), run: () => void (picking.value = !picking.value) }] : []),
  { key: 'clear', icon: 'RemoveFormatting', label: t('richText.clear'), run: () => run((e) => e.chain().focus().unsetAllMarks().clearNodes().run()) },
])
const MARK: Record<string, string> = { bold: 'bold', italic: 'italic', underline: 'underline', link: 'link', ul: 'bulletList', ol: 'orderedList', quote: 'blockquote' }
const isOn = (k: string) => {
  void R.tick
  const e = editor.value
  if (!e) return false
  if (k === 'h2' || k === 'h3') return e.isActive('heading', { level: Number(k[1]) })
  return !!MARK[k] && e.isActive(MARK[k])
}
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] gap-1.5">
    <span v-if="label" :id="uid" :class="cn('text-sm font-medium', required && 'after:ml-0.5 after:text-destructive after:content-[\'*\']')">{{ label }}</span>
    <div :class="cn('overflow-hidden rounded-md border bg-transparent shadow-sm focus-within:ring-1 focus-within:ring-ring', field.invalid.value ? 'border-destructive' : 'border-input')">
      <div class="sticky top-0 z-[1] flex items-center gap-0.5 overflow-x-auto border-b bg-muted/40 p-1" role="toolbar" :aria-label="t('richText.formatting', { label: label || t('richText.text') })">
        <template v-for="(tool, i) in tools" :key="i">
          <span v-if="tool.key === 'sep'" class="mx-0.5 h-5 w-px shrink-0 bg-border"></span>
          <button v-else-if="'run' in tool" type="button" :aria-label="tool.label" :title="tool.label" :aria-pressed="isOn(tool.key)" :class="cn('grid h-8 w-8 shrink-0 place-items-center rounded', isOn(tool.key) ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:bg-background hover:text-foreground')" @mousedown.prevent @click="tool.run()"><Icon :name="tool.icon" :size="15" /></button>
        </template>
      </div>
      <div v-if="R.link" class="flex items-center gap-2 border-b p-1.5">
        <Icon name="Link" :size="14" class="ml-1 text-muted-foreground" />
        <input ref="linkInput" v-model="R.url" class="h-8 min-w-0 flex-1 bg-transparent text-sm outline-none" :aria-label="t('richText.linkAddress')" @keydown.enter.prevent="setLink" @keydown.esc="R.link = false" />
        <Button size="sm" class="h-7" @click="setLink">{{ t('richText.addLink') }}</Button>
        <Button size="sm" variant="ghost" class="h-7" @click="R.link = false">{{ t('richText.cancel') }}</Button>
      </div>
      <div v-if="picking" class="grid gap-2 border-b p-2.5" role="group" :aria-label="t('richText.photo')" @keydown.esc.stop="picking = false">
        <p class="text-xs text-muted-foreground">{{ photos?.length ? t('richText.whichPhoto') : t('richText.noPhotos') }}</p>
        <div class="flex flex-wrap gap-2">
          <button v-for="p in photos" :key="p.id" type="button" class="h-14 w-20 overflow-hidden rounded-md border bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" :aria-label="t('richText.putPhoto', { words: p.words })" :title="p.words" @mousedown.prevent @click="putPhoto(p)">
            <img v-if="p.src" :src="p.src" alt="" class="h-full w-full object-cover" /><span v-else class="line-clamp-2 px-1 text-[11px] text-muted-foreground">{{ p.words }}</span>
          </button>
          <button v-if="addPhoto" type="button" class="inline-flex h-14 items-center gap-1 rounded-md border border-dashed px-3 text-xs font-medium hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" @mousedown.prevent @click="newPhoto"><Icon name="Plus" :size="14" />{{ t('richText.addPhoto') }}</button>
        </div>
      </div>
      <component :is="content" v-if="editor && content" :editor="editor" @keydown="onKey" />
      <div v-else data-rich-text-pending>
        <!-- eslint-disable-next-line vue/no-v-html -- sanitized by sanitizeHtml (the RichText allowlist) -->
        <div v-if="preview" class="rt-body max-h-72 min-h-[7rem] overflow-y-auto px-3 py-2 text-sm outline-none" style="white-space: break-spaces; overflow-wrap: break-word" v-html="preview"></div>
        <div v-else class="rt-body max-h-72 min-h-[7rem] overflow-y-auto px-3 py-2 text-sm outline-none"><p class="is-empty is-editor-empty" :data-placeholder="placeholderText()"><br /></p></div>
      </div>
      <div v-if="max" :class="cn('flex justify-end border-t px-3 py-1 text-[11px] tnum', over ? 'text-destructive' : 'text-muted-foreground')">{{ shownCount }} / {{ max }}</div>
    </div>
    <p v-if="over && max" class="text-xs text-destructive">{{ t('richText.tooLong', { n: shownCount - max }) }}</p>
    <p v-else-if="help" class="text-xs text-muted-foreground">{{ help }}</p>
  </div>
</template>
