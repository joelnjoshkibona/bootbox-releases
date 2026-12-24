<script setup lang="ts">
/** A user's badge number on the invite and edit forms. */
import { Field } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { useI18n } from 'vue-i18n'

defineProps<{ record?: Record<string, unknown>; error?: string }>()
const value = defineModel<string | null>()
const { t } = useI18n()
</script>

<template>
  <Field id="scenarios-badge" :label="t('scenarios.badge')" :error="error" :help="t('scenarios.badgeHelp')"><Input v-model="value as string" placeholder="B-104" /></Field>
</template>
