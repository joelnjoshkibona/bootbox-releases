<script setup lang="ts">
import { computed } from 'vue'
import { pageMotion, pinLeaving, type PageMove } from './nav'

/**
 * wraps the router view (or a wizard's body). The direction is the navigation's (`pageMotion`) unless a wizard
 * passes its own `kind`. A tap during the move lands on the new page: the leaving page takes no pointer events. The
 * leaving page or step is pinned at its own box (pinLeaving), so a wizard that wraps only its body inside its scrolling
 * area moves only the body: its header, steps and footer stay still.
 */
const props = defineProps<{ kind?: PageMove }>()
const name = computed(() => `page-${props.kind ?? pageMotion.kind}`)
</script>

<template>
  <transition :name="name" @before-leave="pinLeaving">
    <slot />
  </transition>
</template>
