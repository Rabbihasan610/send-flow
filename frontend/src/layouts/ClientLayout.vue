<script setup lang="ts">
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import ThemeToggle from '../components/ui/ThemeToggle.vue'
import { useAuthStore } from '../store/auth'

const router = useRouter()
const auth = useAuthStore()

const greeting = computed(() => `Welcome back, ${auth.user?.name ?? 'there'}`)

async function onLogout() {
  await auth.logout()
  await router.push({ name: 'login' })
}
</script>

<template>
  <div class="dashboard-shell">
    <aside class="sidebar">
      <h1 class="brand-wordmark">SendPilot</h1>
      <p class="sidebar-meta">Client Workspace</p>
      <nav class="sidebar-nav">
        <router-link to="/">Overview</router-link>
        <router-link to="/campaigns">Campaigns</router-link>
        <router-link to="/templates">Templates</router-link>
        <router-link to="/recipients">Recipients</router-link>
        <router-link to="/subscribers">Subscribers</router-link>
        <router-link to="/domains">Domains</router-link>
        <router-link to="/api-keys">API Keys</router-link>
        <router-link to="/activity">Activity</router-link>
      </nav>
    </aside>

    <main class="dashboard-main">
      <header class="dashboard-header">
        <div>
          <h2>{{ greeting }}</h2>
          <p>{{ auth.account?.name }}</p>
        </div>
        <div class="header-actions">
          <ThemeToggle />
          <button class="btn btn-ghost" type="button" @click="onLogout">Logout</button>
        </div>
      </header>

      <section class="dashboard-content">
        <router-view />
      </section>
    </main>
  </div>
</template>
