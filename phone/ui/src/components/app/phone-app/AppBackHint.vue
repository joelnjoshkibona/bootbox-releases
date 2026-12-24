<script setup lang="ts">
import { phoneBack } from '@/app/lib/phoneBack'
import { useI18n } from 'vue-i18n'

/** The kit's AppBackHint (parts_appshell.js): Back on the first screen; a second press within 2 s leaves. */
const { t } = useI18n()
</script>

<template>
  <Teleport to="body">
    <div v-if="phoneBack.hint" class="pop pointer-events-none fixed inset-x-0 bottom-24 z-[100] flex justify-center px-4" role="status">
      <p class="rounded-full bg-foreground px-4 py-2 text-sm font-medium text-background shadow-lg">{{ t('phoneApp.backAgain') }}</p>
    </div>
  </Teleport>
</template>
