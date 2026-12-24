<script setup lang="ts">
import { DraftBanner, DraftStatus } from '@/components/app/drafts'
import { provideUploads } from '@/components/app/media'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import { FormHost, useFormContext } from '@/components/app/forms'
import type { FormContext } from '@/app/forms'
import { useFormDraft } from '@/app/composables/useDraft'
import { ApiError } from '@/app/lib/api'
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ChildParent } from '@/app/modules'
import { productsApi, type ProductsRow } from '@/modules/products/api'
import { Input } from '@/components/ui/input'

/* New / edit product: a form keeps a draft while typed, and a server error lands on its field. */
const props = defineProps<{ open?: boolean; row?: ProductsRow; parent?: ChildParent; onSaved?: (row: ProductsRow) => void; page?: boolean; context?: FormContext }>()
// the settings it was opened with (openForm): what was prefilled, and the fixed fields the server checks again on save
const fc = useFormContext(() => props.context)
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()

const form = reactive({
  name: props.row?.name ?? '',
  sku: props.row?.sku ?? '',
  price: props.row?.price != null ? String(props.row.price) : '',
})
// a new one starts from what its link prefilled
if (!props.row) Object.assign(form, fc.context.value.prefill)
const errors = ref<Record<string, string[]>>({})
/* The dialog's width (a priced document's lines want the widest). */
const size = 'lg'
const saving = ref(false)
// It is not saved while one of its files is still uploading (it would be saved without it)
const uploads = provideUploads()

const draft = useFormDraft({
  module: 'Products',
  moduleGroup: 'Custom',
  uuid: props.row?.uuid,
  title: () => `${t(props.row ? 'products.form.editTitle' : 'products.form.newTitle')}: ${form.name || '…'}`,
  getPayload: () => ({ ...form }),
  applyPayload: (p) => Object.assign(form, p),
})
onMounted(() => void draft.arm())

/** The form can be saved: its own fields are filled in. */
function fieldsValid(): boolean {
  return form.name.trim().length > 0 && form.price !== ''
}
const valid = computed(() => fieldsValid())

/** What the API takes from the form's own fields. */
function payload() {
  return {
    name: form.name.trim(),
    sku: form.sku.trim() || null,
    price: Number(form.price),
  }
}

async function save() {
  if (!valid.value || saving.value) return
  saving.value = true
  errors.value = {}
  try {
    const body = { ...payload(), ...fc.body() }
    // on a parent's child tab the link to the parent is the route's, never the form's
    if (props.parent) delete (body as Record<string, unknown>)[props.parent.via]
    const saved = props.row ? await productsApi.edit(props.row.uuid, body, props.parent) : await productsApi.create(body, props.parent)
    await draft.discardOnSuccess()
    emit('update:open', false)
    props.onSaved?.(saved)
  } catch (e) {
    // field errors land on their fields; any other refusal (a 409, a reason) shows under the first one
    errors.value = e instanceof ApiError && Object.values(e.errors).some(Array.isArray) ? e.errors : { name: [e instanceof ApiError && e.message ? e.message : t('products.form.failed')] }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <FormHost :open="open" :page="page" :context="context" :draft="draft" :title="row ? t('products.form.editTitle') : fc.title(t('products.form.newTitle'))" :size="size" @update:open="emit('update:open', $event)">
    <DraftBanner :draft="draft" />
    <!-- two columns from sm; long fields span both (sm:col-span-2); one column on a phone -->
    <div class="grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-2" data-testid="form-fields">
      <Field id="products-name" :label="t('products.form.name')" required :error="errors.name">
        <Input v-model="form.name" />
      </Field>
      <Field id="products-sku" :label="t('products.form.sku')" :error="errors.sku">
        <Input v-model="form.sku" />
      </Field>
      <Field id="products-price" :label="t('products.form.price')" required :error="errors.price">
        <Input v-model="form.price" type="number" inputmode="decimal" />
      </Field>
    </div>
    <template #status><DraftStatus :draft="draft" /></template>
    <template #footer>
      <Button :disabled="!valid || saving || uploads.busy > 0" @click="save">{{ t('products.form.save') }}</Button>
    </template>
  </FormHost>
</template>
