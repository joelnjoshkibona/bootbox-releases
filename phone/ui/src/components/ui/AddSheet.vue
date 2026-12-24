<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import type { QuickAdd } from '@/app/modules'
import Sheet from '@/components/ui/Sheet.vue'

/** What the round + adds (the phone kit's Add sheet): a grid of what the modules declare in `quickAdd`. */
defineProps<{ open: boolean; items: QuickAdd[] }>()
const emit = defineEmits<{ close: []; choose: [item: QuickAdd] }>()
const { t } = useI18n()
</script>

<template>
  <Sheet :open="open" :title="t('phone.add.title')" :sub="t('phone.add.sub')" @close="emit('close')">
    <div class="grid grid-cols-3 gap-3 px-4 pb-5" data-testid="add-sheet">
      <button v-for="a in items" :key="a.key" type="button" class="press flex flex-col items-center gap-2 rounded-xl border bg-card px-2 py-3 text-center" @click="emit('choose', a)">
        <span class="grid h-10 w-10 place-items-center rounded-md bg-primary/10 text-primary"><Icon :name="a.icon" :size="20" /></span>
        <span class="text-xs font-medium leading-tight">{{ t(a.title) }}</span>
      </button>
    </div>
  </Sheet>
</template>
