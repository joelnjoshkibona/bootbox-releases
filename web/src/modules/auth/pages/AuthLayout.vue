<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { SignInLine, SignInLogo } from '@/components/app/brand'
import BrandPanel from './BrandPanel.vue'
import { useTheme, type ThemePreference } from '@/app/composables/useTheme'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { ModuleSlot } from '@/components/app/module-slot'
import { productSubtitle, signInLook } from '@/app/product'

/**
 * Sign-in layout (prototype AuthView): brand panel from lg (its middle is BrandPanel.vue, or what a module puts in the `signIn.brand` slot), theme menu top right, the step in the middle (fades
 * between steps), the rate-limit note at the bottom. Login, two-step, forgot password and the organization picker
 * render inside it as child routes. A product chooses where the form is, what is behind it and its own drawings
 * (docs/guide/13-branding.md): centered, the form is the whole screen, without the brand panel.
 */
const { t, locale } = useI18n()
const { preference, setTheme } = useTheme()

const ICONS: Record<ThemePreference, string> = { light: 'Sun', dark: 'Moon', system: 'Laptop' }
const themeItems = computed<MenuItem[]>(() => (['light', 'dark', 'system'] as const).map((id) => ({ id, label: t(`auth.theme.${id}`), icon: ICONS[id], checked: preference.value === id })))

const { layout, ground } = signInLook
const beside = layout === 'right' || layout === 'left'
const onBrand = !beside && ground === 'brand'
const tagline = computed(() => productSubtitle(locale.value))
</script>

<template>
  <div :class="beside && 'grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]'" :data-signin="layout" :data-ground="beside ? undefined : ground">
    <!-- brand panel, beside the form -->
    <aside v-if="beside" :class="['brand-panel relative hidden overflow-hidden bg-primary text-primary-foreground lg:flex lg:flex-col lg:justify-between lg:p-10', layout === 'left' && 'lg:order-2']">
      <SignInLine at="fill" />
      <SignInLogo class="relative" />
      <ModuleSlot name="signIn.brand"><BrandPanel /></ModuleSlot>
      <SignInLine at="foot" class="-mx-10" />
      <p class="relative text-xs text-primary-foreground/60">{{ t('auth.brand.copyright') }}</p>
    </aside>

    <!-- form side; centered it is the whole screen, on the brand color (si-brand keeps the pair, si-ink paints with it) or the page's own background -->
    <div :class="beside ? 'contents' : onBrand && 'si-brand'">
      <main :class="['relative flex flex-col overflow-x-clip px-4 sm:px-8', beside ? 'py-8' : 'min-h-screen py-5', onBrand && 'si-ink bg-background text-foreground']">
        <SignInLine v-if="!beside" at="fill" />
        <div class="relative flex items-center justify-between">
          <SignInLogo v-if="beside" small plain class="lg:invisible" /><span v-else />
          <DropdownMenu :items="themeItems" @select="(it) => setTheme(it.id as ThemePreference)">
            <template #trigger><Button variant="ghost" size="icon-sm" :aria-label="t('auth.theme.label')"><Icon :name="ICONS[preference]" /></Button></template>
          </DropdownMenu>
        </div>
        <div :class="['relative mx-auto my-auto w-full', beside ? 'py-10' : 'pb-6', layout === 'card' ? 'max-w-md' : 'max-w-sm']">
          <div v-if="!beside" class="mb-6 grid justify-items-center gap-2.5 text-center">
            <SignInLogo :plain="!onBrand" />
            <p v-if="tagline" class="text-sm text-muted-foreground" data-testid="signin-tagline">{{ tagline }}</p>
          </div>
          <div :class="layout === 'card' && 'si-card rounded-2xl border p-6 sm:p-8'">
            <RouterView v-slot="{ Component, route }">
              <Transition name="fade" mode="out-in"><component :is="Component" :key="String(route.name)" /></Transition>
            </RouterView>
          </div>
        </div>
        <SignInLine at="foot" :class="['-mx-4 sm:-mx-8', beside && 'lg:hidden', !onBrand && 'text-primary']" />
        <p class="relative text-center text-xs text-muted-foreground">{{ t('auth.footer') }}</p>
      </main>
    </div>
  </div>
</template>
