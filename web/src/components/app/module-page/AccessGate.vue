<script setup lang="ts">
import { NoAccess } from '@/components/app/states'
import NotFoundPage from '@/app/pages/NotFoundPage.vue'
import { useI18n } from 'vue-i18n'
import type { MenuLeaf } from '@/app/lib/menus'
import { useMenuAccess } from '@/components/app/module-page/useMenuAccess'

/**
 * Wraps an organization page in the menu permission check: the default slot renders only when the user may open the
 * menu leaf for `segment` (default: the first path segment under /:org). Without the leaf's permission it shows the
 * No access page with Request access; an unknown segment shows the not-found page. Real pages added as
 * explicit /:org children wrap their content in it, exactly as the generic ModulePage does.
 */
const props = defineProps<{ segment?: string }>()
defineSlots<{ default(p: { found: MenuLeaf }): unknown }>()
const { t } = useI18n()
const { access, found, requested, requesting, request, home, organization, canRequest } = useMenuAccess(() => props.segment)
</script>

<template>
  <NotFoundPage v-if="access.kind === 'unknown'" />
  <NoAccess v-else-if="access.kind === 'denied' && found" :page="found.leaf.title" :permission="found.leaf.permission ?? undefined" :permission-label="found.leaf.permission_title ?? undefined" :organization="organization" :requested="requested" :requesting="requesting" :can-request="canRequest" :home-label="t('states.noAccess.goDashboard')" @request="request" @home="home" />
  <slot v-else-if="found" :found="found" />
</template>
