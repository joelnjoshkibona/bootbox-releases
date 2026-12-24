<script setup lang="ts">
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { ref } from 'vue'

const note = ref('Pays on Fridays.')
const long = ref('Rehema can sell, take payments and receive stock. Undo, edits and expenses she pays from the drawer go to Amina.')
</script>

<template>
  <div class="grid max-w-sm gap-4">
    <div class="grid gap-1.5"><Label for="demo-note">Note</Label><Textarea id="demo-note" v-model="note" /></div>
    <div class="grid gap-1.5"><Label for="demo-desc" required>Description</Label><Textarea id="demo-desc" v-model="long" :max="100" /></div>
  </div>
</template>
