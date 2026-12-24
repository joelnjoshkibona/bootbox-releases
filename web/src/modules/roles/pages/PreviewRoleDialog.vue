<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Select } from '@/components/ui/select'
import { api } from '@/app/lib/api'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RoleRow } from '@/modules/roles/pages/roles'

/*
 * Preview a custom role: a custom role applies on top of a main role at a location, so the two are chosen first.
 * Main roles start straight away (usePreviewRole). The page does the starting; this dialog only collects the choice.
 */
defineProps<{ open?: boolean; role: RoleRow; starting?: boolean; error?: string; onStart?: (input: { main_role: string; location_uuid: string }) => void }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t, te } = useI18n()

const main = ref<string>('viewer')
const mainRoles = ref<{ key: string; name: string }[] | null>(null)
const location = ref('')
const locations = ref<{ value: string; label: string }[]>([])
onMounted(async () => {
  try {
    const res = await api<{ data: { main_roles?: { key: string; name: string }[]; locations: { uuid: string; name: string; depth: number }[] } }>('/view-as/options')
    mainRoles.value = res.data.main_roles ?? null
    locations.value = res.data.locations.map((l) => ({ value: l.uuid, label: l.name }))
    location.value = (res.data.locations.find((l) => l.depth > 0) ?? res.data.locations[0])?.uuid ?? ''
  } catch {
    locations.value = []
  }
})
// The platform's roles keep their translated names; a product's main role is named as its module declares it.
const mainOpts = computed(() =>
  (mainRoles.value ?? ['viewer', 'editor', 'admin'].map((key) => ({ key, name: key }))).map((r) => ({ value: r.key, label: te(`viewAs.roles.${r.key}`) ? t(`viewAs.roles.${r.key}`) : r.name })),
)
</script>

<template>
  <AppDialog :open="open" :title="t('roles.preview.title', { name: role.name })" :description="t('roles.preview.description')" @update:open="emit('update:open', $event)">
    <div class="grid gap-3">
      <div class="grid gap-1.5"><span class="text-sm font-medium">{{ t('roles.preview.mainRole') }}</span><Select v-model="main" :aria-label="t('roles.preview.mainRole')" :options="mainOpts" trigger-class="" /></div>
      <div class="grid gap-1.5">
        <span class="text-sm font-medium">{{ t('roles.preview.location') }} <span class="text-destructive">*</span></span>
        <Select v-model="location" :aria-label="t('roles.preview.location')" :options="locations" trigger-class="" />
        <p class="text-xs text-muted-foreground">{{ t('roles.preview.locationHelp') }}</p>
      </div>
      <p v-if="error" class="text-xs text-destructive" role="alert">{{ error }}</p>
    </div>
    <template #footer>
      <Button :disabled="starting || !location" @click="onStart?.({ main_role: main, location_uuid: location })"><Icon :name="starting ? 'LoaderCircle' : 'ScanEye'" :size="14" :class="starting && 'animate-spin'" />{{ t('roles.preview.start') }}</Button>
    </template>
  </AppDialog>
</template>
