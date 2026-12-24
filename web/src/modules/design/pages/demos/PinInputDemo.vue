<script setup lang="ts">
import { PinInput } from '@/components/app/pin-input'
import { ref } from 'vue'

// Prototype DS_COMPONENTS "Pin input (OTP)": six boxes; paste fills all, the sixth digit submits.
const code = ref('')
const done = ref('')
</script>

<template>
  <div class="grid gap-2">
    <PinInput v-model="code" @complete="(v) => (done = v)" />
    <p class="text-xs text-muted-foreground">{{ done ? `Submitted ${done}` : 'Type or paste a 6-digit code.' }}</p>
  </div>
</template>
