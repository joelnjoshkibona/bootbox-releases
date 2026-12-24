<script setup lang="ts">
/** The user's own badge, from Profile; Back returns there even when nothing is behind it. */
import { useMe } from '@/app/lib/session'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const { auth } = useMe()
const { t } = useI18n()
// the badge the API adds to the user (record_fields), not a field of the platform's own user
const badge = computed(() => (auth.user as { badge_number?: string | null } | null)?.badge_number ?? null)
</script>

<template>
  <section class="grid gap-2 p-4" data-phone-back="/profile" data-testid="scenarios-my-badge">
    <h1 class="text-lg font-semibold">{{ t('scenarios.myBadge') }}</h1>
    <p class="text-sm text-muted-foreground">{{ badge ?? t('scenarios.noBadge') }}</p>
  </section>
</template>
