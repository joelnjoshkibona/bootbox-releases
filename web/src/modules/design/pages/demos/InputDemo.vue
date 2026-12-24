<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { Input, TimeField } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { ref } from 'vue'

const text = ref('')
const closes = ref('18:00')
const story = ref('The queue at the till was long. '.repeat(8))
</script>

<template>
  <div class="grid max-w-sm gap-2">
    <Input v-model="text" placeholder="Search forms" />
    <div class="relative"><Icon name="Mail" :size="15" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" /><Input class="pl-9" placeholder="name@company.example" /></div>
    <input class="line-input text-sm" placeholder="Line input (builder question title)" />
    <!-- TimeField: a clock time "HH:MM" (the browser's own time input with the Input's look). -->
    <TimeField v-model="closes" aria-label="Shop closes at" />
    <!-- With max: the counter turns red past the limit and the field never cuts the text. -->
    <Textarea v-model="story" :max="200" :rows="3" aria-label="Textarea with a limit" />
  </div>
</template>
