<script setup lang="ts">
/** A location's gate code on its form. */
import { Field } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { useI18n } from 'vue-i18n'

defineProps<{ record?: Record<string, unknown>; error?: string }>()
const value = defineModel<string | null>()
const { t } = useI18n()
</script>

<template>
  <Field id="scenarios-gate-code" :label="t('scenarios.gateCode')" :error="error"><Input v-model="value as string" /></Field>
</template>
