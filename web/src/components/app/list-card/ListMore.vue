<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import type { ListMenuItem } from '@/components/app/list-card/views'

/* More (⋯) in a list's toolbar: what is used now and then, by name. Nothing to show, no button. */
defineProps<{ items: ListMenuItem[] }>()
const { t } = useI18n()
const pick = (it: MenuItem) => (it as ListMenuItem).run()
</script>

<template>
  <DropdownMenu v-if="items.length" :items="items" :label="t('listCard.moreMenu')" align="end" @select="pick">
    <template #trigger><Button variant="ghost" size="sm" class="px-2" :aria-label="t('listCard.moreMenuAria')" data-testid="list-more"><Icon name="Ellipsis" :size="16" /></Button></template>
  </DropdownMenu>
</template>
