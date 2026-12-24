<script setup lang="ts">
import Empty from '@/components/ui/Empty.vue'
import Header from '@/components/ui/Header.vue'
import { useI18n } from 'vue-i18n'

/** A page the phone has no screen for (yet): a plain notice with the menu, never a blank. */
const { t } = useI18n()
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('phone.notYet.title')" />
    <div class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="PencilRuler" :title="t('phone.notYet.title')" :text="t('phone.notYet.text')" /></div>
  </div>
</template>
