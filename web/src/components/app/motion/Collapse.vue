<script setup lang="ts">
import { collapseIn, collapseOut } from '@/components/app/motion/motion'

/** Height + fade for one v-if child: in over `duration` (180ms), out in three quarters of it. */
const props = withDefaults(defineProps<{ duration?: number }>(), { duration: 180 })
const enter = (el: Element, done: () => void) => collapseIn(el, done, props.duration)
const leave = (el: Element, done: () => void) => collapseOut(el, done, Math.round(props.duration * 0.75))
</script>

<template>
  <Transition :css="false" @enter="enter" @leave="leave"><slot /></Transition>
</template>
