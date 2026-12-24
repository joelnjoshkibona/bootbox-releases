<script setup lang="ts">
/** The top bar's Gate button: the gate locations. */
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
</script>

<template>
  <Button variant="ghost" size="sm" :aria-label="t('scenarios.gates')" data-testid="scenarios-gates" @click="router.push(`/${route.params.org}/locations`)"><Icon name="DoorOpen" :size="16" /></Button>
</template>
