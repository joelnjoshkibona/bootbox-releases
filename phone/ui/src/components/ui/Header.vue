<script setup lang="ts">
import { computed } from 'vue'
import { headerTop } from '@/app/lib/chrome'
import { Icon } from '@/components/ui/icon'
import { updateAvailable } from '@/app/lib/appUpdate'
import { appBundle } from '@/app/lib/appBundle'
import { updateWaiting } from '@/app/lib/updatesView'
import { chrome } from '@/app/lib/chrome'
import { back, go } from '@/app/lib/nav'
import { useMe } from '@/app/lib/session'
import { useI18n } from 'vue-i18n'

/**
 * The quiet header (phone kit Header): the menu button (or Back on a pushed page), the title, search and the
 * avatar, which opens Profile. 56px plus the status bar. `parent` is where Back goes when the page was opened by a
 * link and there is nothing behind it; the phone's own Back follows the same (data-phone-back). A dot on the
 * avatar says a new version is out (the offer was put off): Profile > Updates shows it.
 * `hideProfile` leaves the avatar (Profile) out on a page whose own actions fill the right side.
 */
const props = defineProps<{ title: string; pushed?: boolean; hideSearch?: boolean; hideProfile?: boolean; parent?: string }>()
const { t } = useI18n()
const { initials } = useMe()
const up = () => back(props.parent)
/* the dot says an update waits: an APK update, or an in-app update to restart into */
const waiting = computed(() => updateWaiting(updateAvailable.value, appBundle))
</script>

<template>
  <header class="relative z-20 flex shrink-0 items-center gap-1 border-b bg-background px-2" :style="{ paddingTop: headerTop, height: `calc(56px + ${headerTop})` }">
    <button v-if="!pushed" type="button" class="press grid h-9 w-9 place-items-center rounded-full" :aria-label="t('phone.header.menu')" @click="chrome.drawer = true"><Icon name="Menu" :size="22" /></button>
    <button v-else type="button" class="press grid h-9 w-9 place-items-center rounded-full" :aria-label="t('phone.header.back')" :data-phone-back="parent" @click="up"><Icon name="ChevronLeft" :size="24" /></button>
    <h1 class="min-w-0 flex-1 truncate px-1 text-base font-semibold tracking-tight">{{ title }}</h1>
    <slot name="right" />
    <button v-if="!hideSearch" type="button" class="press grid h-9 w-9 place-items-center rounded-full" :aria-label="t('phone.header.search')" @click="chrome.search = true"><Icon name="Search" :size="21" /></button>
    <button v-if="!hideProfile" type="button" class="press relative ml-0.5 mr-1 grid h-9 w-9 place-items-center rounded-full bg-primary text-xs font-bold text-primary-foreground" :aria-label="waiting ? t('phone.header.profileUpdate') : t('phone.header.profile')" @click="go('/profile')">{{ initials }}<span v-if="waiting" class="absolute -right-0.5 -top-0.5 h-3 w-3 rounded-full bg-destructive ring-2 ring-background" aria-hidden="true" /></button>
  </header>
</template>
