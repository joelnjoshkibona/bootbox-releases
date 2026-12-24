<script setup lang="ts">
import { Select } from '@/components/ui/select'
import { ref } from 'vue'

const sel = ref<string | number>('single_choice')
const sel2 = ref<string | number>('a')
</script>

<template>
  <div class="grid max-w-xs gap-2">
    <Select v-model="sel" :options="[{ value: 'single_choice', label: 'Multiple choice', icon: 'CircleDot' }, { value: 'multi_choice', label: 'Checkboxes', icon: 'SquareCheck' }, { value: 'rating', label: 'Rating', icon: 'Star' }]" />
    <Select v-model="sel2" size="sm" :options="[{ value: 'a', label: 'Last edited' }, { value: 'b', label: 'Most responses' }]" />
  </div>
</template>
