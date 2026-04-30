<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { fetchClientActivity } from '../../../services/clientPanel'
import type { ClientActivityResponse } from '../../../types/clientPanel'

const loading = ref(true)
const error = ref('')
const timeline = ref<ClientActivityResponse['timeline']>([])

function formatDate(value: string) {
  return new Date(value).toLocaleString()
}

async function loadTimeline() {
  loading.value = true
  error.value = ''

  try {
    const response = await fetchClientActivity()
    timeline.value = response.timeline
  } catch {
    error.value = 'Failed to load activity timeline.'
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  await loadTimeline()
})
</script>

<template>
  <article class="card">
    <h3>Workspace Activity</h3>
    <p class="muted">Recent audit actions and email lifecycle events.</p>
    <p v-if="error" class="error-text">{{ error }}</p>
    <p v-if="loading">Loading activity...</p>
    <p v-else-if="timeline.length === 0">No activity yet.</p>
    <ul v-else class="timeline-list">
      <li v-for="item in timeline" :key="`${item.type}-${item.timestamp}-${item.context}`">
        <div>
          <strong>{{ item.title }}</strong>
          <p class="muted">{{ item.context }}</p>
        </div>
        <span class="muted">{{ formatDate(item.timestamp) }}</span>
      </li>
    </ul>
  </article>
</template>

