<script setup lang="ts">
import { useMainRoles, usersClient } from '@/modules/users/pages/client'
import { backend } from '@/app/backend'
import { Avatar } from '@/components/app/avatar'
import { Skeleton } from '@/components/app/states'
import { Badge } from '@/components/ui/badge'
import { Icon } from '@/components/ui/icon'
import { whenParts } from '@/app/lib/relativeTime'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { UserRow } from '@/modules/users/pages/types'

/*
 * Compact user panel for the related-record sheet (registerRelatedPanel('Users', …)): avatar, main role, primary
 * location, two-step status and last active. It receives `{ id, preview }`; `id` is the user's uuid or numeric id.
 */
const props = defineProps<{ id: string | number; preview?: boolean }>()
defineEmits<{ close: []; 'full-page': [] }>()
const { t } = useI18n()

const user = ref<UserRow | null>(null)
const { label: roleLabel } = useMainRoles()
/** two-step status only where the backend has two-step verification. */
const twoFactor = backend().capabilities.twoFactor
const failed = ref(false)

const when = (iso: string | null) => {
  if (!iso) return t('users.never')
  const p = whenParts(iso)
  if (p.key === 'justNow') return t('users.now')
  return t(`dashboard.when.${p.key}`, 'n' in p ? { n: p.n } : {})
}

onMounted(async () => {
  try {
    user.value = await usersClient().get(String(props.id))
    failed.value = !user.value
  } catch {
    failed.value = true
  }
})
</script>

<template>
  <div class="grid gap-4 p-4 pr-12">
    <p v-if="failed" class="text-sm text-muted-foreground">{{ t('users.panel.loadFailed') }}</p>
    <Skeleton v-else-if="!user" class="h-24 w-full" />
    <template v-else>
      <div class="flex items-center gap-3">
        <Avatar :name="user.name" size="lg" />
        <div class="min-w-0"><h2 class="truncate font-semibold">{{ user.name }}</h2><p class="truncate text-xs text-muted-foreground">{{ user.email || user.phone }}</p></div>
      </div>
      <dl class="grid gap-3 text-sm">
        <div class="flex items-center justify-between gap-3"><dt class="text-muted-foreground">{{ t('users.panel.mainRole') }}</dt><dd><Badge variant="secondary">{{ user.main_role ? roleLabel(user.main_role.key) : t('users.panel.none') }}</Badge></dd></div>
        <div class="flex items-center justify-between gap-3"><dt class="text-muted-foreground">{{ t('users.panel.locations') }}</dt><dd class="flex min-w-0 items-center gap-1"><Icon name="MapPin" :size="12" /><span class="truncate">{{ user.primary_location?.name ?? t('users.panel.none') }}</span></dd></div>
        <div v-if="twoFactor" class="flex items-center justify-between gap-3">
          <dt class="text-muted-foreground">{{ t('users.panel.twoStep') }}</dt>
          <dd>
            <Badge v-if="user.two_factor === 'on'" variant="secondary"><Icon name="ShieldCheck" :size="11" />{{ t('users.twoStep.on') }}</Badge>
            <Badge v-else-if="user.two_factor === 'pending'" variant="outline">{{ t('users.twoStep.pending') }}</Badge>
            <Badge v-else variant="warning"><Icon name="ShieldAlert" :size="11" />{{ t('users.twoStep.off') }}</Badge>
          </dd>
        </div>
        <div class="flex items-center justify-between gap-3"><dt class="text-muted-foreground">{{ t('users.panel.lastActive') }}</dt><dd class="text-muted-foreground">{{ when(user.last_active_at) }}</dd></div>
      </dl>
    </template>
  </div>
</template>
