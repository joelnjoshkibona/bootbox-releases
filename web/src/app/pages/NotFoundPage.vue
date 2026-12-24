<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

const { t } = useI18n()
const router = useRouter()
</script>

<template>
  <main class="mx-auto grid max-w-md justify-items-start gap-3 px-4 py-24">
    <p class="text-sm font-medium text-muted-foreground">404</p>
    <h1 class="text-2xl font-semibold tracking-tight">{{ t('orgPage.notFoundTitle') }}</h1>
    <p class="text-sm text-muted-foreground">{{ t('orgPage.notFoundBody') }}</p>
    <Button @click="router.push('/')">{{ t('orgPage.home') }}</Button>
  </main>
</template>
