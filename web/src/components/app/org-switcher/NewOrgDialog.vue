<script setup lang="ts">
import { webAddress } from '@/app/product'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { AccentPicker } from '@/components/app/accent-picker'
import { DEFAULT_ACCENT } from '@/components/app/accent-swatches'

/*
 * "Create an organization" dialog (prototype NewOrgDialog). Name, Address (the product's web address + a slug generated from the
 * name until the user edits it) and a brand color. The address is checked as they type (debounced); the button
 * enables when the name has 2+ characters and the address is free. The page creates the organization and enters it.
 */
const props = withDefaults(
  defineProps<{
    open?: boolean
    /** Resolves true when the address is free (GET /organizations/slug-available). Without it every address passes. */
    checkSlug?: (slug: string) => Promise<boolean>
    /** The page is creating the organization. */
    submitting?: boolean
    /** A server error for the address or the form ("That address is already used…"). */
    error?: string
  }>(),
  { open: false, submitting: false },
)
const emit = defineEmits<{ 'update:open': [value: boolean]; create: [input: { name: string; slug: string; accent: string }] }>()
const { t } = useI18n()

const N = reactive({ name: '', slug: '', touched: false, accent: DEFAULT_ACCENT as string })
const slugify = (v: string) => v.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 40)

/** null = not checked yet, true = free, false = already used. */
const free = ref<boolean | null>(null)
const checking = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined
let run = 0

watch(
  () => N.name,
  (v) => {
    if (!N.touched) N.slug = slugify(v)
  },
)
watch(
  () => N.slug,
  (slug) => {
    clearTimeout(timer)
    free.value = null
    const mine = ++run
    if (!slug || !props.checkSlug) {
      checking.value = false
      return
    }
    checking.value = true
    timer = setTimeout(async () => {
      try {
        const ok = await props.checkSlug!(slug)
        if (mine === run) free.value = ok
      } catch {
        if (mine === run) free.value = null // unknown: the server decides when it is created
      } finally {
        if (mine === run) checking.value = false
      }
    }, 350)
  },
)
onBeforeUnmount(() => clearTimeout(timer))

watch(
  () => props.open,
  (v) => {
    if (v) return
    Object.assign(N, { name: '', slug: '', touched: false, accent: DEFAULT_ACCENT as string })
    free.value = null
  },
)

const taken = computed(() => free.value === false)
const ok = computed(() => N.name.trim().length > 1 && !!N.slug && !taken.value && !checking.value && !props.submitting)

function submit() {
  if (!ok.value) return
  emit('create', { name: N.name.trim(), slug: N.slug, accent: N.accent })
}
</script>

<template>
  <AppDialog :open="open" :title="t('newOrg.title')" :description="t('newOrg.description')" @update:open="emit('update:open', $event)">
    <form id="new-org-form" class="grid gap-4" @submit.prevent="submit">
      <div class="grid gap-1.5"><label for="no-n" class="text-sm font-medium">{{ t('newOrg.name') }}</label><Input id="no-n" v-model="N.name" :placeholder="t('newOrg.namePlaceholder')" /></div>
      <div class="grid gap-1.5">
        <label for="no-s" class="text-sm font-medium">{{ t('newOrg.address') }}</label>
        <div :class="['flex h-9 items-center overflow-hidden rounded-md border text-sm shadow-sm', taken || error ? 'border-destructive' : 'border-input']">
          <span class="border-r bg-muted/50 px-2.5 py-2 text-xs text-muted-foreground">{{ webAddress() }}</span>
          <input id="no-s" :value="N.slug" :aria-invalid="taken || !!error" class="h-full w-0 min-w-0 flex-1 bg-transparent px-2 outline-none" @input="N.touched = true; N.slug = slugify(($event.target as HTMLInputElement).value)" />
        </div>
        <p v-if="taken" class="text-xs text-destructive">{{ t('newOrg.taken') }}</p>
        <p v-else-if="error" class="text-xs text-destructive">{{ error }}</p>
      </div>
      <div class="grid gap-2">
        <span class="text-sm font-medium">{{ t('newOrg.color') }}</span>
        <AccentPicker v-model="N.accent" compact id-prefix="no-acc" />
      </div>
    </form>
    <template #footer>
      <Button type="submit" form="new-org-form" :disabled="!ok"><Icon :name="submitting ? 'LoaderCircle' : 'Building2'" :size="14" :class="submitting && 'animate-spin'" />{{ t('newOrg.submit') }}</Button>
    </template>
  </AppDialog>
</template>
