<script setup lang="ts">
/** A location's ward on its edit form: picking one fills in the region and the district when it is saved. */
import { ApiSelect } from '@/components/app/api-select'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{ record: Record<string, unknown>; error?: string }>()
const value = defineModel<string | number | null>()
const { t } = useI18n()

const ward = computed(() => props.record.ward as { id: number; label: string; sub?: string | null } | null | undefined)
const selected = computed(() => (ward.value ? [{ value: ward.value.id, label: ward.value.label, sub: ward.value.sub ?? undefined }] : []))
</script>

<template>
  <ApiSelect v-model="value as string" module="wards" :selected-options="selected" :label="t('wards.field')" :placeholder="t('wards.placeholder')" :error="error" />
</template>
