<script setup lang="ts">
import { FilePicker, provideMediaSource, typeOfName, type MediaItem, type MediaSource } from '@/components/app/media'
import { reactive } from 'vue'

/*
 * Offline demo (prototype DS_COMPONENTS "File picker · Media library"): an in-memory Media module
 * with the prototype's sample files; uploads tick their progress bar and land in the library.
 */
const daysAgo = (n: number) => {
  const d = new Date()
  d.setDate(d.getDate() - n)
  return d.toISOString().slice(0, 10)
}
const MEDIA = reactive<MediaItem[]>([
  { id: 'm1', name: 'arusha-branch-front.jpg', type: 'image', size: 812000, by: 'Baraka Mushi', at: daysAgo(2), art: 0 },
  { id: 'm2', name: 'kilima-logo.png', type: 'image', size: 48000, by: 'Amina Juma', at: daysAgo(40), art: 5 },
  { id: 'm3', name: 'staff-handbook-2026.pdf', type: 'pdf', size: 2450000, by: 'Neema Kimaro', at: daysAgo(12) },
  { id: 'm4', name: 'mwanza-shelf-audit.jpg', type: 'image', size: 640000, by: 'Rehema Mrema', at: daysAgo(5), art: 2 },
  { id: 'm5', name: 'q3-stock-count.xlsx', type: 'sheet', size: 180000, by: 'Saidi Ngowi', at: daysAgo(9) },
  { id: 'm6', name: 'fire-drill-poster.png', type: 'image', size: 390000, by: 'Amina Juma', at: daysAgo(1), art: 3 },
  { id: 'm7', name: 'solar-training.mp4', type: 'video', size: 48200000, by: 'Amina Juma', at: daysAgo(20) },
  { id: 'm8', name: 'kariakoo-opening.jpg', type: 'image', size: 955000, by: 'Upendo Lyimo', at: daysAgo(3), art: 1 },
  { id: 'm9', name: 'supplier-terms.pdf', type: 'pdf', size: 310000, by: 'Neema Kimaro', at: daysAgo(30) },
  { id: 'm10', name: 'moshi-team.jpg', type: 'image', size: 720000, by: 'Baraka Mushi', at: daysAgo(15), art: 4 },
])
let seq = 10

const source: MediaSource = {
  async info(id) {
    const m = MEDIA.find((x) => x.id === id)
    if (!m) throw new Error('Not found')
    return m
  },
  async list({ search, accept }) {
    const q = (search || '').toLowerCase()
    return MEDIA.filter((m) => (accept === 'any' || m.type === accept) && (!q || m.name.toLowerCase().includes(q)))
  },
  upload(file, onProgress, signal) {
    return new Promise((resolve, reject) => {
      let progress = 0
      const timer = setInterval(() => {
        progress = Math.min(100, progress + 8 + Math.random() * 18)
        onProgress(progress)
        if (progress >= 100) {
          clearInterval(timer)
          const m: MediaItem = { id: `m${++seq}`, name: file.name, type: typeOfName(file.name, file.type), size: file.size, by: 'Amina Juma', at: daysAgo(0) }
          MEDIA.unshift(m)
          resolve(m)
        }
      }, 160)
      signal.addEventListener('abort', () => {
        clearInterval(timer)
        reject(new DOMException('Aborted', 'AbortError'))
      })
    })
  },
  async download(m) {
    return new Blob([`Demo file: ${m.name}`], { type: 'text/plain' })
  },
}
provideMediaSource(source)

const s = reactive<{ file1: string; files: string[]; proof: string[]; list: File | null }>({ file1: 'm2', files: [], proof: [], list: null })
</script>

<template>
  <div class="grid max-w-md gap-4">
    <FilePicker v-model="s.file1" accept="image" :max-size="2" label="Logo" />
    <FilePicker v-model="s.files" multiple :max-files="3" label="Attachments" help="Try a file over 10 MB to see the error." />
    <!-- A file question's respondent mode: the allowed kinds, no Media library, no preview or download. -->
    <!-- `local` keeps the file in the page (an import, a list the form sends itself); extensions takes only .csv. -->
    <FilePicker v-model="s.list" local :extensions="['csv']" :max-size="1" label="Recipients (CSV)" help="Read in the page, never uploaded." />
    <div data-demo="respondent-files"><FilePicker v-model="s.proof" multiple :kinds="['pdf', 'image', 'doc']" :library="false" :viewable="false" :max-size="5" :max-files="3" label="Respondent upload (PDF, images, Word)" /></div>
  </div>
</template>
