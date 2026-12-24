<script setup lang="ts">
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { myChannelSettings } from '@/app/notifications'
import { MyChannelSwitches } from '@/components/app/approvals'
import { toast } from '@/components/app/toast'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * Notifications > My settings (prototype NotificationsPage, tab settings): how notifications reach me, the same
 * switches as the account menu's sheet. Quiet hours are the organization's (Settings > Notifications).
 */
const { t } = useI18n()
const auth = useAuthStore()
const orgs = useOrgStore()
const state = myChannelSettings(auth.user, () => toast(t('notifications.failed'), { tone: 'danger', icon: 'CircleAlert' }))
onMounted(() => void state.load())
const settingsLink = computed(() => (auth.can('Settings.edit') ? `/${orgs.current?.slug ?? ''}/settings?tab=notifications` : null))
</script>

<template>
  <div class="grid gap-3" data-testid="my-notification-settings">
    <Card class="p-4">
      <h3 class="font-medium">{{ t('approvals.settings.title') }}</h3>
      <p class="mb-3 text-sm text-muted-foreground">{{ t('approvals.settings.subtitle') }}</p>
      <MyChannelSwitches :email="state.email" :phone="state.phone" :has-push="state.hasPush" :prefs="state.prefs" @change="state.onChange" />
    </Card>
    <p class="flex items-start gap-2 text-sm text-muted-foreground">
      <Icon name="Moon" :size="15" class="mt-0.5 shrink-0" />
      <span>{{ t('notifications.quietHours') }} <RouterLink v-if="settingsLink" :to="settingsLink" class="font-medium text-primary underline-offset-4 hover:underline">{{ t('notifications.quietHoursLink') }}</RouterLink></span>
    </p>
  </div>
</template>
