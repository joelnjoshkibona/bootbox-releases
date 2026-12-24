<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { ApiError } from '@/app/lib/api'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { data, type ParentScope } from '@/app/data'
import { useDraft } from '@/app/draft/useDraft'
import { applyContext, savedContext, type FormContext } from '@/app/forms'
import FormField from '@/components/ui/FormField.vue'
import { ask } from '@/app/lib/confirm'
import { useMe } from '@/app/lib/session'
import { useWaits } from '@/app/lib/useWaits'
import { DraftBanner } from '@/components/app/phone-app'
import Btn from '@/components/ui/Btn.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import Sheet from '@/components/ui/Sheet.vue'
import type { ProductsRow } from './types'
import { INPUT } from '@/app/lib/systemInput'

/** A new product, or one to change or delete. The field errors are the store's (the API, or the phone's rules). */
/** `context`: opened with settings (openForm('products.create', …)): fields filled, locked, hidden or disabled. */
const props = defineProps<{ open: boolean; row: ProductsRow | null; parent?: ParentScope; context?: FormContext | null }>()
const emit = defineEmits<{ close: []; changed: []; saved: [record: unknown] }>()
const { t } = useI18n()
const { can } = useMe()
/** The buttons' words while a save or a delete waits for approval. */
const waits = useWaits('Products', () => !!props.row)
const name = ref('')
const sku = ref('')
const price = ref('')
const errors = ref<Record<string, string>>({})
const saving = ref(false)
const editing = computed(() => !!props.row)

watch(() => props.open, (o) => {
  if (!o) return
  name.value = props.row?.name ?? ''
  sku.value = props.row?.sku ?? ''
  price.value = props.row?.price != null ? String(props.row.price) : ''
  errors.value = {}
  if (!props.row) applyContext(props.context, { name, sku, price })
}, { immediate: true })

/** B5: what is typed here is kept on the phone, so it survives the app being killed; the banner offers it back. */
const draft = useDraft({
  key: () => 'products.' + (props.row?.uuid ?? 'new'),
  open: () => props.open,
  get: () => ({
    name: name.value,
    sku: sku.value,
    price: price.value,
  }),
  apply: (p) => {
    name.value = p.name
    sku.value = p.sku
    price.value = p.price
  },
})

/** The form can be saved. */
const valid = computed(() => {
  return name.value.trim().length > 0 && price.value !== ''
})

async function save() {
  saving.value = true
  errors.value = {}
  try {
    const saved = await data.save(
      'Products',
      {
        name: name.value.trim(),
        sku: sku.value.trim() || null,
        price: Number(price.value),
      },
      props.row?.uuid,
      props.parent,
      props.row ? undefined : savedContext(props.context),
    )
    await draft.done()
    toast(t('products.saved'), '', 'Check')
    emit('changed')
    emit('saved', saved)
    emit('close')
  } catch (e) {
    if (e instanceof ApiError) errors.value = Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)]))
    else toast(t('phone.common.loadFailed'), '', 'CircleAlert')
  } finally {
    saving.value = false
  }
}
async function remove() {
  if (!props.row) return
  // while deleting waits, asking for the approval is the question
  const yes = waits.remove || (await ask({ title: t('products.deleteTitle'), text: t('products.deleteText', { name: String(props.row.name) }), action: t('products.delete'), tone: 'destructive', cancel: t('products.keep') }))
  if (!yes) return
  await data.remove('Products', props.row.uuid)
  toast(t('products.deleted'), '', 'Trash2')
  emit('changed')
  emit('close')
}
</script>

<template>
  <Sheet :open="open" :title="editing ? t('products.edit') : context?.title || t('products.new')" @close="emit('close')">
    <DraftBanner :draft="draft" />
    <div class="space-y-3 px-4 pb-4">
      <FormField name="name" :label="t('products.name')" :context="context">
        <input v-model="name" type="text" :class="INPUT" :aria-label="t('products.name')" data-testid="products-name" />
        <ErrorLine :show="!!errors.name">{{ errors.name }}</ErrorLine>
      </FormField>
      <FormField name="sku" :label="t('products.sku')" :context="context">
        <input v-model="sku" type="text" :class="INPUT" :aria-label="t('products.sku')" data-testid="products-sku" />
        <ErrorLine :show="!!errors.sku">{{ errors.sku }}</ErrorLine>
      </FormField>
      <FormField name="price" :label="t('products.price')" :context="context">
        <input v-model="price" type="text" inputmode="decimal" :class="INPUT" :aria-label="t('products.price')" data-testid="products-price" />
        <ErrorLine :show="!!errors.price">{{ errors.price }}</ErrorLine>
      </FormField>
    </div>
    <template #footer>
      <div :class="editing && can('Products.delete') ? 'grid grid-cols-2 gap-2' : ''">
        <Btn v-if="editing && can('Products.delete')" v="destructive-outline" @click="remove">{{ waits.remove ?? t('products.delete') }}</Btn>
        <Btn full :disabled="saving || !valid" @click="save">{{ waits.save ?? t('products.save') }}</Btn>
      </div>
    </template>
  </Sheet>
</template>
