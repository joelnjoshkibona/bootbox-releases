<script setup lang="ts">
/** A user's ID card, on their page's own tab: what is printed on it, and Print. */
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { toast } from '@/components/app/toast'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { scenariosApi, type IdCard } from '../api'

const props = defineProps<{ recordId: string; record?: Record<string, unknown> }>()
const { t } = useI18n()
const card = ref<IdCard | null>(null)
const busy = ref(false)

async function print() {
  busy.value = true
  try {
    card.value = await scenariosApi.idCard(props.recordId)
    toast(t('scenarios.idCard.printed', { name: card.value.name, badge: card.value.badge_number ?? '' }), {}, 'IdCard')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Card class="grid gap-3 p-5" data-testid="scenarios-id-card">
    <p class="flex items-center gap-2 font-medium"><Icon name="IdCard" :size="18" />{{ t('scenarios.idCard.tab') }}</p>
    <p class="text-sm text-muted-foreground">{{ record?.badge_number ?? t('scenarios.noBadge') }}</p>
    <Button class="justify-self-start" :disabled="busy || !record?.badge_number" @click="print">{{ t('scenarios.idCard.print') }}</Button>
  </Card>
</template>
