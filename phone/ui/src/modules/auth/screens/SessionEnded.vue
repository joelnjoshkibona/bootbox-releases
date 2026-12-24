<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import Btn from '@/components/ui/Btn.vue'

/** The session ended (phone kit SessionEnded): the server no longer knows this sign-in; nothing the user saved is lost. */
const { t } = useI18n()
const router = useRouter()
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col items-center justify-center bg-background px-8 text-center" :style="{ paddingTop: 'var(--sa-top)', paddingBottom: 'var(--sa-bottom)' }">
    <span class="grid h-14 w-14 place-items-center rounded-full bg-muted"><Icon name="LockKeyhole" :size="26" class="text-muted-foreground" /></span>
    <h1 class="mt-4 text-xl font-semibold">{{ t('phone.ended.title') }}</h1>
    <p class="mt-1 max-w-xs text-sm text-muted-foreground">{{ t('phone.ended.text') }}</p>
    <Btn class="mt-6" @click="router.replace('/login')">{{ t('auth.login.submit') }}</Btn>
  </div>
</template>
