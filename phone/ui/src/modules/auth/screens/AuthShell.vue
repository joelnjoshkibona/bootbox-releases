<script setup lang="ts">
import { BrandMark } from '@/components/app/brand'
import { hasModule } from '@/app/modules'
import CheckUpdatesLink from '@/modules/auth/components/CheckUpdatesLink.vue'
import LoginUpdate from '@/modules/auth/components/LoginUpdate.vue'

/**
 * Before you are in (phone kit AuthShell): a newer version of the app if there is one and Check for updates at the foot
 * (no sign-in needed to update), the brand mark, a title and a line on the colored top, and the form on a sheet under it.
 */
defineProps<{ title: string; sub?: string }>()
// updates are the PhoneReleases module's: without it, no offer and no Check for updates
const updatesOn = hasModule('PhoneReleases')
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col bg-background">
    <!-- the strip under the phone's clock stays plain: Android draws it for the theme, not for the shade -->
    <div class="shrink-0" :style="{ height: 'var(--sa-top)' }"></div>
    <div class="scroll flex min-h-0 flex-1 flex-col overflow-y-auto" :style="{ paddingBottom: 'var(--sa-bottom)' }">
      <div class="top shrink-0 px-6 pb-12 pt-10" data-testid="auth-top">
        <span class="grid h-12 w-12 place-items-center rounded-xl bg-white/15"><BrandMark :size="22" /></span>
        <h1 class="mt-5 break-words text-2xl font-bold leading-tight tracking-tight">{{ title }}</h1>
        <p v-if="sub" class="mt-1 text-sm text-white/75">{{ sub }}</p>
      </div>
      <!-- taller than the screen (a small phone, the keyboard open), all of it scrolls -->
      <div class="relative -mt-6 flex flex-1 flex-col rounded-t-3xl bg-background px-6 pt-7">
        <LoginUpdate v-if="updatesOn" class="mb-6" />
        <slot />
        <div class="min-h-4 flex-1"></div>
        <CheckUpdatesLink v-if="updatesOn" />
      </div>
    </div>
  </div>
</template>
