<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { computed } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'

/**
 * No access page (prototype NoAccessPage): shown when a route's permission is missing (the API returns 403
 * for the same permission as the menu). Names the page and the missing permission and offers Request access.
 * The page emits `request`; the caller sends it and sets `requested` once it is on its way.
 */
const props = withDefaults(
  defineProps<{ page?: string; permission?: string; permissionLabel?: string; organization?: string; requested?: boolean; requesting?: boolean; homeLabel?: string; canRequest?: boolean }>(),
  { requested: false, requesting: false, canRequest: true },
)
defineEmits<{ request: []; home: [] }>()

const { t } = useI18n()
const heading = computed(() => (props.page ? t('states.noAccess.title', { page: props.page }) : t('states.noAccess.titleGeneric')))
</script>

<template>
  <div class="mx-auto grid max-w-lg place-items-center px-4 py-16 text-center">
    <span class="kpi grid h-14 w-14 place-items-center rounded-full bg-muted text-muted-foreground"><Icon name="Lock" :size="24" /></span>
    <h2 class="mt-5 text-xl font-semibold tracking-tight">{{ heading }}</h2>
    <p v-if="permission" class="mt-2 text-sm text-muted-foreground">
      <I18nT :keypath="organization ? 'states.noAccess.body' : 'states.noAccess.bodyGeneric'" scope="global">
        <template #permission><code class="rounded bg-muted px-1.5 py-0.5 font-mono text-xs">{{ permission }}</code></template>
        <template #label>{{ permissionLabel || permission }}</template>
        <template #organization>{{ organization }}</template>
      </I18nT>
    </p>
    <div class="mt-6 flex flex-wrap justify-center gap-2">
      <Button v-if="canRequest" :disabled="requested || requesting" @click="$emit('request')"><Icon :name="requested ? 'Check' : requesting ? 'LoaderCircle' : 'Send'" :size="14" :class="requesting && 'animate-spin'" />{{ requested ? t('states.noAccess.requested') : t('states.noAccess.request') }}</Button>
      <Button v-if="homeLabel" variant="outline" @click="$emit('home')">{{ homeLabel }}</Button>
    </div>
    <p class="mt-6 text-xs text-muted-foreground">{{ t('states.noAccess.footnote') }}</p>
  </div>
</template>
