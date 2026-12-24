<script setup lang="ts">
import { Checkbox } from '@/components/ui/checkbox'
import { Icon } from '@/components/ui/icon'
import { RadioGroupItem } from '@/components/ui/radio-group'
import { Switch } from '@/components/ui/switch'
import { ref } from 'vue'

const cb = ref(true)
const sw = ref(true)
const rd = ref('a')
</script>

<template>
  <div class="flex flex-wrap items-center gap-5">
    <label class="flex items-center gap-2 text-sm"><Checkbox v-model="cb" />Checkbox</label>
    <label class="flex items-center gap-2 text-sm"><Switch v-model="sw" />Switch</label>
    <label class="flex items-center gap-2 text-sm"><RadioGroupItem :checked="rd === 'a'" @select="rd = 'a'" />Radio A</label>
    <label class="flex items-center gap-2 text-sm"><RadioGroupItem :checked="rd === 'b'" @select="rd = 'b'" />Radio B</label>
    <span class="flex items-center gap-2 text-sm"><span class="grid h-4 w-4 place-items-center rounded-sm border border-primary bg-primary text-primary-foreground"><Icon name="Minus" :size="12" :stroke-width="3" /></span>Indeterminate</span>
  </div>
</template>
