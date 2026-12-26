<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { copyLink } from '@/components/app/list-card/exportList'
import { openImport, type ImportOptions } from '@/components/app/import'
import { useAuthStore } from '@/app/stores/auth'

/*
 * ListShare (prototype ListShare): Import, Export CSV and Copy link, first in a ListCard's #actions. Icon-only below
 * extra-wide screens. No `exportFn` → no Export button (only when the list can export). `importOf` (the module whose
 * API declares an import block) shows Import to users who hold its {Module}.import, never while viewing as someone, nor
 * where Reports is switched off: an import is one of its runs, so the API then has none.
 * `link` overrides the address.
 */
const props = defineProps<{ exportFn?: () => unknown; importOf?: ImportOptions; link?: string }>()
const { t } = useI18n()
const auth = useAuthStore()
const copy = () => copyLink(props.link)
const canImport = computed(() => !!props.importOf && auth.can(`${props.importOf.module}.import`) && !auth.viewAs && auth.feature('reports'))
</script>

<template>
  <span class="inline-flex gap-1.5">
    <Button v-if="canImport" size="sm" variant="outline" :aria-label="t('listCard.importAria')" data-testid="list-import" @click="openImport(importOf!)"><Icon name="Upload" :size="15" /><span class="hidden xl:inline">{{ t('listCard.import') }}</span></Button>
    <Button v-if="exportFn" size="sm" variant="outline" :aria-label="t('listCard.exportAria')" @click="exportFn()"><Icon name="Download" :size="15" /><span class="hidden xl:inline">{{ t('listCard.export') }}</span></Button>
    <Button size="sm" variant="outline" :aria-label="t('listCard.copyLinkAria')" @click="copy"><Icon name="Link" :size="15" /><span class="hidden xl:inline">{{ t('listCard.copyLink') }}</span></Button>
  </span>
</template>
