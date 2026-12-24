<script setup lang="ts">
import { SaveBar } from '@/components/app/save-bar'
import { Button } from '@/components/ui/button'
import { ref } from 'vue'

const added = ref(3)
const removed = ref(1)
const saving = ref(false)
const dirty = () => added.value + removed.value > 0
function save() {
  saving.value = true
  setTimeout(() => {
    saving.value = false
    added.value = 0
    removed.value = 0
  }, 700)
}
</script>

<template>
  <div class="grid gap-3">
    <Button v-if="!dirty()" size="sm" variant="outline" class="justify-self-start" @click="added = 3; removed = 1">Stage some changes</Button>
    <SaveBar :dirty="dirty()" :added="added" :removed="removed" affects="3 users" :saving="saving" @save="save" @discard="added = 0; removed = 0" />
  </div>
</template>
