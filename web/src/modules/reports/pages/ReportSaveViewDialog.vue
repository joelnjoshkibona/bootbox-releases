<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ReportView } from '@/modules/reports/pages/report'

/*
 * Save this view: the filters, search, sort, columns, pins, totals, grouping and chart under a name, just for me
 * or shared with everyone who may open the report, optionally my default. Editing one of my views renames it, changes
 * who sees it, and saves the view as it is now.
 */
const props = defineProps<{ open: boolean; view: ReportView | null; saving: boolean; error: string }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; save: [value: { name: string; shared: boolean; is_default: boolean }] }>()
const { t } = useI18n()

const name = ref('')
const shared = ref(false)
const isDefault = ref(false)
watch(() => props.open, (o) => {
  if (!o) return
  name.value = props.view?.name ?? ''
  shared.value = props.view?.shared ?? false
  isDefault.value = props.view?.is_default ?? false
})
const submit = () => {
  if (name.value.trim()) emit('save', { name: name.value.trim(), shared: shared.value, is_default: isDefault.value })
}
</script>

<template>
  <AppDialog :open="open" :title="view ? t('reports.views.editTitle') : t('reports.views.saveTitle')" :description="t('reports.views.saveText')" @update:open="emit('update:open', $event)">
    <form class="grid gap-4" data-testid="save-view-dialog" @submit.prevent="submit">
      <div class="grid gap-1.5">
        <Label for="report-view-name">{{ t('reports.views.name') }}</Label>
        <Input id="report-view-name" v-model="name" maxlength="80" :placeholder="t('reports.views.namePlaceholder')" :aria-invalid="!!error" />
        <p v-if="error" class="text-sm text-destructive" role="alert">{{ error }}</p>
      </div>
      <div class="flex flex-wrap gap-2" role="radiogroup" :aria-label="t('reports.views.who')">
        <Button type="button" size="sm" role="radio" :aria-checked="!shared" :variant="shared ? 'outline' : 'default'" @click="shared = false"><Icon name="Lock" :size="14" />{{ t('reports.views.justMe') }}</Button>
        <Button type="button" size="sm" role="radio" :aria-checked="shared" :variant="shared ? 'default' : 'outline'" @click="shared = true"><Icon name="Users" :size="14" />{{ t('reports.views.everyone') }}</Button>
      </div>
      <label class="flex items-center gap-2 text-sm"><Switch v-model="isDefault" :aria-label="t('reports.views.defaultAria')" />{{ t('reports.views.default') }}</label>
    </form>
    <template #footer>
      <Button :disabled="!name.trim() || saving" data-testid="save-view" @click="submit"><Icon :name="saving ? 'LoaderCircle' : 'Bookmark'" :size="15" :class="saving && 'animate-spin'" />{{ view ? t('reports.views.update') : t('reports.views.save') }}</Button>
    </template>
  </AppDialog>
</template>
