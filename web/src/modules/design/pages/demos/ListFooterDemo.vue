<script setup lang="ts">
import { ListFooter, type ListFooterController } from '@/components/app/list-footer'
import { computed, ref } from 'vue'

// A stand-in for useListQuery(): 84 rows, page and per_page as refs.
const total = 84
const page = ref(1)
const perPage = ref(10)
const meta = computed(() => ({ total, current_page: page.value, per_page: perPage.value, last_page: Math.ceil(total / perPage.value) }))
const list: ListFooterController = {
  meta,
  page,
  perPage,
  goToPage: (n) => (page.value = n),
  setPerPage: (n) => {
    perPage.value = n
    page.value = 1
  },
}
</script>

<template>
  <div class="grid gap-3">
    <ListFooter :list="list" />
    <ListFooter :list="list" variant="inline" class="rounded-lg border" />
    <!-- compact: fixed page size (Results · Individual) -->
    <ListFooter :list="list" variant="inline" compact class="rounded-lg border" />
  </div>
</template>
