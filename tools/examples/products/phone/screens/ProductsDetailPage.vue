<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { data } from '@/app/data'
import { useMe } from '@/app/lib/session'
import { useRecord } from '@/app/lib/useRecord'
import RecordPage from '@/components/app/record/RecordPage.vue'
import { useRecordActions } from '@/components/app/record/useRecordActions'
import ProductsSheet from './ProductsSheet.vue'
import type { ProductsRow } from './types'
import { formatAmount } from '@/app/lib/numbers'
import Card from '@/components/ui/Card.vue'
import Row from '@/components/ui/Row.vue'

/** One product: its facts, its declared actions and Edit (the form sheet); it works in every data mode. */
const { t } = useI18n()
const { can } = useMe()
const route = useRoute()
const router = useRouter()
const uuid = computed(() => String(route.params.uuid))
const R = useRecord<ProductsRow>((signal) => data.view<ProductsRow>('Products', uuid.value, signal), uuid)
const rec = computed(() => R.record.value)
onMounted(() => void R.load())
const workflow = {}
const locked = false
const top = undefined
const actions = useRecordActions<ProductsRow>({ module: 'Products', record: () => rec.value, label: () => String(rec.value?.name ?? ''), ...workflow, onDone: () => void R.load() })
const sheet = ref(false)
const listPath = computed(() => `/${String(route.params.org)}/products`)
/** After Edit: the page reads it again; a deleted product goes back to the list. */
async function changed() {
  await R.load()
  if (R.notFound.value) void router.replace(listPath.value)
}
</script>

<template>
  <RecordPage :title="rec ? String(rec.name) : ''" :parent="listPath" :loading="R.loading.value" :not-found="R.notFound.value" :failed="R.failed.value" :header="actions.header.value" :more="actions.more.value" :can-edit="can('Products.edit') && !locked" :locked="locked" :top="top" module="Products" :record="rec" @retry="R.load()" @edit="sheet = true" @run="actions.run">
    <template #status>
    </template>
    <template #facts>
      <Card :title="t('phone.sections.details')" icon="ListChecks">
        <Row v-if="rec?.sku" :k="t('products.sku')" :v="rec.sku" mono />
        <Row :k="t('products.price')" :v="formatAmount(rec?.price, 2) || '–'" />
      </Card>
    </template>
    <template #lines>
    </template>
  </RecordPage>
  <ProductsSheet :open="sheet" :row="rec" @close="sheet = false" @changed="changed" />
</template>
