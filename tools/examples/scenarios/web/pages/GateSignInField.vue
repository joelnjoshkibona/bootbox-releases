<script setup lang="ts">
/** The sign-in form's Gate: optional; filled in, the API checks it is a gate at one of the user's locations. */
import { Field } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { useI18n } from 'vue-i18n'

defineProps<{ error?: string }>()
const value = defineModel<string | null>()
const { t } = useI18n()
</script>

<template>
  <Field id="scenarios-gate" :label="t('scenarios.gate')" :error="error" :help="t('scenarios.gateHelp')"><Input v-model="value as string" autocomplete="off" /></Field>
</template>
