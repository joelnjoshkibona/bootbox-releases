<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import { useI18n } from 'vue-i18n'
import { codesText } from '../pages/account'
import { useCopyShare } from '../pages/useTwoStepSetup'

/** The recovery codes, shown once, with Copy and Share (Android's share list). */
defineProps<{ codes: string[] }>()
const { t } = useI18n()
const { shareTitle, copy, shareCodes } = useCopyShare()
</script>

<template>
  <ul class="mt-3 grid grid-cols-2 gap-1.5 rounded-md border bg-muted/50 p-3 font-mono text-sm font-semibold tnum" data-testid="recovery-codes"><li v-for="c in codes" :key="c" class="text-center">{{ c }}</li></ul>
  <div class="mt-3 grid grid-cols-2 gap-2">
    <Btn v="outline" @click="copy(codesText(codes, shareTitle), t('account.twoStep.codesCopied'))"><Icon name="Copy" :size="15" />{{ t('account.twoStep.copy') }}</Btn>
    <Btn v="outline" @click="shareCodes(codes)"><Icon name="Share2" :size="15" />{{ t('account.twoStep.share') }}</Btn>
  </div>
</template>
