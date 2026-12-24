import { ref } from 'vue'

/**
 * How many requests wait for this user (the badge on Waiting for you). The Waiting screen sets it when it loads and
 * after every decision; until it has, there is no badge.
 */
const waiting = ref(0)
export function useWaiting() {
  return { waiting, setWaiting: (n: number) => (waiting.value = n) }
}
