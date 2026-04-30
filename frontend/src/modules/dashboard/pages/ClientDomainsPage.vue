<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { createClientDomain, fetchClientDomains } from '../../../services/clientPanel'
import type { DomainIdentityItem } from '../../../types/clientPanel'

const loading = ref(true)
const saving = ref(false)
const error = ref('')
const success = ref('')
const domainInput = ref('')
const domains = ref<DomainIdentityItem[]>([])

function verificationLabel(domain: DomainIdentityItem) {
  if (domain.spf_verified && domain.dkim_verified && domain.dmarc_verified) {
    return 'verified'
  }
  return 'pending'
}

async function loadDomains() {
  loading.value = true
  error.value = ''

  try {
    const response = await fetchClientDomains()
    domains.value = response.domains
  } catch {
    error.value = 'Failed to load domain identities.'
  } finally {
    loading.value = false
  }
}

async function submitDomain() {
  const value = domainInput.value.trim().toLowerCase()
  if (!value) {
    return
  }

  saving.value = true
  error.value = ''
  success.value = ''

  try {
    await createClientDomain(value)
    success.value = `Domain ${value} added.`
    domainInput.value = ''
    await loadDomains()
  } catch {
    error.value = 'Could not add domain. Check format and try again.'
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  await loadDomains()
})
</script>

<template>
  <div class="dashboard-stack">
    <article class="card">
      <h3>Add Sending Domain</h3>
      <p class="muted">Register domain identity before SPF, DKIM, and DMARC verification.</p>

      <form class="inline-form" @submit.prevent="submitDomain">
        <input
          v-model.trim="domainInput"
          type="text"
          placeholder="example.com"
          :disabled="saving"
          required
        />
        <button class="btn btn-primary" type="submit" :disabled="saving">
          {{ saving ? 'Adding...' : 'Add Domain' }}
        </button>
      </form>

      <p v-if="error" class="error-text">{{ error }}</p>
      <p v-if="success" class="success-text">{{ success }}</p>
    </article>

    <article class="card">
      <h3>Domain Identities</h3>
      <p v-if="loading">Loading domains...</p>
      <p v-else-if="domains.length === 0">No domains yet.</p>
      <ul v-else class="timeline-list">
        <li v-for="domain in domains" :key="domain.id">
          <div>
            <strong>{{ domain.domain }}</strong>
            <p class="muted">
              SPF: {{ domain.spf_verified ? 'yes' : 'no' }} |
              DKIM: {{ domain.dkim_verified ? 'yes' : 'no' }} |
              DMARC: {{ domain.dmarc_verified ? 'yes' : 'no' }}
            </p>
          </div>
          <span :class="['badge', verificationLabel(domain)]">{{ verificationLabel(domain) }}</span>
        </li>
      </ul>
    </article>
  </div>
</template>

