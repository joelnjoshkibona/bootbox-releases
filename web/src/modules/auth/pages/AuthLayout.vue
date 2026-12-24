<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { BrandMark } from '@/components/app/brand'
import BrandPanel from './BrandPanel.vue'
import { useTheme, type ThemePreference } from '@/app/composables/useTheme'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { ModuleSlot } from '@/components/app/module-slot'

/**
 * Sign-in layout (prototype AuthView): brand panel from lg (its middle is BrandPanel.vue, or what a module puts in the `signIn.brand` slot), theme menu top right, the step in the middle (fades
 * between steps), the rate-limit note at the bottom. Login, two-step, forgot password and the organization picker
 * render inside it as child routes.
 */
const { t } = useI18n()
const { preference, setTheme } = useTheme()

const ICONS: Record<ThemePreference, string> = { light: 'Sun', dark: 'Moon', system: 'Laptop' }
const themeItems = computed<MenuItem[]>(() => (['light', 'dark', 'system'] as const).map((id) => ({ id, label: t(`auth.theme.${id}`), icon: ICONS[id], checked: preference.value === id })))
</script>

<template>
  <div class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    <!-- brand panel -->
    <aside class="brand-panel relative hidden overflow-hidden bg-primary text-primary-foreground lg:flex lg:flex-col lg:justify-between lg:p-10">
      <div class="flex items-center gap-2.5"><span class="grid h-9 w-9 place-items-center rounded-lg bg-primary-foreground/15"><BrandMark :size="18" /></span><span class="text-lg font-semibold tracking-tight">{{ t('auth.brand.name') }}</span></div>
      <ModuleSlot name="signIn.brand"><BrandPanel /></ModuleSlot>
      <p class="text-xs text-primary-foreground/60">{{ t('auth.brand.copyright') }}</p>
    </aside>

    <!-- form side -->
    <main class="flex flex-col px-4 py-8 sm:px-8">
      <div class="flex items-center justify-between">
        <div class="flex items-center gap-2 lg:invisible"><span class="grid h-8 w-8 place-items-center rounded-lg bg-primary text-primary-foreground"><BrandMark :size="16" /></span><span class="font-semibold">{{ t('auth.brand.name') }}</span></div>
        <DropdownMenu :items="themeItems" @select="(it) => setTheme(it.id as ThemePreference)">
          <template #trigger><Button variant="ghost" size="icon-sm" :aria-label="t('auth.theme.label')"><Icon :name="ICONS[preference]" /></Button></template>
        </DropdownMenu>
      </div>
      <div class="mx-auto my-auto w-full max-w-sm py-10">
        <RouterView v-slot="{ Component, route }">
          <Transition name="fade" mode="out-in"><component :is="Component" :key="String(route.name)" /></Transition>
        </RouterView>
      </div>
      <p class="text-center text-xs text-muted-foreground">{{ t('auth.footer') }}</p>
    </main>
  </div>
</template>
