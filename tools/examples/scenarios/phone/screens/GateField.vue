<script setup lang="ts">
/** The sign-in form's Gate: optional; filled in, the API checks it is a gate at one of the user's locations. */
import { useI18n } from 'vue-i18n'

defineProps<{ error?: string }>()
const value = defineModel<string | null>()
const { t } = useI18n()
</script>

<template>
  <label class="grid gap-1.5 text-sm">
    <span class="font-medium">{{ t('scenarios.gate') }}</span>
    <input v-model="value" class="field" autocomplete="off" :aria-invalid="error ? 'true' : undefined" data-testid="scenarios-gate" />
    <span v-if="error" class="text-destructive">{{ error }}</span>
  </label>
</template>
