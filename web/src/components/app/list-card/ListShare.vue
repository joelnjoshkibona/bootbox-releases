<script setup lang="ts">
import { computed, inject, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import { copyLink } from '@/components/app/list-card/exportList'
import { openImport, type ImportOptions } from '@/components/app/import'
import ListMore from '@/components/app/list-card/ListMore.vue'
import { LIST_CARD, type ListMenuItem } from '@/components/app/list-card/views'
import { useAuthStore } from '@/app/stores/auth'

/*
 * ListShare: Import, Export and Copy link for a list's More menu. In a ListCard's #actions it draws nothing and adds
 * them to the card's own menu; anywhere else it is that menu. No `exportFn`, no Export (only when the list can export).
 * `importOf` (the module whose API declares an import block) shows Import to users who hold its {Module}.import, never
 * while viewing as someone, nor where Reports is switched off: an import is one of its runs, so the API then has none.
 * `link` overrides the address.
 */
const props = defineProps<{ exportFn?: () => unknown; importOf?: ImportOptions; link?: string }>()
const { t } = useI18n()
const auth = useAuthStore()
const canImport = computed(() => !!props.importOf && auth.can(`${props.importOf.module}.import`) && !auth.viewAs && auth.feature('reports'))
// whether there is an export, not the function: a page may pass a new one at each draw, and the menu would redraw for it, without end
const canExport = computed(() => !!props.exportFn)
const items = computed<ListMenuItem[]>(() => [
  ...(canImport.value ? [{ id: 'import', label: t('listCard.import'), icon: 'Upload', run: () => openImport(props.importOf!) }] : []),
  ...(canExport.value ? [{ id: 'export', label: t('listCard.export'), icon: 'Download', run: () => void props.exportFn?.() }] : []),
  { id: 'link', label: t('listCard.copyLink'), icon: 'Link', run: () => void copyLink(props.link) },
])
const card = inject(LIST_CARD, null)
if (card) {
  card.share.value = () => items.value
  onBeforeUnmount(() => (card.share.value = null))
}
</script>

<template><ListMore v-if="!card" :items="items" /></template>
